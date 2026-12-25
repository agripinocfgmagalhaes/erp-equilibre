<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssinafyEnvio extends Model
{
    protected $table = 'assinafy_envios';

    protected $fillable = [
        'contrato_venda_id',
        'empreendimento',
        'unidade',
        'cliente_nome',
        'cliente_cpf',
        'cliente_email',
        'cliente_whatsapp',
        'conjuge_nome',
        'conjuge_email',
        'modo_envio',
        'assinafy_envelope_id',
        'status',
        'signatarios_json',
        'linha_planilha',
        'enviado_em',
        'ultimo_evento_em',
        'ultimo_evento_tipo',
        'assinado_em',
        'observacoes',
    ];

    protected $casts = [
        'signatarios_json' => 'array',
        'enviado_em' => 'datetime',
        'ultimo_evento_em' => 'datetime',
        'assinado_em' => 'datetime',
    ];

    public function contratoVenda(): BelongsTo
    {
        return $this->belongsTo(ContratoVenda::class, 'contrato_venda_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(AssinafyDocumento::class, 'assinafy_envio_id');
    }

    public function documentoPorTipo(string $tipo): ?AssinafyDocumento
    {
        if ($this->relationLoaded('documentos')) {
            return $this->documentos->firstWhere('tipo',$tipo);
        }

        return $this->documentos()->where('tipo',$tipo)->first();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'rascunho' => 'Rascunho',
            'enviado' => 'Aguard. Cliente',
            'visualizado' => 'Visualizado',
            'parcial' => 'Parcial',
            'aguardando_construtora' => 'Aguard. Construtora',
            'assinado' => 'Assinado (Completo)',
            'recusado' => 'Recusado',
            'cancelado' => 'Cancelado',
            'erro' => 'Erro no Envio',
            default => ucfirst((string) $this->status),
        };
    }

    public function diasParado(): ?int
    {
        if (in_array($this->status, ['assinado', 'cancelado', 'rascunho'], true)) {
            return null;
        }

        $base = $this->enviado_em ?? $this->created_at;

        return $base ? (int) $base->diffInDays(now()) : null;
    }

    public function linkWhatsappCobranca(): ?string
    {
        $fone = preg_replace('/\D/', '', (string)$this->cliente_whatsapp);
        if ($fone === '') {
            return null;
        }
        if (strlen($fone) === 10 \vert{}\vert{} strlen($fone) === 11) {
            $fone = '55' .$fone;
        }

        $primeiroNome = explode(' ', trim((string)$this->cliente_nome))[0] ?: 'Cliente';
        $msg = "Olá {$primeiroNome}! Passando para confirmar se você recebeu o link para assinatura eletrônica do contrato e da confissão de dívida da unidade {$this->unidade} ({$this->empreendimento}). Qualquer dúvida na assinatura ou no código de validação, pode falar por aqui!";

        return 'https://wa.me/' . $fone . '?text=' . rawurlencode($msg);
    }

    public function recalcularStatus(): void
    {
        $docs =$this->documentos()->get();
        if ($docs->isEmpty()) {
            return;
        }

        $statuses =$docs->pluck('status')->all();

        if (in_array('recusado', $statuses, true)) {$novo = 'recusado';
        } elseif ($docs->every(fn ($d) => $d->status === 'cancelado')) {$novo = 'cancelado';
        } elseif ($docs->every(fn ($d) => $d->status === 'assinado')) {$novo = 'assinado';
        } elseif ($docs->every(fn ($d) => in_array($d->status, ['assinado_cliente', 'assinado'], true))) {$novo = 'aguardando_construtora';
        } elseif (in_array('assinado', $statuses, true) || in_array('assinado_cliente', $statuses, true)) {$novo = 'parcial';
        } elseif (in_array('visualizado', $statuses, true)) {$novo = 'visualizado';
        } elseif (in_array('enviado', $statuses, true)) {$novo = 'enviado';
        } elseif (in_array('erro', $statuses, true)) {$novo = 'erro';
        } else {
            $novo = 'rascunho';
        }

        $updates = ['status' =>$novo];
        if ($novo === 'assinado' && $this->assinado_em === null) {$updates['assinado_em'] = now();
        }

        $this->update($updates);
    }
}