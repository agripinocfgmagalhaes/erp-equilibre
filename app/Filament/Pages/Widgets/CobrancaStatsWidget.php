<?php

namespace App\Filament\Pages\Widgets;

use App\Models\ContaReceber;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class CobrancaStatsWidget extends BaseWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected $listeners = [
        'cobranca-atualizada' => '$refresh',
    ];

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $hoje = Carbon::today('America/Fortaleza');
        $hojeStr = $hoje->toDateString();

        $contas = ContaReceber::query()
            ->whereIn('status', ['aberto', 'vencido', 'parcial'])
            ->whereNotNull('cliente_id')
            ->whereDate('data_vencimento', '<', $hojeStr)
            ->get(['id', 'cliente_id', 'valor', 'valor_recebido', 'data_vencimento']);

        $cobrancaOriginal = 0.0;
        $cobrancaAtualizado = 0.0;
        $cobrancaClientes = 0;
        $cobrancaParcelas = 0;

        $d3d29Valor = 0.0;
        $d30Valor = 0.0;
        $d30Atualizado = 0.0;
        $compValor = 0.0;

        $d3d29Clientes = [];
        $d30Clientes = [];
        $compClientes = [];

        foreach ($contas->groupBy('cliente_id') as $clienteId => $parcelas) {
            $maxDias = 0;
            $cliOrig = 0.0;
            $cliAtual = 0.0;

            foreach ($parcelas as $c) {
                $venc = $c->data_vencimento ? $c->data_vencimento->copy()->startOfDay() : $hoje;
                $dias = (int) $venc->diffInDays($hoje);
                if ($dias > $maxDias) {
                    $maxDias = $dias;
                }
                $saldo = round(max(0.0, (float) $c->valor - (float) $c->valor_recebido), 2);
                $atual = $c->valorAtualizadoParaData($hojeStr, 2.0, 1.0);
                $cliOrig += $saldo;
                $cliAtual += $atual;
            }

            if ($maxDias >= 30) {
                $d30Clientes[$clienteId] = true;
                $d30Valor += $cliOrig;
                $d30Atualizado += $cliAtual;
                $cobrancaClientes++;
                $cobrancaParcelas += $parcelas->count();
                $cobrancaOriginal += $cliOrig;
                $cobrancaAtualizado += $cliAtual;
            } elseif ($maxDias >= 3) {
                $d3d29Clientes[$clienteId] = true;
                $d3d29Valor += $cliOrig;
                $cobrancaClientes++;
                $cobrancaParcelas += $parcelas->count();
                $cobrancaOriginal += $cliOrig;
                $cobrancaAtualizado += $cliAtual;
            } else {
                $compClientes[$clienteId] = true;
                $compValor += $cliOrig;
            }
        }

        $clienteIds = $contas->pluck('cliente_id')->unique()->values();
        $promessasTotal = 0;
        $promessasAlerta = 0;

        if ($clienteIds->isNotEmpty()) {
            $ultimasPromessas = DB::table('cobranca_interacoes as ci')
                ->selectRaw('ci.cliente_id, (SELECT ci2.data_promessa FROM cobranca_interacoes ci2 WHERE ci2.cliente_id = ci.cliente_id AND ci2.data_promessa IS NOT NULL ORDER BY ci2.id DESC LIMIT 1) as promessa')
                ->whereIn('ci.cliente_id', $clienteIds)
                ->groupBy('ci.cliente_id')
                ->get();

            foreach ($ultimasPromessas as $p) {
                if (! $p->promessa) {
                    continue;
                }
                $promessasTotal++;
                if ($p->promessa <= $hojeStr) {
                    $promessasAlerta++;
                }
            }
        }

        $fmt = fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');

        return [
            Stat::make('Total em Cobrança (D+3+)', $fmt($cobrancaOriginal))
                ->description($cobrancaClientes . ' clientes • ' . $cobrancaParcelas . ' parcelas | Atualiz.: ' . $fmt($cobrancaAtualizado))
                ->color($cobrancaOriginal > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-exclamation-triangle'),

            Stat::make('Fila Ativa (D+3 a D+29)', $fmt($d3d29Valor))
                ->description(count($d3d29Clientes) . ' cliente(s) • boleto Inter ainda pagável')
                ->color(count($d3d29Clientes) > 0 ? 'warning' : 'success')
                ->icon('heroicon-o-clock'),

            Stat::make('Sujeito a Protesto (D+30+)', $fmt($d30Valor))
                ->description(count($d30Clientes) . ' cliente(s) • atualiz.: ' . $fmt($d30Atualizado))
                ->color(count($d30Clientes) > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-shield-exclamation'),

            Stat::make('Promessas Pendentes', (string) $promessasTotal)
                ->description($promessasAlerta . ' p/ hoje ou vencida(s) • D+1–2: ' . count($compClientes) . ' (' . $fmt($compValor) . ')')
                ->color($promessasAlerta > 0 ? 'warning' : 'info')
                ->icon('heroicon-o-calendar-days'),
        ];
    }
}