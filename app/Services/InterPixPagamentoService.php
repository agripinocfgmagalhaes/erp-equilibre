<?php

namespace App\Services;

use App\Models\ConfiguracaoInter;
use App\Models\ContaBancaria;
use App\Models\ContaPagar;
use App\Models\Fornecedor;
use App\Models\Funcionario;
use App\Models\Prestador;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class InterPixPagamentoService
{
    public const STATUS_REALIZADOS = ['REALIZADO', 'EFETIVADO', 'PAGO'];

    public const STATUS_REENVIO_LIBERADO = [
        'EXPIRADO', 'REJEITADO', 'CANCELADO', 'ERRO', 'FALHA',
        'NAO_REALIZADO', 'RECUSADO', 'NEGADO',
    ];

    public const STATUS_TERMINAIS = [
        'REALIZADO', 'EFETIVADO', 'PAGO', 'DEVOLVIDO',
        'EXPIRADO', 'REJEITADO', 'CANCELADO', 'ERRO', 'FALHA',
        'NAO_REALIZADO', 'RECUSADO', 'NEGADO',
    ];

    private string $baseUrl;
    private ConfiguracaoInter $config;

    public function __construct()
    {
        $this->config = ConfiguracaoInter::atual();
        if (! $this->config->configurado()) {
            throw new Exception('Integracao Inter nao configurada. Acesse Configuracoes > Integracao Inter.');
        }
        $this->baseUrl = $this->config->ambiente === 'producao'
            ? 'https://cdpj.partners.bancointer.com.br'
            : 'https://cdpj-sandbox.partners.uatinter.co';
    }

    public function usar(ConfiguracaoInter|int $conta): static
    {
        $conta = $conta instanceof ConfiguracaoInter ? $conta : ConfiguracaoInter::findOrFail($conta);
        if (! $conta->configurado()) {
            throw new Exception('Conta Inter "' . trim($conta->apelido ?: '#' . $conta->id) . '" nao configurada.');
        }
        $this->config = $conta;
        $this->baseUrl = $conta->ambiente === 'producao'
            ? 'https://cdpj.partners.bancointer.com.br'
            : 'https://cdpj-sandbox.partners.uatinter.co';

        return $this;
    }

    /** Usado na consulta de um Pix já enviado: mantém sempre a conta Inter original da solicitação. */
    private function ajustar(ContaPagar $registro): void
    {
        $conta = ConfiguracaoInter::resolverPara($registro);
        if ((int) $conta->id !== (int) $this->config->id) {
            $this->usar($conta);
        }
        if (! $registro->inter_conta_id) {
            $registro->forceFill(['inter_conta_id' => $this->config->id])->save();
        }
    }

    /**
     * Resolve de forma estrita a conta Inter de origem para NOVO envio:
     * Projeto -> ContaBancaria -> ConfiguracaoInter (sem fallback silencioso entre empresas).
     */
    public function resolverContaOrigem(ContaPagar $conta): ConfiguracaoInter
    {
        $projeto = $conta->projeto_id ? $conta->projeto : null;
        $contaProjetoId = $projeto?->conta_bancaria_id ? (int) $projeto->conta_bancaria_id : null;
        $contaTituloId = $conta->conta_bancaria_id ? (int) $conta->conta_bancaria_id : null;

        if ($contaProjetoId && $contaTituloId && $contaProjetoId !== $contaTituloId) {
            $nomeProj = $projeto->nome ?? ('#' . $projeto->id);
            $nomeContaProj = ContaBancaria::whereKey($contaProjetoId)->value('nome') ?? ('#' . $contaProjetoId);
            $nomeContaTitulo = ContaBancaria::whereKey($contaTituloId)->value('nome') ?? ('#' . $contaTituloId);
            throw new Exception("Divergência de conta: o projeto \"{$nomeProj}\" está vinculado a \"{$nomeContaProj}\", mas o título está em \"{$nomeContaTitulo}\". Ajuste antes de enviar o Pix.");
        }

        $contaBancariaId = $contaTituloId ?? $contaProjetoId;
        $ativas = ConfiguracaoInter::where('ativo', true)->get();

        if (! $contaBancariaId) {
            if ($ativas->count() > 1) {
                throw new Exception('Informe a Conta Bancária ou o Projeto do título antes de enviar o Pix (há mais de uma conta Inter ativa).');
            }
            $cfg = ConfiguracaoInter::atual();
            if (! $cfg->configurado()) {
                throw new Exception('Nenhuma conta Inter configurada.');
            }
            return $cfg;
        }

        $cfg = $ativas->firstWhere('conta_bancaria_id', $contaBancariaId);
        if (! $cfg) {
            $nomeConta = ContaBancaria::whereKey($contaBancariaId)->value('nome') ?? ('#' . $contaBancariaId);
            throw new Exception("A conta bancária \"{$nomeConta}\" não possui integração Inter ativa.");
        }

        if (! $cfg->configurado()) {
            throw new Exception('A conta Inter "' . trim($cfg->apelido ?: '#' . $cfg->id) . '" está com credenciais incompletas.');
        }

        return $cfg;
    }

    public static function statusPermiteReenvio(?string $status): bool
    {
        if (! $status) {
            return true;
        }

        return in_array(strtoupper(trim($status)), self::STATUS_REENVIO_LIBERADO, true);
    }

    public static function statusEmAndamento(ContaPagar $conta): bool
    {
        if (in_array($conta->status, ['pago', 'cancelado'], true)) {
            return false;
        }

        $st = strtoupper(trim((string) ($conta->inter_pix_status ?? '')));
        if ($st === 'ENVIANDO' || $st === 'INCERTO_TIMEOUT') {
            return true;
        }

        if (blank($conta->inter_pix_e2e_id)) {
            return false;
        }

        return ! in_array($st, self::STATUS_TERMINAIS, true);
    }

    public static function labelStatus(?string $status): string
    {
        $st = strtoupper(trim((string) $status));
        if ($st === '') {
            return '—';
        }

        return match ($st) {
            'ENVIANDO' => 'Enviando...',
            'INCERTO_TIMEOUT' => 'Conferir no app',
            'REQUER_APROVACAO', 'TRANSACAO_REQUER_APROVACAO', 'AGUARDANDO_APROVACAO', 'ENVIADO' => 'Aguardando app',
            'CRIADA', 'TRANSACAO_CRIADA', 'EM_PROCESSAMENTO', 'PROCESSANDO', 'AGENDADO' => 'Processando',
            'REALIZADO', 'EFETIVADO', 'PAGO' => 'Realizado',
            'EXPIRADO' => 'Expirado',
            'REJEITADO', 'RECUSADO', 'NEGADO', 'NAO_REALIZADO' => 'Rejeitado',
            'CANCELADO' => 'Cancelado',
            'DEVOLVIDO' => 'Devolvido',
            'ERRO', 'FALHA' => 'Erro',
            default => $st,
        };
    }

    public static function corStatus(?string $status): string
    {
        $st = strtoupper(trim((string) $status));

        return match ($st) {
            'REALIZADO', 'EFETIVADO', 'PAGO' => 'success',
            'ENVIANDO', 'REQUER_APROVACAO', 'TRANSACAO_REQUER_APROVACAO', 'AGUARDANDO_APROVACAO', 'ENVIADO', 'CRIADA', 'TRANSACAO_CRIADA', 'EM_PROCESSAMENTO', 'PROCESSANDO', 'AGENDADO' => 'warning',
            'INCERTO_TIMEOUT', 'EXPIRADO', 'REJEITADO', 'RECUSADO', 'NEGADO', 'NAO_REALIZADO', 'DEVOLVIDO', 'ERRO', 'FALHA' => 'danger',
            default => 'gray',
        };
    }

    public static function cpfValido(string $cpf): bool
    {
        $cpf = preg_replace('/\D/', '', $cpf);
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $d = 0;
            for ($c = 0; $c < $t; $c++) {
                $d += (int) $cpf[$c] * (($t + 1) - $c);
            }
            $d = ((10 * $d) % 11) % 10;
            if ((int) $cpf[$c] !== $d) {
                return false;
            }
        }

        return true;
    }

    public static function detectarTipoChavePix(?string $chave): ?string
    {
        $c = trim((string) $chave);
        if ($c === '') {
            return null;
        }
        if (filter_var($c, FILTER_VALIDATE_EMAIL)) {
            return 'email';
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $c)) {
            return 'aleatoria';
        }
        $digitos = preg_replace('/\D/', '', $c);
        if (str_starts_with($c, '+') && strlen($digitos) >= 12 && strlen($digitos) <= 14) {
            return 'telefone';
        }
        if (strlen($digitos) === 14) {
            return 'cnpj';
        }
        if (strlen($digitos) === 11) {
            if (self::cpfValido($digitos)) {
                return 'cpf';
            }
            if (preg_match('/^[1-9]{2}9\d{8}$/', $digitos)) {
                return 'telefone';
            }
            return 'cpf';
        }
        if (strlen($digitos) === 10) {
            return 'telefone';
        }

        return null;
    }

    public static function normalizarChavePix(string $chave, string $tipo): string
    {
        $c = trim($chave);

        return match ($tipo) {
            'cpf', 'cnpj' => preg_replace('/\D/', '', $c),
            'telefone' => (static function (string $v): string {
                $d = preg_replace('/\D/', '', $v);
                if (str_starts_with($v, '+')) {
                    return '+' . $d;
                }
                return strlen($d) <= 11 ? '+55' . $d : '+' . $d;
            })($c),
            'email' => mb_strtolower($c),
            default => $c,
        };
    }

    private function http()
    {
        return Http::withOptions([
            'cert' => $this->config->certFullPath(),
            'ssl_key' => $this->config->keyFullPath(),
        ])->timeout(60)->connectTimeout(10)->withHeaders(array_filter([
            'x-conta-corrente' => $this->config->conta_corrente,
        ]));
    }

    public function token(): string
    {
        return Cache::remember('inter_token_pix_pagamento_' . $this->config->id, 55 * 60, function () {
            $res = $this->http()->asForm()->post("{$this->baseUrl}/oauth/v2/token", [
                'client_id' => $this->config->client_id,
                'client_secret' => $this->config->client_secret,
                'grant_type' => 'client_credentials',
                'scope' => 'pagamento-pix.write pagamento-pix.read',
            ]);
            if ($res->failed()) {
                throw new Exception('Falha ao autenticar no Inter: ' . $res->body());
            }

            return $res->json('access_token');
        });
    }

    /**
     * Resolve chave/tipo de Pix a partir do contato vinculado a ContaPagar.
     * Suporta Funcionario, Prestador e Fornecedor.
     */
    public function resolverChaveContato(ContaPagar $conta): array
    {
        $model = match ($conta->contato_tipo) {
            'funcionario' => Funcionario::find($conta->contato_id),
            'prestador' => Prestador::find($conta->contato_id),
            'fornecedor' => Fornecedor::find($conta->contato_id),
            default => null,
        };

        if (! $model) {
            return ['chave' => null, 'tipo' => null];
        }

        if ($conta->contato_tipo === 'fornecedor') {
            $chave = trim((string) ($model->pix ?? ''));
            if ($chave !== '') {
                return ['chave' => $chave, 'tipo' => self::detectarTipoChavePix($chave)];
            }
            return ['chave' => null, 'tipo' => null];
        }

        if (! empty($model->chave_pix)) {
            $chave = trim((string) $model->chave_pix);
            $tipo = $model->tipo_chave_pix ?: self::detectarTipoChavePix($chave);
            return ['chave' => $chave, 'tipo' => $tipo];
        }

        return ['chave' => null, 'tipo' => null];
    }

    private function anexarObservacao(ContaPagar $conta, string $linha): void
    {
        $obs = trim((string) ($conta->observacoes ?? ''));
        if (str_contains($obs, $linha)) {
            return;
        }
        $conta->forceFill([
            'observacoes' => $obs === '' ? $linha : $obs . "\n" . $linha,
        ])->save();
    }

    private function extrairDataEfetivacao(array $data): string
    {
        $historico = $data['historico'] ?? [];
        if (is_array($historico)) {
            $dataEncontrada = null;
            foreach ($historico as $ev) {
                $st = strtoupper((string) ($ev['status'] ?? ''));
                $dt = $ev['dataHoraEvento'] ?? null;
                if ($dt && preg_match('/REALIZAD|EFETIVAD|PAGO/', $st) && ! preg_match('/EXPIRAD|CRIAD|REQUER/', $st)) {
                    $dataEncontrada = Carbon::parse($dt)->setTimezone('America/Fortaleza')->toDateString();
                }
            }
            if ($dataEncontrada) {
                return $dataEncontrada;
            }
        }

        return now('America/Fortaleza')->toDateString();
    }

    /**
     * Envia solicitacao de Pix Pagamento referente a uma ContaPagar.
     * Endpoint /banking/v2/pix validado em producao em 14/08/2026.
     */
    public function enviar(ContaPagar $conta, string $chavePix, string $tipoChave, ?float $valor = null): array
    {
        $cfg = $this->resolverContaOrigem($conta);
        $this->usar($cfg);

        $valorEnvio = round((float) ($valor ?? $conta->valor), 2);
        if ($valorEnvio <= 0) {
            throw new Exception('O valor do Pix deve ser maior que zero.');
        }

        $chaveNorm = self::normalizarChavePix($chavePix, $tipoChave);
        if ($chaveNorm === '') {
            throw new Exception('Informe uma chave Pix válida.');
        }

        $descricao = mb_substr(preg_replace('/\s+/', ' ', trim((string) $conta->descricao)), 0, 140);

        // Reserva atômica para impedir duplo clique / disparo simultâneo
        DB::transaction(function () use ($conta, $cfg, $chaveNorm, $tipoChave) {
            $locked = ContaPagar::lockForUpdate()->findOrFail($conta->id);

            if (in_array($locked->status, ['pago', 'cancelado'], true)) {
                throw new Exception("Título #{$locked->id} já está {$locked->status}.");
            }

            if (self::statusEmAndamento($locked)) {
                $lbl = self::labelStatus($locked->inter_pix_status);
                throw new Exception("Já existe um Pix em andamento para o título #{$locked->id} ({$lbl}). Consulte o status ou verifique no app do Inter antes de reenviar.");
            }

            $obs = trim((string) ($locked->observacoes ?? ''));
            if (filled($locked->inter_pix_e2e_id) && self::statusPermiteReenvio($locked->inter_pix_status)) {
                $linha = '[Pix anterior ' . strtoupper((string) ($locked->inter_pix_status ?: 'ENCERRADO'))
                    . ' ID ' . $locked->inter_pix_e2e_id
                    . ' em ' . now('America/Fortaleza')->format('d/m/Y H:i') . ']';
                $obs = $obs === '' ? $linha : $obs . "\n" . $linha;
            }

            $locked->forceFill([
                'inter_conta_id' => $cfg->id,
                'conta_bancaria_id' => $locked->conta_bancaria_id ?: $cfg->conta_bancaria_id,
                'chave_pix_destino' => $chaveNorm,
                'tipo_chave_pix_destino' => $tipoChave,
                'inter_pix_e2e_id' => null,
                'inter_pix_status' => 'ENVIANDO',
                'inter_pix_enviado_em' => now(),
                'observacoes' => $obs === '' ? null : $obs,
            ])->save();
        });

        $conta->refresh();

        $payload = [
            'valor' => number_format($valorEnvio, 2, '.', ''),
            'destinatario' => [
                'tipo' => 'CHAVE',
                'chave' => $chaveNorm,
            ],
            'descricao' => $descricao,
        ];

        try {
            $res = $this->http()->withToken($this->token())
                ->post("{$this->baseUrl}/banking/v2/pix", $payload);
        } catch (ConnectionException $e) {
            $conta->forceFill(['inter_pix_status' => 'INCERTO_TIMEOUT'])->save();
            $this->anexarObservacao($conta, '[Pix timeout em ' . now('America/Fortaleza')->format('d/m/Y H:i') . ': conferir no app do Inter antes de reenviar]');
            throw new Exception('Tempo esgotado ao comunicar com o Inter. Confira no aplicativo do banco antes de reenviar para evitar duplicidade.');
        }

        if ($res->failed()) {
            $httpStatus = $res->status();
            $msgErro = mb_substr(trim($res->body()), 0, 300);

            if ($httpStatus >= 400 && $httpStatus < 500) {
                $conta->forceFill([
                    'inter_pix_e2e_id' => null,
                    'inter_pix_status' => 'REJEITADO',
                ])->save();
                $this->anexarObservacao($conta, '[Pix rejeitado HTTP ' . $httpStatus . ' em ' . now('America/Fortaleza')->format('d/m/Y H:i') . ': ' . $msgErro . ']');
                throw new Exception('Pix rejeitado pelo Inter: ' . $msgErro);
            }

            $conta->forceFill(['inter_pix_status' => 'INCERTO_TIMEOUT'])->save();
            $this->anexarObservacao($conta, '[Pix erro HTTP ' . $httpStatus . ' em ' . now('America/Fortaleza')->format('d/m/Y H:i') . ': conferir no app do Inter]');
            throw new Exception('Resposta inesperada do Inter (HTTP ' . $httpStatus . '). Confira no app do banco antes de reenviar: ' . $msgErro);
        }

        $data = $res->json() ?? [];
        $tx = is_array($data['transacaoPix'] ?? null) ? $data['transacaoPix'] : $data;
        $id = $tx['codigoSolicitacao'] ?? $data['codigoSolicitacao'] ?? $tx['endToEndId'] ?? $data['endToEndId'] ?? null;
        $status = strtoupper(trim((string) ($tx['status'] ?? $data['status'] ?? 'REQUER_APROVACAO')));

        if (! $id) {
            $conta->forceFill(['inter_pix_status' => 'INCERTO_TIMEOUT'])->save();
            $this->anexarObservacao($conta, '[Pix sem ID na resposta em ' . now('America/Fortaleza')->format('d/m/Y H:i') . ': conferir no app do Inter]');
            throw new Exception('O Inter respondeu sem código de solicitação/ID. Confira no aplicativo antes de reenviar.');
        }

        $conta->forceFill([
            'inter_pix_e2e_id' => (string) $id,
            'inter_pix_status' => $status,
        ])->save();

        if (in_array($status, self::STATUS_REALIZADOS, true) && $conta->status !== 'pago') {
            $valorApi = isset($tx['valor']) && (float) $tx['valor'] > 0 ? (float) $tx['valor'] : $valorEnvio;
            $conta->darBaixa($valorApi, $this->extrairDataEfetivacao($data), $cfg->conta_bancaria_id);
        }

        return $data;
    }

    /**
     * Reconsulta o status oficial de um Pix Pagamento ja enviado e atualiza a ContaPagar.
     * Lê corretamente transacaoPix.status (formato real validado da API Inter).
     */
    public function consultar(ContaPagar $conta): array
    {
        $this->ajustar($conta);
        if (! $conta->inter_pix_e2e_id) {
            throw new Exception('ContaPagar sem inter_pix_e2e_id - nunca foi enviada via Pix.');
        }

        $res = $this->http()->withToken($this->token())
            ->get("{$this->baseUrl}/banking/v2/pix/{$conta->inter_pix_e2e_id}");

        if ($res->failed()) {
            throw new Exception('Falha ao consultar Pix: ' . $res->body());
        }

        $data = $res->json() ?? [];
        $tx = is_array($data['transacaoPix'] ?? null) ? $data['transacaoPix'] : $data;
        $status = strtoupper(trim((string) ($tx['status'] ?? $data['status'] ?? $conta->inter_pix_status)));
        $erros = $tx['erros'] ?? $data['erros'] ?? [];

        $conta->forceFill(['inter_pix_status' => $status])->save();

        if (is_array($erros) && ! empty($erros)) {
            $resumoErros = mb_substr(json_encode($erros, JSON_UNESCAPED_UNICODE), 0, 300);
            $this->anexarObservacao($conta, '[Pix erro Inter ' . $conta->inter_pix_e2e_id . ': ' . $resumoErros . ']');
        }

        if (in_array($status, self::STATUS_REALIZADOS, true) && $conta->status !== 'pago') {
            $valorApi = isset($tx['valor']) && (float) $tx['valor'] > 0 ? (float) $tx['valor'] : (float) $conta->valor;
            $contaBancariaId = $conta->conta_bancaria_id ?: $this->config->conta_bancaria_id;
            $conta->darBaixa($valorApi, $this->extrairDataEfetivacao($data), $contaBancariaId);
        }

        return $data;
    }
}