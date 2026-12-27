<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LancamentoCompraItemResource\Pages\ListLancamentoCompraItens;
use App\Models\FasePadrao;
use App\Models\Fornecedor;
use App\Models\LancamentoCompraItem;
use App\Models\Projeto;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LancamentoCompraItemResource extends Resource
{
    protected static ?string $model = LancamentoCompraItem::class;
    protected static ?string $modelLabel = 'Item Comprado';
    protected static ?string $pluralModelLabel = 'Itens Comprados';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-list-bullet';
    protected static ?string $navigationLabel = 'Itens Comprados';
    protected static string | \UnitEnum | null $navigationGroup = 'Compras';
    protected static ?int $navigationSort = 6;
    protected static ?string $slug = 'itens-comprados';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['lancamentoCompra.projeto', 'lancamentoCompra.fornecedor', 'fasePadrao'])
                ->join('lancamentos_compra', 'lancamentos_compra.id', '=', 'lancamento_compra_itens.lancamento_compra_id')
                ->select('lancamento_compra_itens.*')
                ->orderByDesc('lancamentos_compra.data_emissao')
                ->orderByDesc('lancamento_compra_itens.id')
            )
            ->columns([
                TextColumn::make('lancamentoCompra.data_emissao')
                    ->label('Data')
                    ->date('d/m/Y')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('lancamentos_compra.data_emissao', $direction)),
                TextColumn::make('lancamentoCompra.numero_documento')
                    ->label('Nota')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('lancamentoCompra.projeto.nome')
                    ->label('Projeto')
                    ->badge()
                    ->color(fn ($record) => $record->lancamentoCompra?->projeto?->cor ?? 'gray')
                    ->placeholder('—'),
                TextColumn::make('lancamentoCompra.fornecedor.nome')
                    ->label('Fornecedor')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('descricao')
                    ->label('Produto')
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('fasePadrao.nome')
                    ->label('Tipo')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('quantidade')
                    ->label('Qde')
                    ->numeric(decimalPlaces: 2, decimalSeparator: ',', thousandsSeparator: '.')
                    ->alignEnd(),
                TextColumn::make('unidade')
                    ->label('Unid')
                    ->alignCenter(),
                TextColumn::make('valor_unitario')
                    ->label('Valor Unitário')
                    ->money('BRL')
                    ->alignEnd(),
                TextColumn::make('valor_total')
                    ->label('Valor Total')
                    ->money('BRL')
                    ->alignEnd()
                    ->sortable()
                    ->summarize(Sum::make()->money('BRL')->label('Total')),
                TextColumn::make('obs_exibicao')
                    ->label('Obs.')
                    ->state(fn (LancamentoCompraItem $record) => $record->observacoes ?: $record->lancamentoCompra?->observacoes)
                    ->limit(40)
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('projeto_id')
                    ->label('Projeto')
                    ->options(fn () => Projeto::pluck('nome', 'id'))
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $val) => $q->where('lancamentos_compra.projeto_id', $val)
                    )),
                SelectFilter::make('fornecedor_id')
                    ->label('Fornecedor')
                    ->options(fn () => Fornecedor::pluck('nome', 'id'))
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $val) => $q->where('lancamentos_compra.fornecedor_id', $val)
                    )),
                SelectFilter::make('fase_padrao_id')
                    ->label('Tipo')
                    ->options(fn () => FasePadrao::orderBy('ordem')->pluck('nome', 'id'))
                    ->searchable(),
                Filter::make('data_emissao')
                    ->form([
                        DatePicker::make('de')->label('Data de'),
                        DatePicker::make('ate')->label('Data até'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['de'] ?? null, fn (Builder $q, $d) => $q->whereDate('lancamentos_compra.data_emissao', '>=', $d))
                        ->when($data['ate'] ?? null, fn (Builder $q, $d) => $q->whereDate('lancamentos_compra.data_emissao', '<=', $d))
                    ),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                Action::make('abrirLancamento')
                    ->label('Abrir Nota')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (LancamentoCompraItem $record) => LancamentoCompraResource::getUrl('edit', ['record' => $record->lancamento_compra_id])),
            ])
            ->dragReorderableColumns()
            ->stickableColumns();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLancamentoCompraItens::route('/'),
        ];
    }
}