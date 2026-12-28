<?php

namespace App\Services\Financeiro;

use App\Models\ContaBancaria;
use App\Models\ContaReceber;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ContaReceberService
{
    /**
     * @param float $valorPago Valor DESTE pagamento (não o acumulado).
     *                         Quando menor que o saldo, quita o título pelo valor pago
     *                         e cria um novo título em aberto com o saldo restante.
     */
    public function darBaixa(ContaReceber $conta, float $valorPago, ?string $dataRecebimento = null, ?int $contaBancariaId = null, bool $permitirExcedente = false, bool $cancelarBoletoInter = true): ContaReceber
    {
        if (in_array($conta->status, ['recebido', 'cancelado'], true)) {
            throw new InvalidArgumentException("Título já está {$conta->status}.");
        }

        if ($valorPago <= 0) {
            throw new InvalidArgumentException('Valor recebido deve ser maior que zero.');
        }

        $totalRecebido = round((float) $conta->valor_recebido + $valorPago, 2);
        $valorOriginal = round((float) $conta->valor, 2);

        if (! $permitirExcedente && $totalRecebido > $valorOriginal + 0.01) {
            $restante = round($valorOriginal - (float) $conta->valor_recebido, 2);
            throw new InvalidArgumentException("Valor excede o saldo em aberto do título (restam R$ " . number_format($restante, 2, ',', '.') . ").");
        }

        $contaBancariaId = $contaBancariaId ?: $conta->conta_bancaria_id;

        if (! $contaBancariaId) {
            throw new InvalidArgumentException('Informe a conta bancária para realizar a baixa.');
        }

        if (! ContaBancaria::whereKey($contaBancariaId)->where('ativo', true)->exists()) {
            throw new InvalidArgumentException('Conta bancária inválida ou inativa.');
        }

        $dataRecebimento = $dataRecebimento ?? now()->toDateString();
        $ehParcial = $totalRecebido < round($valorOriginal - 0.99, 2);

        DB::transaction(function () use ($conta, $totalRecebido, $valorOriginal, $dataRecebimento, $contaBancariaId, $ehParcial) {
            if ($ehParcial) {
                $saldoRestante = round($valorOriginal - $totalRecebido, 2);

                // Cria o novo título com o saldo restante, mantendo a mesma data de vencimento
                $colunasInter = array_values(array_filter(
                    array_keys($conta->getAttributes()),
                    fn (string $col) => str_starts_with($col, 'inter_')
                ));

                $novoTitulo = $conta->replicate(array_merge(
                    ['valor_recebido', 'data_recebimento', 'status', 'juros_multa', 'conciliado_bancariamente'],
                    $colunasInter
                ));

                $descricaoBase = rtrim((string) $conta->descricao);
                $novoTitulo->descricao = str_ends_with($descricaoBase, '(Saldo)')
                    ? $descricaoBase
                    : $descricaoBase . ' (Saldo)';
                $novoTitulo->valor = $saldoRestante;
                $novoTitulo->valor_recebido = 0;
                $novoTitulo->data_recebimento = null;
                $novoTitulo->status = ($conta->data_vencimento && $conta->data_vencimento->isPast()) ? 'vencido' : 'aberto';
                $novoTitulo->save();

                // Encerra o título original pelo valor efetivamente recebido
                $conta->update([
                    'valor' => $totalRecebido,
                    'valor_recebido' => $totalRecebido,
                    'data_recebimento' => $dataRecebimento,
                    'conta_bancaria_id' => $contaBancariaId,
                    'status' => 'recebido',
                ]);
            } else {
                $conta->update([
                    'valor_recebido' => $totalRecebido,
                    'data_recebimento' => $dataRecebimento,
                    'conta_bancaria_id' => $contaBancariaId,
                    'status' => 'recebido',
                ]);
            }
        });

        $conta = $conta->fresh();

        // Se quitou o título e havia boleto ativo no Inter (não pago pelo próprio boleto), agenda cancelamento em fila
        if ($cancelarBoletoInter
            && $conta->status === 'recebido'
            && $conta->inter_codigo_solicitacao
            && ! in_array($conta->inter_situacao, ['RECEBIDO', 'CANCELADO', 'EXPIRADO'], true)) {
            \App\Jobs\CancelarBoletoInterJob::dispatch($conta->id, 'PAGODIRETOAOCREDOR');
        }

        return $conta;
    }
}
