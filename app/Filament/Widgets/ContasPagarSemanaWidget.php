<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ContaPagarResource;
use App\Models\ContaPagar;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\HtmlString;

class ContasPagarSemanaWidget extends BaseWidget
{
    protected static bool $isDiscovered = false;
    protected static ?string $heading = 'Contas a Pagar (7 dias)';
    protected static ?int $sort = 4;
    protected int|string|array $columnSpan = 1;

    public function table(Table $table): Table
    {
        $hoje = Carbon::today('America/Fortaleza');
        $limite = $hoje->copy()->addDays(7);

        return $table
            ->heading(new HtmlString('<span class="fav-h-ambar">Contas a Pagar (7 dias)</span>'))
            ->query(
                ContaPagar::query()
                    ->with(['projeto', 'contaBancaria'])
                    ->whereIn('status', ['aberto', 'vencido'])
                    ->whereDate('data_vencimento', '<=', $limite->toDateString())
                    ->orderBy('data_vencimento')
                    ->orderBy('id')
            )
            ->columns([
                TextColumn::make('descricao')
                    ->toggleable(false)
                    ->label('Despesa')
                    ->limit(24)
                    ->tooltip(fn (ContaPagar $r) => $r->descricao)
                    ->description(function (ContaPagar $r) use ($hoje): string {
                        $venc = $r->data_vencimento;
                        $tag = $venc ? $venc->format('d/m') : '—';
                        if ($venc && $venc->lt($hoje)) {
                            $dias = (int) $venc->diffInDays($hoje);
                            $tag .= " • D+{$dias}";
                        } elseif ($venc && $venc->isSameDay($hoje)) {
                            $tag .= ' • Hoje';
                        }
                        $extra = $r->contaBancaria?->nome ?: $r->projeto?->nome;

                        return $extra ? "{$tag} • {$extra}" : $tag;
                    }),
                TextColumn::make('valor')
                    ->toggleable(false)
                    ->label('Valor')
                    ->alignEnd()
                    ->weight('semibold')
                    ->formatStateUsing(fn ($state): string => '(R$ ' . number_format((float) $state, 2, ',', '.') . ')')
                    ->color(fn (ContaPagar $r): string => ($r->data_vencimento && $r->data_vencimento->lt($hoje)) ? 'danger' : 'warning'),
            ])
            ->headerActions([
                Action::make('abrir_contas_pagar')
                    ->label('Todas')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->size('xs')
                    ->url(fn () => ContaPagarResource::getUrl()),
            ])
            ->recordActions([
                Action::make('dar_baixa_rapida')
                    ->icon('heroicon-o-check-circle')
                    ->tooltip('Dar Baixa')
                    ->color('success')
                    ->iconButton()
                    ->modalHeading('Dar baixa em Conta a Pagar')
                    ->schema([
                        TextInput::make('valor_pago')
                            ->label('Valor Pago')
                            ->numeric()
                            ->prefix('R$')
                            ->step(0.01)
                            ->required(),
                        DatePicker::make('data_pagamento')
                            ->label('Data do Pagamento')
                            ->displayFormat('d/m/Y')
                            ->required(),
                        \Filament\Forms\Components\Select::make('conta_bancaria_id')
                            ->label('Conta Bancária')
                            ->options(fn () => \App\Models\ContaBancaria::where('ativo', true)->pluck('nome', 'id'))
                            ->searchable()
                            ->native(false)
                            ->required(),
                    ])
                    ->fillForm(fn (ContaPagar $record) => [
                        'valor_pago' => $record->valor,
                        'data_pagamento' => now('America/Fortaleza')->toDateString(),
                        'conta_bancaria_id' => $record->conta_bancaria_id,
                    ])
                    ->action(function (ContaPagar $record, array $data) {
                        try {
                            $record->darBaixa(
                                (float) $data['valor_pago'],
                                (string) $data['data_pagamento'],
                                (int) $data['conta_bancaria_id']
                            );
                            Notification::make()->title('Baixa realizada')->success()->send();
                        } catch (\Throwable $e) {
                            report($e);
                            Notification::make()->title('Falha ao dar baixa')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Nenhuma conta vencendo nos próximos 7 dias')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->paginated([10, 25])
            ->defaultPaginationPageOption(10);
    }
}
