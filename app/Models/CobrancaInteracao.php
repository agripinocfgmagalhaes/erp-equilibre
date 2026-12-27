<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CobrancaInteracao extends Model
{
    protected $table = 'cobranca_interacoes';

    protected $fillable = [
        'cliente_id',
        'conta_receber_id',
        'user_id',
        'canal',
        'resultado',
        'data_promessa',
        'valor_prometido',
        'observacao',
    ];

    protected $casts = [
        'data_promessa' => 'date',
        'valor_prometido' => 'decimal:2',
    ];

    public const CANAIS = [
        'whatsapp' => 'WhatsApp',
        'ligacao' => 'Ligação',
        'presencial' => 'Presencial',
        'email' => 'E-mail',
        'sistema' => 'Sistema',
    ];

    public const RESULTADOS = [
        'enviado_cobranca' => 'Cobrança enviada',
        'sem_resposta' => 'Sem resposta',
        'prometeu_pagar' => 'Prometeu pagar',
        'pediu_segunda_via' => 'Pediu 2ª via / Pix',
        'pix_atualizado_gerado' => 'Pix/Boleto atualizado gerado',
        'em_negociacao' => 'Em negociação',
        'risco_distrato' => 'Risco de distrato',
        'enviado_protesto' => 'Encaminhado p/ protesto',
        'outro' => 'Outro',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function contaReceber(): BelongsTo
    {
        return $this->belongsTo(ContaReceber::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resultadoLabel(): string
    {
        return self::RESULTADOS[$this->resultado] ?? $this->resultado;
    }

    public function canalLabel(): string
    {
        return self::CANAIS[$this->canal] ?? $this->canal;
    }
}