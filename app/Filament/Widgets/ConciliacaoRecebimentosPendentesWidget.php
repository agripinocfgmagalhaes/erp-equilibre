<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LancamentoBancarioResource;
use App\Models\LancamentoBancario;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class ConciliacaoRecebimentosPendentesWidget extends BaseWidget
{
    protected static bool $isDiscovered = false;
    protected static ?string $heading = 'Conciliação Pendente';
    protected static ?int $sort = 4;
    protected int|string|array $columnSpan = 1;

    public function table(Table $table): Table
    {
        return $table
            ->heading(new \Illuminate\Support\HtmlString('<span class="fav-h-verde">Conciliação Pendente</span>'))
            ->query(
                LancamentoBancario::query()
                    ->with('contaBancaria')
                    ->where('origem', 'extrato_inter')
                    ->where('tipo', 'entrada')
                    ->where('conciliado', false)
                    ->orderByDesc('data')
                    ->orderByDesc('id')
            )
            ->columns([
                TextColumn::make('descricao')
                    ->toggleable(false)
                    ->label('Lançamento')
                    ->limit(24)
                    ->description(fn (LancamentoBancario $r) => trim(($r->data?->format('d/m/Y') ?? '') . ' • ' . ($r->contaBancaria?->nome ?? ''), ' •')),
                TextColumn::make('valor')
                    ->toggleable(false)
                    ->label('Valor')
                    ->formatStateUsing(fn ($state) => 'R$ ' . number_format((float) $state, 2, ',', '.'))
                    ->color('success'),
            ])
            ->headerActions([
                Action::make('abrir_conciliacao')
                    ->label('Todas')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->size('xs')
                    ->url(fn () => LancamentoBancarioResource::getUrl()),
            ])
            ->recordActions([
                Action::make('ir_conciliar')
                    ->icon('heroicon-o-link')
                    ->tooltip('Conciliar')
                    ->iconButton()
                    ->color('warning')
                    ->url(fn (LancamentoBancario $r) => LancamentoBancarioResource::getUrl('index', [
                        'tableSearch' => $r->descricao,
                    ])),
            ])
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10]);
    }
}
