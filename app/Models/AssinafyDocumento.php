<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssinafyDocumento extends Model
{
    protected $table = 'assinafy_documentos';

    protected $fillable = [
        'assinafy_envio_id',
        'tipo',
        'nome_arquivo',
        'assinafy_document_id',
        'status',
        'signatarios_status_json',
        'pdf_original_path',
        'pdf_assinado_path',
        'enviado_em',
        'assinado_em',
        'ultimo_payload_json',
    ];

    protected $casts = [
        'signatarios_status_json' => 'array',
        'ultimo_payload_json' => 'array',
        'enviado_em' => 'datetime',
        'assinado_em' => 'datetime',
    ];

    public function envio(): BelongsTo
    {
        return $this->belongsTo(AssinafyEnvio::class, 'assinafy_envio_id');
    }

    public function tipoLabel(): string
    {
        return match ($this->tipo) {
            'contrato' => 'Contrato',
            'confissao_divida' => 'Confissão de Dívida',
            'aditivo' => 'Aditivo',
            'distrato' => 'Distrato',
            default => ucfirst(str_replace('_', ' ', (string) $this->tipo)),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pendente' => 'Pendente',
            'enviado' => 'Enviado',
            'visualizado' => 'Visualizado',
            'assinado_cliente' => 'Cliente Assinou',
            'assinado' => 'Assinado',
            'recusado' => 'Recusado',
            'cancelado' => 'Cancelado',
            'erro' => 'Erro',
            default => ucfirst((string) $this->status),
        };
    }
}