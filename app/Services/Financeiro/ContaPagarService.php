<?php

namespace App\Services\Financeiro;

use App\Models\ContaBancaria;
use App\Models\ContaPagar;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ContaPagarService
{
    public function darBaixa(ContaPagar $conta, float $valorPago, ?string $dataPagamento = null, ?int $contaBancariaId = null): ContaPagar
    {
        if (in_array($conta->status, ['pago', 'cancelado'], true)) {
            throw new InvalidArgumentException("Título já está {$conta->status}.");
        }

        if ($valorPago <= 0) {
            throw new InvalidArgumentException('Valor pago deve ser maior que zero.');
        }

        $contaBancariaId = $contaBancariaId ?: $conta->conta_bancaria_id;

        if (! $contaBancariaId) {
            throw new InvalidArgumentException('Informe a conta bancária para realizar a baixa.');
        }

        if (! ContaBancaria::whereKey($contaBancariaId)->where('ativo', true)->exists()) {
            throw new InvalidArgumentException('Conta bancária inválida ou inativa.');
        }

        $dataPagamento = $dataPagamento ?? now()->toDateString();

        return DB::transaction(function () use ($conta, $valorPago, $dataPagamento, $contaBancariaId) {
            $locked = ContaPagar::lockForUpdate()->findOrFail($conta->id);

            if (in_array($locked->status, ['pago', 'cancelado'], true)) {
                throw new InvalidArgumentException("Título já está {$locked->status}.");
            }

            $locked->update([
                'valor_pago' => $valorPago,
                'juros_multa' => max(0, round($valorPago - (float) $locked->valor, 2)),
                'data_pagamento' => $dataPagamento,
                'conta_bancaria_id' => $contaBancariaId,
                'status' => $valorPago >= (float) $locked->valor ? 'pago' : 'aberto',
            ]);

            if ($valorPago >= (float) $locked->valor && $locked->medicao) {
                $locked->medicao->update(['status' => 'paga']);
            }

            return $locked->fresh();
        });
    }
}
