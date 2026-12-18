<?php

namespace App\Services\Financeiro;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\ContratoVenda;
use App\Services\InterBoletoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ContratoFinanceiroService
{
    public function calcularPMT(float $pv, float $taxaMensalPct, int $n): float
    {
        if ($pv <= 0 || $n <= 0) return 0.0;
        if ($taxaMensalPct <= 0) return round($pv / $n, 2);
        $i = $taxaMensalPct / 100;
        return round($pv * $i / (1 - pow(1 + $i, -$n)), 2);
    }

    /**
     * Cancela os titulos selecionados (incluindo boletos no Inter) e gera novas parcelas renegociadas.
     */
    public function reparcelar(
        ContratoVenda $contrato,
        array $titulosIds,
        bool $incluirEncargos,
        float $valorEntrada,
        ?string $dataEntrada,
        int $qtdParcelas,
        float $taxaJurosMensal,
        string $primeiroVencimento,
        ?int $planoContaId = null
    ): array {
        $titulos = ContaReceber::where('contrato_venda_id', $contrato->id)
            ->whereIn('id', $titulosIds)
            ->whereIn('status', ['aberto', 'vencido', 'parcial'])
            ->orderBy('data_vencimento')
            ->get();

        if ($titulos->isEmpty()) {
            throw new InvalidArgumentException('Selecione ao menos um título em aberto para reparcelar.');
        }

        $hoje = now()->toDateString();
        $saldoBase = 0.0;
        $saldoComEncargos = 0.0;

        foreach ($titulos as $t) {
            $saldo = round((float) $t->valor - (float) $t->valor_recebido, 2);
            $saldoBase += $saldo;
            $saldoComEncargos += $t->valorAtualizadoParaData($hoje);
        }

        $totalNegociado = round($incluirEncargos ? $saldoComEncargos : $saldoBase, 2);
        if ($totalNegociado <= 0) {
            throw new InvalidArgumentException('O saldo total selecionado deve ser maior que zero.');
        }

        if ($valorEntrada < 0 || $valorEntrada > $totalNegociado) {
            throw new InvalidArgumentException('O valor da entrada não pode ser negativo nem maior que o total renegociado.');
        }

        $saldoAParcelar = round($totalNegociado - $valorEntrada, 2);
        if ($saldoAParcelar > 0 && $qtdParcelas < 1) {
            throw new InvalidArgumentException('Informe ao menos 1 parcela para o saldo restante.');
        }

        $projetoId = $contrato->unidade?->projeto_id;
        $planoContaId = $planoContaId ?: ($titulos->first()->plano_conta_id ?? null);

        return DB::transaction(function () use (
            $contrato, $titulos, $totalNegociado, $valorEntrada, $dataEntrada,
            $saldoAParcelar, $qtdParcelas, $taxaJurosMensal, $primeiroVencimento,
            $projetoId, $planoContaId
        ) {
            // 1. Cancela boletos ativos no Inter e marca titulos antigos como cancelados
            foreach ($titulos as $t) {
                if ($t->inter_codigo_solicitacao && ! in_array($t->inter_situacao, ['RECEBIDO', 'CANCELADO', 'EXPIRADO'], true)) {
                    try {
                        app(InterBoletoService::class)->cancelar($t, 'ACERTOS');
                    } catch (\Throwable $e) {
                        Log::warning("Reparcelamento CV #{$contrato->id}: falha ao cancelar boleto CR #{$t->id}: " . $e->getMessage());
                    }
                }
                $t->update([
                    'status' => 'cancelado',
                    'observacoes' => trim(($t->observacoes ? $t->observacoes . ' | ' : '') . 'Cancelado por reparcelamento em ' . now()->format('d/m/Y')),
                ]);
            }

            $gerados = 0;

            // 2. Gera entrada do acordo, se houver
            if ($valorEntrada > 0) {
                ContaReceber::create([
                    'descricao' => "Entrada Acordo - {$contrato->numero}",
                    'contrato_venda_id' => $contrato->id,
                    'cliente_id' => $contrato->cliente_id,
                    'projeto_id' => $projetoId,
                    'plano_conta_id' => $planoContaId,
                    'valor' => $valorEntrada,
                    'data_vencimento' => $dataEntrada ?: now()->toDateString(),
                    'status' => 'aberto',
                ]);
                $gerados++;
            }

            // 3. Gera novas parcelas
            $valorParcela = 0.0;
            if ($saldoAParcelar > 0 && $qtdParcelas > 0) {
                $valorParcela = $this->calcularPMT($saldoAParcelar, $taxaJurosMensal, $qtdParcelas);
                $dtBase = Carbon::parse($primeiroVencimento);

                for ($i = 1; $i <= $qtdParcelas; $i++) {
                    ContaReceber::create([
                        'descricao' => "Acordo {$i}/{$qtdParcelas} - {$contrato->numero}",
                        'contrato_venda_id' => $contrato->id,
                        'cliente_id' => $contrato->cliente_id,
                        'projeto_id' => $projetoId,
                        'plano_conta_id' => $planoContaId,
                        'valor' => $valorParcela,
                        'data_vencimento' => $dtBase->copy()->addMonthsNoOverflow($i - 1)->toDateString(),
                        'status' => 'aberto',
                    ]);
                    $gerados++;
                }
            }

            // 4. Registra historico nas observacoes do contrato
            $resumo = sprintf(
                '[%s] Reparcelamento: %d título(s) cancelado(s) | Total negociado: R$ %s | Entrada: R$ %s | %dx de R$ %s (juros %s%% a.m.)',
                now()->format('d/m/Y'),
                $titulos->count(),
                number_format($totalNegociado, 2, ',', '.'),
                number_format($valorEntrada, 2, ',', '.'),
                $saldoAParcelar > 0 ? $qtdParcelas : 0,
                number_format($valorParcela, 2, ',', '.'),
                number_format($taxaJurosMensal, 2, ',', '.')
            );

            $contrato->update([
                'observacoes' => trim(($contrato->observacoes ? $contrato->observacoes . "\n" : '') . $resumo),
            ]);

            return [
                'cancelados' => $titulos->count(),
                'gerados' => $gerados,
                'total_negociado' => $totalNegociado,
                'valor_parcela' => $valorParcela,
            ];
        });
    }

    /**
     * Executa o distrato guiado: cancela parcelas futuras/boletos, libera unidade e gera CP de restituicao se houver saldo a devolver.
     */
    public function distratar(
        ContratoVenda $contrato,
        float $valorRetencao,
        float $outrasDeducoes,
        int $parcelasRestituicao,
        string $primeiroVencimentoRestituicao,
        ?int $planoContaDespesaId = null,
        ?string $motivo = null
    ): array {
        if ($contrato->status !== 'ativo') {
            throw new InvalidArgumentException('Apenas contratos ativos podem ser distratados.');
        }

        $totalPago = round((float) ContaReceber::where('contrato_venda_id', $contrato->id)->sum('valor_recebido'), 2);
        $retencaoTotal = round(max(0, $valorRetencao) + max(0, $outrasDeducoes), 2);
        $valorRestituir = round(max(0, $totalPago - $retencaoTotal), 2);
        $projetoId = $contrato->unidade?->projeto_id;

        return DB::transaction(function () use (
            $contrato, $totalPago, $valorRetencao, $outrasDeducoes, $valorRestituir,
            $parcelasRestituicao, $primeiroVencimentoRestituicao, $planoContaDespesaId, $motivo, $projetoId
        ) {
            $cancelados = $contrato->cancelarTitulosAbertos();

            $resumo = sprintf(
                '[%s] DISTRATO: Pago pelo cliente: R$ %s | Retenção contratual: R$ %s | Outras deduções: R$ %s | Restituição líquida: R$ %s%s',
                now()->format('d/m/Y'),
                number_format($totalPago, 2, ',', '.'),
                number_format($valorRetencao, 2, ',', '.'),
                number_format($outrasDeducoes, 2, ',', '.'),
                number_format($valorRestituir, 2, ',', '.'),
                $motivo ? " | Motivo: {$motivo}" : ''
            );

            // Dispara booted()->updated do ContratoVenda (que muda unidade para 'disponivel')
            $contrato->update([
                'status' => 'distratado',
                'observacoes' => trim(($contrato->observacoes ? $contrato->observacoes . "\n" : '') . $resumo),
            ]);

            $qtdCp = 0;
            if ($valorRestituir > 0) {
                $n = max(1, $parcelasRestituicao);
                $valorParcela = round($valorRestituir / $n, 2);
                $dtBase = Carbon::parse($primeiroVencimentoRestituicao);
                $acumulado = 0.0;

                for ($i = 1; $i <= $n; $i++) {
                    $val = ($i === $n) ? round($valorRestituir - $acumulado, 2) : $valorParcela;
                    $acumulado = round($acumulado + $val, 2);

                    ContaPagar::create([
                        'descricao' => ($n > 1 ? "Restituição Distrato {$i}/{$n}" : 'Restituição Distrato') . " - {$contrato->numero}",
                        'contato_tipo' => 'cliente',
                        'contato_id' => $contrato->cliente_id,
                        'plano_conta_id' => $planoContaDespesaId,
                        'projeto_id' => $projetoId,
                        'valor' => $val,
                        'data_vencimento' => $dtBase->copy()->addMonthsNoOverflow($i - 1)->toDateString(),
                        'status' => 'aberto',
                        'observacoes' => $resumo,
                    ]);
                    $qtdCp++;
                }
            }

            return [
                'cancelados' => $cancelados,
                'total_pago' => $totalPago,
                'valor_restituir' => $valorRestituir,
                'cp_geradas' => $qtdCp,
            ];
        });
    }
}
