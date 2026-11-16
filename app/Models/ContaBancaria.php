<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ContaBancaria extends Model
{
    protected $table = 'contas_bancarias';
    protected $fillable = ['nome','banco','agencia','conta','tipo','saldo_inicial','ativo'];
    protected $casts = ['saldo_inicial' => 'decimal:2', 'ativo' => 'boolean'];

    protected static function booted(): void
    {
        static::deleting(fn (self $c) => ConfiguracaoInter::where('conta_bancaria_id', $c->id)->update(['ativo' => false, 'padrao' => false]));
    }

    public function integracaoInter(): HasOne
    {
        return $this->hasOne(ConfiguracaoInter::class, 'conta_bancaria_id');
    }

    /** Dados da integracao para preencher o formulario (sem o secret). */
    public static function dadosInter(self $conta): array
    {
        $c = $conta->integracaoInter;
        return [
            'inter_ativo'          => (bool) $c?->ativo,
            'inter_ambiente'       => $c?->ambiente ?? 'producao',
            'inter_cedente_cnpj'   => $c?->cedente_cnpj,
            'inter_conta_corrente' => $c?->conta_corrente,
            'inter_client_id'      => $c?->client_id,
            'inter_cert_path'      => $c?->cert_path,
            'inter_key_path'       => $c?->key_path,
        ];
    }

    /** Salva a conta bancaria e, no mesmo passo, a integracao Inter (campos inter_*). */
    public static function salvarComInter(?self $conta, array $data): self
    {
        $inter = [];
        foreach ($data as $k => $v) {
            if (str_starts_with($k, 'inter_')) {
                $inter[substr($k, 6)] = $v;
                unset($data[$k]);
            }
        }

        return DB::transaction(function () use ($conta, $data, $inter) {
            $conta ??= new static();
            $conta->fill($data)->save();

            $cfg = ConfiguracaoInter::where('conta_bancaria_id', $conta->id)->first();

            if (! (bool) ($inter['ativo'] ?? false)) {
                $cfg?->update(['ativo' => false, 'padrao' => false]);
                return $conta;
            }

            $campos = Arr::only($inter, ['ambiente', 'cedente_cnpj', 'conta_corrente', 'client_id', 'client_secret', 'cert_path', 'key_path']);
            foreach (['cert_path', 'key_path'] as $f) {
                if (isset($campos[$f]) && is_array($campos[$f])) {
                    $campos[$f] = reset($campos[$f]) ?: null;
                }
            }
            $campos = array_filter($campos, fn ($v) => filled($v)); // em branco = manter o atual

            $cfg ??= new ConfiguracaoInter();
            $cfg->fill($campos);
            $cfg->conta_bancaria_id = $conta->id;
            $cfg->apelido = $conta->nome;
            $cfg->ativo = true;
            $cfg->padrao = (bool) $cfg->padrao
                || ! ConfiguracaoInter::where('padrao', true)->where('id', '!=', $cfg->id ?? 0)->exists();
            $cfg->save();

            return $conta;
        });
    }
}
