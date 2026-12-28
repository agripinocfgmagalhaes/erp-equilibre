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
                $stats = \Illuminate\Support\Facades\Cache::remember('conta_receber_stats_widget_v1', 60, function () {
            $hoje      = now()->toDateString();
            $seteDias  = now()->addDays(7)->toDateString();
            $inicioMes = now()->startOfMonth()->toDateString();
            $fimMes    = now()->endOfMonth()->toDateString();

            $cr = ContaReceber::query()->selectRaw("
                COALESCE(SUM(CASE WHEN status IN ('aberto','vencido','parcial') AND data_vencimento >= ? THEN (valor - valor_recebido) ELSE 0 END), 0) AS aberto,
                COALESCE(SUM(CASE WHEN status IN ('aberto','vencido','parcial') AND data_vencimento < ? THEN (valor - valor_recebido) ELSE 0 END), 0) AS vencido,
                SUM(CASE WHEN status IN ('aberto','vencido','parcial') AND data_vencimento < ? THEN 1 ELSE 0 END) AS qtd_vencido,
                COALESCE(SUM(CASE WHEN status IN ('recebido','parcial') AND data_recebimento BETWEEN ? AND ? THEN valor_recebido ELSE 0 END), 0) AS recebido_mes,
                COALESCE(SUM(CASE WHEN status IN ('aberto','vencido','parcial') AND data_vencimento BETWEEN ? AND ? THEN (valor - valor_recebido) ELSE 0 END), 0) AS vencendo_7dias,
                COALESCE(SUM(juros_multa), 0) AS juros_recebidos_total,
                COALESCE(SUM(CASE WHEN data_recebimento BETWEEN ? AND ? THEN juros_multa ELSE 0 END), 0) AS juros_recebidos_mes,
                COALESCE(AVG(CASE WHEN status IN ('aberto','vencido','parcial') AND data_vencimento < ? THEN DATEDIFF(?, data_vencimento) END), 0) AS prazo_medio_vencido,
                COALESCE(AVG(CASE WHEN status IN ('recebido','parcial') AND data_recebimento IS NOT NULL AND data_recebimento > data_vencimento THEN DATEDIFF(data_recebimento, data_vencimento) END), 0) AS prazo_medio_atraso_pago
            ", [$hoje, $hoje, $hoje, $inicioMes, $fimMes, $hoje, $seteDias, $inicioMes, $fimMes, $hoje, $hoje])->first();

            $cp = ContaPagar::query()->selectRaw("
                COALESCE(SUM(juros_multa), 0) AS juros_pagos_total,
                COALESCE(AVG(CASE WHEN status = 'pago' AND data_pagamento IS NOT NULL AND data_pagamento > data_vencimento THEN DATEDIFF(data_pagamento, data_vencimento) END), 0) AS prazo_medio_cp_atraso
            ")->first();

            return compact('cr', 'cp');
        });

        $cr = $stats['cr'];
        $cp = $stats['cp'];

        $aberto               = (float) ($cr->aberto ?? 0);
        $vencido              = (float) ($cr->vencido ?? 0);
        $qtdVencido           = (int) ($cr->qtd_vencido ?? 0);
        $totalCarteira        = $aberto + $vencido;
        $recebidoMes          = (float) ($cr->recebido_mes ?? 0);
        $vencendo7dias        = (float) ($cr->vencendo_7dias ?? 0);
        $inadimplencia        = $totalCarteira > 0 ? ($vencido / $totalCarteira) * 100 : 0;
        $jurosRecebidosTotal  = (float) ($cr->juros_recebidos_total ?? 0);
        $jurosRecebidosMes    = (float) ($cr->juros_recebidos_mes ?? 0);
        $jurosPagosTotal      = (float) ($cp->juros_pagos_total ?? 0);
        $prazoMedioVencido    = (float) ($cr->prazo_medio_vencido ?? 0);
        $prazoMedioAtrasoPago = (float) ($cr->prazo_medio_atraso_pago ?? 0);
        $prazoMedioCpAtraso   = (float) ($cp->prazo_medio_cp_atraso ?? 0);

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
