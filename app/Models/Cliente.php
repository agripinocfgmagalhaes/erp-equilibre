<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Cliente extends Model
{
    protected $fillable = [
        'nome', 'cpf', 'email', 'telefone', 'whatsapp',
        'renda_familiar', 'estado_civil', 'profissao',
        'conjuge_nome', 'conjuge_cpf', 'conjuge_renda', 'conjuge_profissao', 'conjuge_email', 'conjuge_telefone',
        'cep', 'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'estado',
        'observacoes', 'ativo',
    ];
    protected $casts = [
        'ativo' => 'boolean',
        'renda_familiar' => 'decimal:2',
        'conjuge_renda' => 'decimal:2',
    ];

    public const ESTADOS_CIVIS = [
        'solteiro' => 'Solteiro(a)',
        'casado' => 'Casado(a)',
        'divorciado' => 'Divorciado(a)',
        'viuvo' => 'Viúvo(a)',
        'uniao_estavel' => 'União Estável',
    ];

    public function contasReceber(): HasMany { return $this->hasMany(\App\Models\ContaReceber::class); }
    public function contratosVenda(): HasMany { return $this->hasMany(\App\Models\ContratoVenda::class); }
    public function cobrancaInteracoes(): HasMany { return $this->hasMany(\App\Models\CobrancaInteracao::class)->latest('id'); }

    public function temConjuge(): bool
    {
        return in_array($this->estado_civil, ['casado', 'uniao_estavel'], true);
    }
}
