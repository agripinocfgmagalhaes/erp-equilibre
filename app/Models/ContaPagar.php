<?php

namespace App\Models;

use App\Services\Financeiro\ContaPagarService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContaPagar extends Model
{
    use \Spatie\Activitylog\Traits\LogsActivity;
    protected static $recordEvents = ['updated', 'deleted'];

    public function getActivitylogOptions(): \Spatie\Activitylog\LogOptions
    {
        return \Spatie\Activitylog\LogOptions::defaults()->logAll()->logExcept(['updated_at', 'created_at'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    use \App\Models\Concerns\HerdaContaDoProjeto;

    protected $table = 'contas_pagar';

    protected $fillable = [
        'inter_conta_id','descricao','numero_documento','contato_tipo','contato_id','plano_conta_id','conta_bancaria_id','projeto_id','fase_obra_id','fase_padrao_id','pedido_compra_id','lancamento_compra_id','ordem_servico_id','valor','valor_pago','juros_multa','data_vencimento','data_pagamento','status','conciliado_bancariamente','observacoes','chave_pix_destino','tipo_chave_pix_destino','inter_pix_e2e_id','inter_pix_status','inter_pix_enviado_em'];

    protected $casts = ['valor' => 'decimal:2', 'valor_pago' => 'decimal:2', 'juros_multa' => 'decimal:2', 'data_vencimento' => 'date', 'data_pagamento' => 'date', 'conciliado_bancariamente' => 'boolean', 'inter_pix_enviado_em' => 'datetime'];

    public function planoConta(): BelongsTo { return $this->belongsTo(PlanoConta::class); }
    public function contaBancaria(): BelongsTo { return $this->belongsTo(ContaBancaria::class); }
    public function projeto(): BelongsTo { return $this->belongsTo(Projeto::class); }
    public function faseObra(): BelongsTo { return $this->belongsTo(FaseObra::class); }
    public function fasePadrao(): BelongsTo { return $this->belongsTo(FasePadrao::class, 'fase_padrao_id'); }
    public function pedidoCompra(): BelongsTo { return $this->belongsTo(PedidoCompra::class); }
    public function lancamentoCompra(): BelongsTo { return $this->belongsTo(LancamentoCompra::class); }
    public function ordemServico(): BelongsTo { return $this->belongsTo(OrdenServico::class, 'ordem_servico_id'); }
    public function medicao() { return $this->hasOne(Medicao::class, 'conta_pagar_id'); }

    public function getNomeContatoAttribute(): string
    {
        if (! $this->contato_tipo || ! $this->contato_id) return '—';

        $model = match ($this->contato_tipo) {
            'cliente' => Cliente::find($this->contato_id),
            'corretor' => Corretor::find($this->contato_id),
            'imobiliaria' => Imobiliaria::find($this->contato_id),
            'fornecedor' => Fornecedor::find($this->contato_id),
            'prestador' => Prestador::find($this->contato_id),
            'funcionario' => Prestador::find($this->contato_id),
            default => null,
        };

        return $model ? ucfirst($this->contato_tipo).' - '.$model->nome : '—';
    }

    public function darBaixa(float $valorPago, ?string $dataPagamento = null, ?int $contaBancariaId = null): void
    {
        app(ContaPagarService::class)->darBaixa($this, $valorPago, $dataPagamento, $contaBancariaId);
    }

    public function pixEmAndamento(): bool
    {
        return \App\Services\InterPixPagamentoService::statusEmAndamento($this);
    }

    public function podeEnviarPix(): bool
    {
        if (in_array($this->status, ['pago', 'cancelado'], true)) {
            return false;
        }

        return ! $this->pixEmAndamento();
    }

    protected static function booted(): void
    {
        static::saving(function (ContaPagar $conta) {
            if ($conta->projeto_id) {
                $contaDoProjeto = Projeto::whereKey($conta->projeto_id)->value('conta_bancaria_id');
                if ($contaDoProjeto && (empty($conta->conta_bancaria_id) || ($conta->isDirty('projeto_id') && ! $conta->isDirty('conta_bancaria_id')))) {
                    $conta->conta_bancaria_id = $contaDoProjeto;
                }
            }

            if ($conta->status === 'aberto' && $conta->data_vencimento && $conta->data_vencimento->lt(today())) {
                $conta->status = 'vencido';
            }

            if (in_array($conta->status, ['pago', 'parcial'], true) && empty($conta->conta_bancaria_id)) {
                throw new \InvalidArgumentException('Conta bancária é obrigatória para títulos pagos ou parciais.');
            }
        });
    }
}
