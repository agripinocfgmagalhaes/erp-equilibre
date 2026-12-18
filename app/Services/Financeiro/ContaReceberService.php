<?php

namespace App\Services\Financeiro;

use App\Models\ContaBancaria;
use App\Models\ContaReceber;
use App\Services\InterBoletoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ContaReceberService
{
    /**
     * @param float $valorPago Valor DESTE pagamento (não o acumulado). Somado ao que já
     *                         havia sido recebido antes, para suportar baixa parcial em varias vezes.
     */
    public function darBaixa(ContaReceber $conta, float $valorPago, ?string $dataRecebimento = null, ?int $contaBancariaId = null, bool $permitirExcedente = false): ContaReceber
    {
        if (in_array($conta->status, ['recebido', 'cancelado'], true)) {
            throw new InvalidArgumentException("Título já está {$conta->status}.");
        }

        if ($valorPago <= 0) {
            throw new InvalidArgumentException('Valor recebido deve ser maior que zero.');
        }

        $totalRecebido = round((float) $conta->valor_recebido + $valorPago, 2);

        if (! $permitirExcedente && $totalRecebido > (float) $conta->valor + 0.01) {
            $restante = round((float) $conta->valor - (float) $conta->valor_recebido, 2);
            throw new InvalidArgumentException("Valor excede o saldo em aberto do título (restam R$ " . number_format($restante, 2, ',', '.') . ").");
        }

        $contaBancariaId = $contaBancariaId ?? $conta->conta_bancaria_id;

        if ($contaBancariaId && ! ContaBancaria::whereKey($contaBancariaId)->where('ativo', true)->exists()) {
            throw new InvalidArgumentException('Conta bancária inválida ou inativa.');
        }

        $dataRecebimento = $dataRecebimento ?? now()->toDateString();

        DB::transaction(function () use ($conta, $totalRecebido, $dataRecebimento, $contaBancariaId) {
            $conta->update([
                'valor_recebido' => $totalRecebido,
                'data_recebimento' => $dataRecebimento,
                'conta_bancaria_id' => $contaBancariaId,
                'status' => $totalRecebido >= round((float) $conta->valor - 0.99, 2) ? 'recebido' : 'parcial',
            ]);
        });

        $conta = $conta->fresh();

        // Se quitou o título e havia boleto ativo no Inter (não pago pelo próprio boleto), cancela no Inter para evitar duplicidade
        if ($conta->status === 'recebido'
            && $conta->inter_codigo_solicitacao
            && ! in_array($conta->inter_situacao, ['RECEBIDO', 'CANCELADO', 'EXPIRADO'], true)) {
            try {
                app(InterBoletoService::class)->cancelar($conta, 'PAGODIRETOAOCREDOR');
                Log::info("Boleto {$conta->inter_codigo_solicitacao} cancelado automaticamente após quitação do título #{$conta->id}.");
            } catch (\Throwable $e) {
                if (str_contains($e->getMessage(), 'RECEBIDO')) {
                    $conta->update(['inter_situacao' => 'RECEBIDO']);
                } elseif (str_contains($e->getMessage(), 'CANCELADO')) {
                    $conta->update(['inter_situacao' => 'CANCELADO']);
                } else {
                    Log::warning("Falha ao cancelar boleto {$conta->inter_codigo_solicitacao} do título #{$conta->id} após baixa: " . $e->getMessage());
                }
            }
        }

        return $conta;
    }
}
