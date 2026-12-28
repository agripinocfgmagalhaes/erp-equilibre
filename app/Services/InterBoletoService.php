<?php
namespace App\Services;

use App\Models\ConfiguracaoInter;
use App\Models\ContaReceber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Exception;

class InterBoletoService
{
    private string $baseUrl;
    private ConfiguracaoInter $config;

    public function __construct()
    {
        $this->config = ConfiguracaoInter::atual();
        if (!$this->config->configurado()) {
            throw new Exception('Integracao Inter nao configurada. Acesse Configuracoes > Integracao Inter.');
        }
        $this->baseUrl = $this->config->ambiente === 'producao'
            ? 'https://cdpj.partners.bancointer.com.br'
            : 'https://cdpj-sandbox.partners.uatinter.co';
    }

    public function usar(ConfiguracaoInter|int $conta): static
    {
        $conta = $conta instanceof ConfiguracaoInter ? $conta : ConfiguracaoInter::findOrFail($conta);
        if (!$conta->configurado()) {
            throw new Exception('Conta Inter "' . ($conta->apelido ?: '#' . $conta->id) . '" nao configurada.');
        }
        $this->config = $conta;
        $this->baseUrl = $conta->ambiente === 'producao'
            ? 'https://cdpj.partners.bancointer.com.br'
            : 'https://cdpj-sandbox.partners.uatinter.co';
        return $this;
    }

    /** Escolhe a conta Inter do titulo (inter_conta_id > conta bancaria > padrao) e a grava nele. */
    private function ajustar($registro): void
    {
        $conta = ConfiguracaoInter::resolverPara($registro);
        if ((int) $conta->id !== (int) $this->config->id) {
            $this->usar($conta);
        }
        if (!$registro->inter_conta_id) {
            $registro->forceFill(['inter_conta_id' => $this->config->id])->save();
        }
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
        return Cache::remember('inter_token_' . $this->config->id, 55 * 60, function () {
            $res = $this->http()->asForm()->post("{$this->baseUrl}/oauth/v2/token", [
                'client_id' => $this->config->client_id,
                'client_secret' => $this->config->client_secret,
                'grant_type' => 'client_credentials',
                'scope' => 'boleto-cobranca.write boleto-cobranca.read',
            ]);
            if ($res->failed()) throw new Exception('Falha ao autenticar no Inter: ' . $res->body());
            return $res->json('access_token');
        });
    }

    public function emitir(ContaReceber $conta, bool $reemissao = false): array
    {
        $this->ajustar($conta);
        if ($conta->inter_codigo_solicitacao) {
            return $this->consultar($conta);
        }

        $cliente = $conta->cliente;
        $payload = [
            'seuNumero' => $reemissao ? substr($conta->id . 'R' . substr((string) time(), -5), 0, 15) : (string) $conta->id,
            'valorNominal' => (float) $conta->valor,
            'dataVencimento' => $conta->data_vencimento->format('Y-m-d'),
            'numDiasAgenda' => 30,
            'pagador' => [
                'cpfCnpj' => preg_replace('/\D/', '', $cliente->cpf),
                'tipoPessoa' => strlen(preg_replace('/\D/', '', $cliente->cpf)) > 11 ? 'JURIDICA' : 'FISICA',
                'nome' => $cliente->nome,
                'endereco' => trim((string) ($cliente->logradouro ?? '')) ?: 'Nao informado',
                'numero' => trim((string) ($cliente->numero ?? '')) ?: 'SN',
                'bairro' => trim((string) ($cliente->bairro ?? '')) ?: 'Nao informado',
                'cidade' => trim((string) ($cliente->cidade ?? '')) ?: 'Caucaia',
                'uf' => trim((string) ($cliente->estado ?? '')) ?: 'CE',
                'cep' => strlen(preg_replace('/\D/', '', (string) ($cliente->cep ?? ''))) === 8 ? preg_replace('/\D/', '', (string) $cliente->cep) : '61600000',
            ],
            'mensagem' => ['linha1' => $conta->descricao],
            'multa' => ['codigo' => 'PERCENTUAL', 'taxa' => 2.00],
            'mora' => ['codigo' => 'TAXAMENSAL', 'taxa' => 1.00],
        ];

        $complementoPagador = trim((string) ($cliente->complemento ?? ''));
        if ($complementoPagador !== '') {
            $payload['pagador']['complemento'] = mb_substr($complementoPagador, 0, 30);
        }

        // E-mail do pagador (o Inter notifica o cliente); só envia se válido e com até 50 caracteres
        foreach (preg_split('/[;,\s]+/', (string) ($cliente->email ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 50) {
                $payload['pagador']['email'] = $email;
                break;
            }
        }

        $res = $this->http()->withToken($this->token())
            ->post("{$this->baseUrl}/cobranca/v3/cobrancas", $payload);

        if ($res->failed()) {
            if (preg_match('/([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})\.?"/i', $res->body(), $m)) {
                $conta->update([
                    'inter_codigo_solicitacao' => $m[1],
                    'inter_situacao' => 'A_RECEBER',
                    'inter_emitido_em' => $conta->inter_emitido_em ?? now(),
                ]);
                return $this->consultar($conta);
            }
            throw new Exception('Falha ao emitir boleto: ' . $res->body());
        }

        $data = $res->json();
        $conta->update([
            'inter_codigo_solicitacao' => $data['codigoSolicitacao'],
            'inter_situacao' => 'A_RECEBER',
            'inter_emitido_em' => now(),
        ]);

        return $this->consultar($conta);
    }

    public function consultar(ContaReceber $conta): array
    {
        $this->ajustar($conta);
        $res = $this->http()->withToken($this->token())
            ->get("{$this->baseUrl}/cobranca/v3/cobrancas/{$conta->inter_codigo_solicitacao}");

        if ($res->failed()) throw new Exception('Falha ao consultar boleto: ' . $res->body());

        $data = $res->json();
        $conta->update([
            'inter_situacao' => $data['cobranca']['situacao'] ?? $conta->inter_situacao,
            'inter_nosso_numero' => $data['boleto']['nossoNumero'] ?? $conta->inter_nosso_numero,
            'inter_linha_digitavel' => $data['boleto']['linhaDigitavel'] ?? $conta->inter_linha_digitavel,
            'inter_pix_copia_cola' => $data['pix']['pixCopiaECola'] ?? $conta->inter_pix_copia_cola,
            'inter_txid' => $data['pix']['txid'] ?? $data['cobranca']['txid'] ?? $data['txid'] ?? $conta->inter_txid,
        ]);

        // Baixa financeira ocorre exclusivamente na conciliação do extrato bancário (ou manualmente).

        return $data;
    }

    public function listar(string $dataInicial, string $dataFinal, ?string $situacao = null): array
    {
        $cobrancas = [];
        $pagina = 0;

        do {
            $query = array_filter([
                'dataInicial' => $dataInicial,
                'dataFinal' => $dataFinal,
                'filtrarDataPor' => 'VENCIMENTO',
                'situacao' => $situacao,
                'itensPorPagina' => 100,
                'paginaAtual' => $pagina,
            ]);

            $res = $this->http()->withToken($this->token())
                ->get("{$this->baseUrl}/cobranca/v3/cobrancas", $query);

            if ($res->failed()) throw new Exception('Falha ao listar cobrancas: ' . $res->body());

            $data = $res->json();
            $cobrancas = array_merge($cobrancas, $data['cobrancas'] ?? []);
            $totalPaginas = $data['totalPaginas'] ?? 1;
            $pagina++;
        } while ($pagina < $totalPaginas);

        return $cobrancas;
    }

    public function pdfBase64(ContaReceber $conta): string
    {
        $this->ajustar($conta);
        $res = $this->http()->withToken($this->token())
            ->get("{$this->baseUrl}/cobranca/v3/cobrancas/{$conta->inter_codigo_solicitacao}/pdf");
        if ($res->failed()) throw new Exception('Falha ao baixar PDF: ' . $res->body());
        return $res->json('pdf');
    }

    public function cancelar(ContaReceber $conta, string $motivo = 'ACERTOS'): void
    {
        $this->ajustar($conta);
        $res = $this->http()->withToken($this->token())
            ->post("{$this->baseUrl}/cobranca/v3/cobrancas/{$conta->inter_codigo_solicitacao}/cancelar", [
                'motivoCancelamento' => $motivo,
            ]);
        if ($res->failed()) throw new Exception('Falha ao cancelar boleto no Inter: ' . $res->body());
        $conta->update(['inter_situacao' => 'CANCELADO']);
    }

    public function cancelarBoleto(ContaReceber $conta, string $motivo = 'ACERTOS'): void
    {
        $this->ajustar($conta);
        if (! $conta->inter_codigo_solicitacao) {
            throw new Exception('Título sem boleto emitido.');
        }
        $this->consultar($conta);
        $conta->refresh();
        if ($conta->status === 'recebido' || $conta->inter_situacao === 'RECEBIDO') {
            throw new Exception('Boleto já foi pago; não é possível cancelar.');
        }
        if (! in_array($conta->inter_situacao, ['CANCELADO', 'EXPIRADO'], true)) {
            $this->cancelar($conta, $motivo);
        }
        $conta->update([
            'inter_codigo_solicitacao' => null, 'inter_situacao' => null, 'inter_emitido_em' => null,
            'inter_nosso_numero' => null, 'inter_linha_digitavel' => null, 'inter_pix_copia_cola' => null, 'inter_txid' => null, 'inter_conta_id' => null,
        ]);
    }

    public function reemitir(ContaReceber $conta, array $novos = []): array
    {
        $this->ajustar($conta);
        $antigo = $conta->inter_codigo_solicitacao;
        if ($antigo) {
            $this->consultar($conta);
            $conta->refresh();
            if ($conta->status === 'recebido' || $conta->inter_situacao === 'RECEBIDO') {
                throw new Exception('Boleto já foi pago; não é possível reemitir.');
            }
            if (! in_array($conta->inter_situacao, ['CANCELADO', 'EXPIRADO'], true)) {
                $this->cancelar($conta);
            }
        }
        $conta->update($novos + [
            'inter_codigo_solicitacao' => null, 'inter_situacao' => null, 'inter_emitido_em' => null,
            'inter_nosso_numero' => null, 'inter_linha_digitavel' => null, 'inter_pix_copia_cola' => null, 'inter_txid' => null, 'inter_conta_id' => null,
        ]);
        $res = $this->emitir($conta->fresh(), true);
        if ($antigo && $conta->fresh()->inter_codigo_solicitacao === $antigo) {
            throw new Exception('Inter retornou o boleto antigo; verifique no app do Inter.');
        }
        return $res;
    }


    /**
     * Gera um novo Boleto+Pix no Inter com valor ja atualizado (multa/juros) e nova data de vencimento,
     * preservando valor e data_vencimento originais na ContaReceber para historico e baixa automatica.
     */
    public function gerarCobrancaAtualizada(
        ContaReceber $conta,
        string $novaDataVencimento,
        float $valorAtualizado,
        int $numDiasAgenda = 3
    ): array {
        $this->ajustar($conta);

        if (in_array($conta->status, ['recebido', 'cancelado'], true)) {
            throw new Exception("Título já está {$conta->status}.");
        }

        $valorAtualizado = round($valorAtualizado, 2);
        if ($valorAtualizado <= 0) {
            throw new Exception('Valor atualizado deve ser maior que zero.');
        }

        $hoje = now('America/Fortaleza')->toDateString();
        if ($novaDataVencimento < $hoje) {
            throw new Exception('A data de vencimento da cobrança atualizada não pode ser anterior a hoje.');
        }

        $cliente = $conta->cliente;
        if (! $cliente) {
            throw new Exception('Parcela sem cliente vinculado.');
        }

        $cpfCnpj = preg_replace('/\D/', '', (string) ($cliente->cpf ?? ''));
        if (! in_array(strlen($cpfCnpj), [11, 14], true)) {
            throw new Exception('Cliente sem CPF/CNPJ válido cadastrado. Atualize o cadastro do cliente antes de gerar o Pix/Boleto.');
        }

        if ($conta->inter_codigo_solicitacao) {
            $this->consultar($conta);
            $conta->refresh();
            if ($conta->status === 'recebido' || $conta->inter_situacao === 'RECEBIDO') {
                throw new Exception('Este título já consta como RECEBIDO no Inter; aguarde a importação do extrato para baixa automática.');
            }
            if (! in_array($conta->inter_situacao, ['CANCELADO', 'EXPIRADO'], true)) {
                $this->cancelar($conta, 'ACERTOS');
            }
        }

        $payload = [
            'seuNumero' => substr($conta->id . 'A' . substr((string) time(), -6), 0, 15),
            'valorNominal' => $valorAtualizado,
            'dataVencimento' => $novaDataVencimento,
            'numDiasAgenda' => max(0, min(60, $numDiasAgenda)),
            'pagador' => [
                'cpfCnpj' => $cpfCnpj,
                'tipoPessoa' => strlen($cpfCnpj) > 11 ? 'JURIDICA' : 'FISICA',
                'nome' => $cliente->nome,
                'endereco' => trim((string) ($cliente->logradouro ?? '')) ?: 'Nao informado',
                'numero' => trim((string) ($cliente->numero ?? '')) ?: 'SN',
                'bairro' => trim((string) ($cliente->bairro ?? '')) ?: 'Nao informado',
                'cidade' => trim((string) ($cliente->cidade ?? '')) ?: 'Caucaia',
                'uf' => trim((string) ($cliente->estado ?? '')) ?: 'CE',
                'cep' => strlen(preg_replace('/\D/', '', (string) ($cliente->cep ?? ''))) === 8 ? preg_replace('/\D/', '', (string) $cliente->cep) : '61600000',
            ],
            'mensagem' => [
                'linha1' => mb_substr(trim((string) $conta->descricao) . ' (Atualizado)', 0, 78),
                'linha2' => 'Venc. original ' . ($conta->data_vencimento?->format('d/m/Y') ?? '-') . ' - Encargos inclusos',
            ],
        ];

        $complementoPagador = trim((string) ($cliente->complemento ?? ''));
        if ($complementoPagador !== '') {
            $payload['pagador']['complemento'] = mb_substr($complementoPagador, 0, 30);
        }

        foreach (preg_split('/[;,\s]+/', (string) ($cliente->email ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 50) {
                $payload['pagador']['email'] = $email;
                break;
            }
        }

        $res = $this->http()->withToken($this->token())
            ->post("{$this->baseUrl}/cobranca/v3/cobrancas", $payload);

        if ($res->failed()) {
            throw new Exception('Falha ao gerar cobrança atualizada no Inter: ' . $res->body());
        }

        $data = $res->json();
        $codigo = $data['codigoSolicitacao'] ?? null;
        if (! $codigo) {
            throw new Exception('Inter não retornou codigoSolicitacao na cobrança atualizada.');
        }

        $nota = '[' . now('America/Fortaleza')->format('d/m/Y H:i') . '] Pix/Boleto atualizado gerado no Inter: R$ '
            . number_format($valorAtualizado, 2, ',', '.')
            . ' (venc. ' . \Carbon\Carbon::parse($novaDataVencimento)->format('d/m/Y') . ')';

        $obsAtual = trim((string) ($conta->observacoes ?? ''));
        $conta->update([
            'inter_codigo_solicitacao' => $codigo,
            'inter_situacao' => 'A_RECEBER',
            'inter_emitido_em' => now(),
            'inter_nosso_numero' => null,
            'inter_linha_digitavel' => null,
            'inter_pix_copia_cola' => null,
            'inter_txid' => null,
            'observacoes' => $obsAtual !== '' ? ($nota . "\n" . $obsAtual) : $nota,
        ]);

        $consulta = $this->consultar($conta->fresh());
        $conta->refresh();
        if (blank($conta->inter_pix_copia_cola) && blank($conta->inter_linha_digitavel)) {
            usleep(900000);
            $consulta = $this->consultar($conta->fresh());
        }

        return $consulta;
    }

    public function registrarWebhook(string $url): array
    {
        $res = $this->http()->withToken($this->token())
            ->put("{$this->baseUrl}/cobranca/v3/cobrancas/webhook", [
                'webhookUrl' => $url,
            ]);
        if ($res->failed()) throw new Exception('Falha ao registrar webhook: ' . $res->body());
        return $res->json() ?? ['status' => 'registrado'];
    }
}
