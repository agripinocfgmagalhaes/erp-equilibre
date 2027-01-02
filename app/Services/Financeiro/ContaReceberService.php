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
        if ($valorPago <= 0) {
            throw new InvalidArgumentException('Valor recebido deve ser maior que zero.');
        }

        $dataRecebimento = $dataRecebimento ?? now()->toDateString();

        $conta = DB::transaction(function () use ($conta, $valorPago, $dataRecebimento, $contaBancariaId, $permitirExcedente) {
            $locked = ContaReceber::lockForUpdate()->findOrFail($conta->id);

            if (in_array($locked->status, ['recebido', 'cancelado'], true)) {
                throw new InvalidArgumentException("Título já está {$locked->status}.");
            }

            $totalRecebido = round((float) $locked->valor_recebido + $valorPago, 2);
            $valorOriginal = round((float) $locked->valor, 2);

            if (! $permitirExcedente && $totalRecebido > $valorOriginal + 0.01) {
                $restante = round($valorOriginal - (float) $locked->valor_recebido, 2);
                throw new InvalidArgumentException("Valor excede o saldo em aberto do título (restam R$ " . number_format($restante, 2, ',', '.') . ").");
            }

            $contaBancariaIdFinal = $contaBancariaId ?: $locked->conta_bancaria_id;

            if (! $contaBancariaIdFinal) {
                throw new InvalidArgumentException('Informe a conta bancária para realizar a baixa.');
            }

            if (! ContaBancaria::whereKey($contaBancariaIdFinal)->where('ativo', true)->exists()) {
                throw new InvalidArgumentException('Conta bancária inválida ou inativa.');
            }

            $ehParcial = $totalRecebido < round($valorOriginal - 0.99, 2);

            if ($ehParcial) {
                $saldoRestante = round($valorOriginal - $totalRecebido, 2);

                // Cria o novo título com o saldo restante, mantendo a mesma data de vencimento
                $colunasInter = array_values(array_filter(
                    array_keys($locked->getAttributes()),
                    fn (string $col) => str_starts_with($col, 'inter_')
                ));

                $novoTitulo = $locked->replicate(array_merge(
                    ['valor_recebido', 'data_recebimento', 'status', 'juros_multa', 'conciliado_bancariamente'],
                    $colunasInter
                ));

                $descricaoBase = rtrim((string) $locked->descricao);
                $novoTitulo->descricao = str_ends_with($descricaoBase, '(Saldo)')
                    ? $descricaoBase
                    : $descricaoBase . ' (Saldo)';
                $novoTitulo->valor = $saldoRestante;
                $novoTitulo->valor_recebido = 0;
                $novoTitulo->data_recebimento = null;
                $novoTitulo->status = ($locked->data_vencimento && $locked->data_vencimento->isPast()) ? 'vencido' : 'aberto';
                $novoTitulo->save();

                // Encerra o título original pelo valor efetivamente recebido
                $locked->update([
                    'valor' => $totalRecebido,
                    'valor_recebido' => $totalRecebido,
                    'data_recebimento' => $dataRecebimento,
                    'conta_bancaria_id' => $contaBancariaIdFinal,
                    'status' => 'recebido',
                ]);
            } else {
                $locked->update([
                    'valor_recebido' => $totalRecebido,
                    'data_recebimento' => $dataRecebimento,
                    'conta_bancaria_id' => $contaBancariaIdFinal,
                    'status' => 'recebido',
                ]);
            }

            return $locked->fresh();
        });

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
