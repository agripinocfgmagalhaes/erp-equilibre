<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ConfiguracaoInter extends Model
{
    protected $table = 'configuracoes_inter';
    protected $fillable = ['apelido', 'ativo', 'padrao', 'ambiente', 'client_id', 'client_secret', 'conta_corrente', 'cedente_cnpj', 'cert_path', 'key_path', 'conta_bancaria_id'];
    protected $hidden = ['client_secret'];
    protected $casts = ['client_secret' => 'encrypted', 'ativo' => 'boolean', 'padrao' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(function (self $c) {
            if ($c->padrao) {
                static::where('id', '!=', $c->id)->where('padrao', true)->update(['padrao' => false]);
            }
        });
    }

    /** Conta padrao: usada quando o registro nao define conta. */
    public static function atual(): self
    {
        return static::where('ativo', true)->orderByDesc('padrao')->orderBy('id')->first()
            ?? static::firstOrCreate(['id' => 1]);
    }

    /** Conta Inter de um ContaReceber/ContaPagar: inter_conta_id > conta bancaria vinculada > padrao (so se houver 1 ativa). */
    public static function resolverPara($registro): self
    {
        if ($registro->inter_conta_id) {
            return static::findOrFail($registro->inter_conta_id);
        }
        $ativas = static::where('ativo', true)->get();
        if ($registro->conta_bancaria_id && ($c = $ativas->firstWhere('conta_bancaria_id', $registro->conta_bancaria_id))) {
            return $c;
        }
        if ($registro->conta_bancaria_id && $ativas->count() > 1) {
            throw new \Exception('Ha mais de uma conta Inter ativa: informe a Conta Bancaria do titulo (vinculada a uma conta Inter).');
        }
        return static::atual();
    }

    public function certFullPath(): ?string
    {
        return $this->cert_path ? Storage::disk('local')->path($this->cert_path) : null;
    }

    public function keyFullPath(): ?string
    {
        return $this->key_path ? Storage::disk('local')->path($this->key_path) : null;
    }

    public function contaBancaria() { return $this->belongsTo(\App\Models\ContaBancaria::class); }

    public function configurado(): bool
    {
        return $this->client_id && $this->client_secret && $this->cert_path && $this->key_path;
    }
}
