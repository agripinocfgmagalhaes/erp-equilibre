<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LancamentoCompraItem extends Model
{
    protected $table = 'lancamento_compra_itens';

    protected $fillable = [
        'lancamento_compra_id',
        'produto_id',
        'fase_padrao_id',
        'descricao',
        'unidade',
        'quantidade',
        'valor_unitario',
        'valor_total',
        'observacoes',
    ];

    protected $casts = [
        'quantidade' => 'decimal:3',
        'valor_unitario' => 'decimal:2',
        'valor_total' => 'decimal:2',
    ];

    public function lancamentoCompra(): BelongsTo { return $this->belongsTo(LancamentoCompra::class); }
    public function produto(): BelongsTo { return $this->belongsTo(Produto::class); }
    public function fasePadrao(): BelongsTo { return $this->belongsTo(FasePadrao::class, 'fase_padrao_id'); }

    protected static function booted(): void
    {
        static::saving(function (LancamentoCompraItem $item) {
            $item->valor_total = round((float) $item->quantidade * (float) $item->valor_unitario, 2);
            if (! $item->produto_id && filled($item->descricao)) {
                $item->produto_id = Produto::where('nome', trim($item->descricao))->value('id');
            }
            if ($item->produto_id && empty($item->descricao)) {
                $item->descricao = $item->produto?->nome ?? 'Item';
            }
            if (! $item->fase_padrao_id && $item->lancamentoCompra?->fase_padrao_id) {
                $item->fase_padrao_id = $item->lancamentoCompra->fase_padrao_id;
            }
        });

        static::saved(function (LancamentoCompraItem $item) {
            $item->lancamentoCompra?->recalcularTotal();
        });

        static::deleted(function (LancamentoCompraItem $item) {
            $item->lancamentoCompra?->recalcularTotal();
        });
    }
}