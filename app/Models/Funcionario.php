<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Funcionario extends Model
{
    protected $table = 'prestadores';

    protected $fillable = [
        'nome', 'cpf', 'cpf_cnpj', 'telefone', 'chave_pix', 'tipo_chave_pix',
        'funcao', 'data_entrada', 'data_saida', 'status', 'foto_documento_path',
        'projeto_id', 'comentarios', 'eh_funcionario', 'eh_prestador', 'ativo',
    ];

    protected $casts = [
        'data_entrada' => 'date',
        'data_saida' => 'date',
        'eh_funcionario' => 'boolean',
        'eh_prestador' => 'boolean',
        'ativo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('eh_funcionario', function (Builder $builder) {
            $builder->where('prestadores.eh_funcionario', true);
        });

        static::creating(function (self $model) {
            $model->eh_funcionario = true;
            if (! isset($model->attributes['eh_prestador'])) {
                $model->eh_prestador = false;
            }
            $status = $model->status ?? 'ativo';
            $model->status = $status;
            $model->ativo = ($status === 'ativo');
        });

        static::updating(function (self $model) {
            if ($model->isDirty('status')) {
                $model->ativo = ($model->status === 'ativo');
            }
        });
    }

    public function getCpfAttribute(): ?string
    {
        return $this->attributes['cpf_cnpj'] ?? null;
    }

    public function setCpfAttribute(?string $value): void
    {
        $this->attributes['cpf_cnpj'] = $value;
    }

    public function projeto(): BelongsTo { return $this->belongsTo(Projeto::class); }
    public function diarias(): HasMany { return $this->hasMany(FuncionarioDiaria::class, 'funcionario_id'); }
    public function presencas(): HasMany { return $this->hasMany(FuncionarioPresenca::class, 'funcionario_id'); }
    public function fechamentos(): HasMany { return $this->hasMany(FolhaFechamento::class, 'funcionario_id'); }

    public function diariaAtual(): ?FuncionarioDiaria
    {
        return $this->diarias()->whereNull('vigente_ate')->latest('vigente_desde')->first()
            ?? $this->diarias()->latest('vigente_desde')->first();
    }

    public function scopePendentes($query) { return $query->where('status', 'pendente'); }
    public function scopeAtivos($query) { return $query->where('status', 'ativo'); }
}
