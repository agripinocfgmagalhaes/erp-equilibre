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
                'endereco' => $cliente->logradouro ?? 'Nao informado',
                'numero' => $cliente->numero ?? 'SN',
                'bairro' => $cliente->bairro ?? 'Nao informado',
                'cidade' => $cliente->cidade ?? 'Caucaia',
                'uf' => $cliente->estado ?? 'CE',
                'cep' => preg_replace('/\D/', '', $cliente->cep ?? '61600000'),
            ],
            'mensagem' => ['linha1' => $conta->descricao],
            'multa' => ['codigo' => 'PERCENTUAL', 'taxa' => 2.00],
            'mora' => ['codigo' => 'TAXAMENSAL', 'taxa' => 1.00],
        ];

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
        ]);

        if (($data['cobranca']['situacao'] ?? null) === 'RECEBIDO' && ! in_array($conta->status, ['recebido', 'cancelado'], true)) {
            // baixa pelo valor realmente recebido pelo Inter (inclui multa/juros); a diferença vira juros_multa
            $recebido = (float) ($data['cobranca']['valorTotalRecebido'] ?? $data['cobranca']['valorTotalRecebimento'] ?? 0);
            $pago = round($recebido - (float) $conta->valor_recebido, 2);
            if ($pago <= 0) {
                $pago = round((float) $conta->valor - (float) $conta->valor_recebido, 2);
            }
            $dataPagamento = substr((string) ($data['cobranca']['dataSituacao'] ?? now()->toDateString()), 0, 10);
            app(\App\Services\Financeiro\ContaReceberService::class)->darBaixa($conta->fresh(), $pago, $dataPagamento, null, true);
        }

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
        if ($conta->inter_situacao !== 'CANCELADO') {
            $this->cancelar($conta, $motivo);
        }
        $conta->update([
            'inter_codigo_solicitacao' => null, 'inter_situacao' => null, 'inter_emitido_em' => null,
            'inter_nosso_numero' => null, 'inter_linha_digitavel' => null, 'inter_pix_copia_cola' => null, 'inter_conta_id' => null,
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
            if ($conta->inter_situacao !== 'CANCELADO') {
                $this->cancelar($conta);
            }
        }
        $conta->update($novos + [
            'inter_codigo_solicitacao' => null, 'inter_situacao' => null, 'inter_emitido_em' => null,
            'inter_nosso_numero' => null, 'inter_linha_digitavel' => null, 'inter_pix_copia_cola' => null, 'inter_conta_id' => null,
        ]);
        $res = $this->emitir($conta->fresh(), true);
        if ($antigo && $conta->fresh()->inter_codigo_solicitacao === $antigo) {
            throw new Exception('Inter retornou o boleto antigo; verifique no app do Inter.');
        }
        return $res;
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
