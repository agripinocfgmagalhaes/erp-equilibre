<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class LancamentoCompra extends Model
{
    protected $table = 'lancamentos_compra';

    protected $fillable = [
        'tipo_documento',
        'numero_documento',
        'serie',
        'chave_acesso',
        'fornecedor_id',
        'projeto_id',
        'fase_padrao_id',
        'plano_conta_id',
        'conta_bancaria_id',
        'pedido_compra_id',
        'data_emissao',
        'valor_total',
        'status',
        'anexo_path',
        'observacoes',
    ];

    protected $casts = [
        'data_emissao' => 'date',
        'valor_total' => 'decimal:2',
    ];

    public const TIPOS_DOCUMENTO = [
        'nfe' => 'NF-e',
        'nfce' => 'Cupom Fiscal (NFC-e)',
        'nfse' => 'NFS-e',
        'recibo' => 'Recibo',
        'outros' => 'Outros',
    ];

    public const STATUS_LABELS = [
        'rascunho' => 'Rascunho',
        'lancado' => 'Lançado no Financeiro',
        'cancelado' => 'Cancelado',
    ];

    public function fornecedor(): BelongsTo { return $this->belongsTo(Fornecedor::class); }
    public function projeto(): BelongsTo { return $this->belongsTo(Projeto::class); }
    public function fasePadrao(): BelongsTo { return $this->belongsTo(FasePadrao::class, 'fase_padrao_id'); }
    public function planoConta(): BelongsTo { return $this->belongsTo(PlanoConta::class); }
    public function contaBancaria(): BelongsTo { return $this->belongsTo(ContaBancaria::class); }
    public function pedidoCompra(): BelongsTo { return $this->belongsTo(PedidoCompra::class); }
    public function itens(): HasMany { return $this->hasMany(LancamentoCompraItem::class); }
    public function contasPagar(): HasMany { return $this->hasMany(ContaPagar::class); }

    public function recalcularTotal(): void
    {
        $this->updateQuietly(['valor_total' => $this->itens()->sum('valor_total')]);
    }

    public function gerarContasPagar(array $parcelas): int
    {
        $parcelas = array_values(array_filter($parcelas, fn ($p) => \App\Filament\Resources\LancamentoCompraResource::parseMoney($p['valor'] ?? 0) > 0));
        if (empty($parcelas)) {
            $parcelas = [[
                'vencimento' => $this->data_emissao?->toDateString() ?? now()->toDateString(),
                'valor' => (float) $this->valor_total,
            ]];
        }

        $qtd = count($parcelas);
        $tipoLabel = self::TIPOS_DOCUMENTO[$this->tipo_documento] ?? 'Doc';
        $docBase = $this->numero_documento ? "{$tipoLabel} {$this->numero_documento}" : "{$tipoLabel} #{$this->id}";
        $descBase = trim($docBase . ' - ' . ($this->fornecedor?->nome ?? 'Compra'));
        $fasePadraoId = $this->fase_padrao_id ?: $this->itens()->whereNotNull('fase_padrao_id')->value('fase_padrao_id');
        $planoContaId = $this->plano_conta_id ?: PlanoConta::where('tipo', 'despesa')->where('nome', 'like', '%Material%')->value('id');

        DB::transaction(function () use ($parcelas, $qtd, $docBase, $descBase, $fasePadraoId, $planoContaId) {
            foreach ($parcelas as $idx => $p) {
                $n = $idx + 1;
                $sufixo = $qtd > 1 ? " ({$n}/{$qtd})" : '';
                $docSufixo = $qtd > 1 ? " - {$n}/{$qtd}" : '';

                ContaPagar::create([
                    'descricao' => $descBase . $sufixo,
                    'numero_documento' => $docBase . $docSufixo,
                    'contato_tipo' => 'fornecedor',
                    'contato_id' => $this->fornecedor_id,
                    'projeto_id' => $this->projeto_id,
                    'fase_padrao_id' => $fasePadraoId,
                    'plano_conta_id' => $planoContaId,
                    'conta_bancaria_id' => $this->conta_bancaria_id,
                    'pedido_compra_id' => $this->pedido_compra_id,
                    'lancamento_compra_id' => $this->id,
                    'valor' => \App\Filament\Resources\LancamentoCompraResource::parseMoney($p['valor']),
                    'data_vencimento' => $p['vencimento'],
                    'status' => 'aberto',
                ]);
            }

            $this->update(['status' => 'lancado']);
        });

        return $qtd;
    }
}