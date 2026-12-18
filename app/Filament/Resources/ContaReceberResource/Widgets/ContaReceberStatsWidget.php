<?php
namespace App\Filament\Resources\ContaReceberResource\Widgets;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class ContaReceberStatsWidget extends BaseWidget
{
    protected static ?int $sort = 1;
    protected ?string $pollingInterval = null;

    protected function getColumns(): int { return 4; }

    protected function getStats(): array
    {
        $saldoExpr = 'valor - valor_recebido';
        $hoje = now()->toDateString();
        $baseAberta = ContaReceber::whereIn('status', ['aberto', 'vencido', 'parcial']);

        $aberto = (clone $baseAberta)->where('data_vencimento', '>=', $hoje)->sum(DB::raw($saldoExpr));
        $vencido = (clone $baseAberta)->where('data_vencimento', '<', $hoje)->sum(DB::raw($saldoExpr));
        $qtdVencido = (clone $baseAberta)->where('data_vencimento', '<', $hoje)->count();
        $totalCarteira = $aberto + $vencido;

        $recebidoMes = ContaReceber::whereIn('status', ['recebido', 'parcial'])
            ->whereMonth('data_recebimento', now()->month)
            ->whereYear('data_recebimento', now()->year)
            ->sum('valor_recebido');

        $vencendo7dias = (clone $baseAberta)
            ->whereBetween('data_vencimento', [now(), now()->addDays(7)])
            ->sum(DB::raw($saldoExpr));

        $inadimplencia = $totalCarteira > 0 ? ($vencido / $totalCarteira) * 100 : 0;

        // Encargos recebidos e pagos por atraso
        $jurosRecebidosTotal = (float) ContaReceber::sum('juros_multa');
        $jurosRecebidosMes = (float) ContaReceber::whereMonth('data_recebimento', now()->month)
            ->whereYear('data_recebimento', now()->year)
            ->sum('juros_multa');
        $jurosPagosTotal = (float) ContaPagar::sum('juros_multa');

        // Prazo medio de inadimplencia (titulos vencidos em aberto hoje)
        $prazoMedioVencido = (float) ((clone $baseAberta)
            ->where('data_vencimento', '<', $hoje)
            ->selectRaw('AVG(DATEDIFF(?, data_vencimento)) as media', [$hoje])
            ->value('media') ?? 0);

        // Prazo medio de atraso entre titulos ja recebidos apos o vencimento
        $prazoMedioAtrasoPago = (float) (ContaReceber::whereIn('status', ['recebido', 'parcial'])
            ->whereNotNull('data_recebimento')
            ->whereColumn('data_recebimento', '>', 'data_vencimento')
            ->selectRaw('AVG(DATEDIFF(data_recebimento, data_vencimento)) as media')
            ->value('media') ?? 0);

        // Prazo medio de atraso nos pagamentos a fornecedores (CP)
        $prazoMedioCpAtraso = (float) (ContaPagar::where('status', 'pago')
            ->whereNotNull('data_pagamento')
            ->whereColumn('data_pagamento', '>', 'data_vencimento')
            ->selectRaw('AVG(DATEDIFF(data_pagamento, data_vencimento)) as media')
            ->value('media') ?? 0);

        return [
            Stat::make('Em Aberto', 'R$ '.number_format($aberto, 2, ',', '.'))
                ->description('Carteira total: R$ '.number_format($totalCarteira, 2, ',', '.'))
                ->color('info')->icon('heroicon-o-clock'),

            Stat::make('Vencido', 'R$ '.number_format($vencido, 2, ',', '.'))
                ->description($qtdVencido.' título(s) | Atraso médio: '.number_format($prazoMedioVencido, 0, ',', '.').' dias')
                ->color($vencido > 0 ? 'danger' : 'success')->icon('heroicon-o-exclamation-triangle'),

            Stat::make('Inadimplência', number_format($inadimplencia, 1, ',', '.').'%')
                ->description('Atraso médio quitados: '.number_format($prazoMedioAtrasoPago, 0, ',', '.').' dias')
                ->color($inadimplencia > 10 ? 'danger' : ($inadimplencia > 5 ? 'warning' : 'success'))
                ->icon('heroicon-o-chart-pie'),

            Stat::make('Recebido no Mês', 'R$ '.number_format($recebidoMes, 2, ',', '.'))
                ->description('Vence em 7 dias: R$ '.number_format($vencendo7dias, 2, ',', '.'))
                ->color('success')->icon('heroicon-o-banknotes'),

            Stat::make('Juros/Multa Recebidos', 'R$ '.number_format($jurosRecebidosTotal, 2, ',', '.'))
                ->description('No mês: R$ '.number_format($jurosRecebidosMes, 2, ',', '.'))
                ->color('success')->icon('heroicon-o-plus-circle'),

            Stat::make('Juros/Multa Pagos (CP)', 'R$ '.number_format($jurosPagosTotal, 2, ',', '.'))
                ->description('Atraso médio CP pagos: '.number_format($prazoMedioCpAtraso, 0, ',', '.').' dias')
                ->color($jurosPagosTotal > 0 ? 'danger' : 'gray')->icon('heroicon-o-minus-circle'),
        ];
    }
}
