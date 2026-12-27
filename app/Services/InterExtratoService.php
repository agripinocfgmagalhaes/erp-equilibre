<?php
namespace App\Services;

use App\Models\ConfiguracaoInter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Exception;

class InterExtratoService
{
    private string $baseUrl;
    private ConfiguracaoInter $config;

    public function __construct()
    {
        $this->config = ConfiguracaoInter::atual();
        if (!$this->config->configurado()) {
            throw new Exception('Integracao Inter nao configurada.');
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
        return Cache::remember('inter_token_extrato_' . $this->config->id, 55 * 60, function () {
            $res = $this->http()->asForm()->post("{$this->baseUrl}/oauth/v2/token", [
                'client_id' => $this->config->client_id,
                'client_secret' => $this->config->client_secret,
                'grant_type' => 'client_credentials',
                'scope' => 'extrato.read saldo.read',
            ]);
            if ($res->failed()) throw new Exception('Falha ao autenticar no Inter: ' . $res->body());
            return $res->json('access_token');
        });
    }

    /**
     * CHUTE EDUCADO - path e formato ainda nao confirmados contra a API real.
     * Padrao mais comum entre integracoes de terceiros com o Inter: dataInicio/dataFim (Y-m-d).
     */
    public function buscarExtrato(string $dataInicio, string $dataFim): array
    {
        $res = $this->http()->withToken($this->token())
            ->get("{$this->baseUrl}/banking/v2/extrato", [
                'dataInicio' => $dataInicio,
                'dataFim' => $dataFim,
            ]);

        if ($res->failed()) {
            throw new Exception('Falha ao consultar extrato: ' . $res->body());
        }

        return $res->json();
    }

    public function buscarSaldo(): array
    {
        $res = $this->http()->withToken($this->token())->get("{$this->baseUrl}/banking/v2/saldo");
        if ($res->failed()) {
            throw new Exception('Falha ao consultar saldo: ' . $res->body());
        }
        return $res->json();
    }

    public function buscarExtratoCompleto(string $dataInicio, string $dataFim, int $pagina = 0, int $tamanhoPagina = 100): array
    {
        $res = $this->http()->withToken($this->token())
            ->get("{$this->baseUrl}/banking/v2/extrato/completo", [
                'dataInicio' => $dataInicio,
                'dataFim' => $dataFim,
                'pagina' => $pagina,
                'tamanhoPagina' => $tamanhoPagina,
            ]);

        if ($res->failed()) {
            throw new Exception('Falha ao consultar extrato completo: ' . $res->body());
        }

        return $res->json() ?? [];
    }

    public function buscarTodasTransacoesCompletas(string $dataInicio, string $dataFim, int $maxPaginas = 20): array
    {
        $todas = [];
        for ($pagina = 0; $pagina < $maxPaginas; $pagina++) {
            $resp = $this->buscarExtratoCompleto($dataInicio, $dataFim, $pagina, 100);
            $lote = $resp['transacoes'] ?? [];
            if (! is_array($lote) || empty($lote)) {
                break;
            }
            array_push($todas, ...$lote);
            if (($resp['ultimaPagina'] ?? true) === true) {
                break;
            }
        }

        return $todas;
    }
}
