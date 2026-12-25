<?php

namespace App\Filament\Resources\AssinafyEnvioResource\Pages;

use App\Filament\Resources\AssinafyEnvioResource;
use App\Models\AssinafyEnvio;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListAssinafyEnvios extends ListRecords
{
    protected static string $resource = AssinafyEnvioResource::class;

    protected Width|string|null $maxContentWidth = 'full';

    public function getTabs(): array
    {
        return [
            'aguardando_cliente' => Tab::make('Aguardando Cliente')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', ['enviado', 'visualizado', 'parcial']))
                ->badge(fn (): ?int => AssinafyEnvio::whereIn('status', ['enviado', 'visualizado', 'parcial'])->count() ?: null)
                ->badgeColor('warning'),

            'visualizou' => Tab::make('Visualizou s/ Assinar')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'visualizado'))
                ->badge(fn (): ?int => AssinafyEnvio::where('status', 'visualizado')->count() ?: null)
                ->badgeColor('info'),

            'pronto_importar' => Tab::make('Pronto p/ Importar')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'assinado')->whereNull('contrato_venda_id'))
                ->badge(fn (): ?int => AssinafyEnvio::where('status', 'assinado')->whereNull('contrato_venda_id')->count() ?: null)
                ->badgeColor('success'),

            'importados' => Tab::make('Importados')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('contrato_venda_id')),

            'todos' => Tab::make('Todos'),
        ];
    }
}