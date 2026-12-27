<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prestador extends Model
{
    protected $table = 'prestadores';

    protected $fillable = [
        'nome', 'eh_prestador', 'eh_funcionario', 'cpf_cnpj', 'email', 'telefone',
        'chave_pix', 'tipo_chave_pix', 'especialidade', 'funcao', 'data_entrada',
        'data_saida', 'status', 'foto_documento_path', 'projeto_id', 'observacoes',
        'comentarios', 'ativo',
    ];

    protected $casts = [
        'ativo' => 'boolean',
        'eh_prestador' => 'boolean',
        'eh_funcionario' => 'boolean',
        'data_entrada' => 'date',
        'data_saida' => 'date',
    ];

    public function projeto(): BelongsTo { return $this->belongsTo(Projeto::class); }
    public function diarias(): HasMany { return $this->hasMany(FuncionarioDiaria::class, 'funcionario_id'); }
    public function presencas(): HasMany { return $this->hasMany(FuncionarioPresenca::class, 'funcionario_id'); }
    public function fechamentos(): HasMany { return $this->hasMany(FolhaFechamento::class, 'funcionario_id'); }
}
