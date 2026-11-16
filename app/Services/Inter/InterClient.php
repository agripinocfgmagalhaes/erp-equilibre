<?php

namespace App\Services\Inter;

use App\Models\InterConta;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP do Banco Inter por conta (mTLS + OAuth2).
 * Uso: InterClient::para($conta)->api('extrato.read')->get('/banking/v2/extrato', [...])
 *      InterClient::para()  -> conta principal
 *      InterClient::para(3) -> conta id 3
 */
class InterClient
{
    public const BASE = 'https://cdpj.partners.bancointer.com.br';

    public function __construct(public readonly InterConta $conta) {}

    public static function para(InterConta|int|null $conta = null): self
    {
        if (is_int($conta)) {
            $conta = InterConta::where('ativo', true)->findOrFail($conta);
        }
        $conta ??= InterConta::principal() ?? throw new \RuntimeException('Nenhuma conta Inter cadastrada/ativa.');

        return new self($conta);
    }

    private function base(): PendingRequest
    {
        return Http::baseUrl(self::BASE)->timeout(30)->withOptions([
            'cert'    => $this->conta->certAbs(),
            'ssl_key' => $this->conta->keyAbs(),
        ]);
    }

    public function token(string $scope, bool $fresh = false): string
    {
        $key = "inter.token.{$this->conta->id}." . md5($scope);
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 3000, fn () => $this->base()->asForm()->post('/oauth/v2/token', [
            'client_id'     => $this->conta->client_id,
            'client_secret' => $this->conta->client_secret,
            'grant_type'    => 'client_credentials',
            'scope'         => $scope,
        ])->throw()->json('access_token'));
    }

    public function api(string $scope): PendingRequest
    {
        return $this->base()
            ->withToken($this->token($scope))
            ->withHeaders(['x-conta-corrente' => $this->conta->conta_corrente])
            ->acceptJson();
    }
}
