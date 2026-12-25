<?php

namespace App\Filament\Resources\AssinafyEnvioResource\Pages;

use App\Filament\Resources\AssinafyEnvioResource;
use App\Models\AssinafyEnvio;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAssinafyEnvios extends ListRecords
{
    protected static string $resource = AssinafyEnvioResource::class;

    public function getTabs(): array
    {
        return [
            'aguardando_cliente' => Tab::make('Aguardando Cliente')
                ->modifyQueryUsing(fn (Builder $q) => $q->whereIn('status', ['enviado', 'visualizado', 'parcial']))
                ->badge(AssinafyEnvio::whereIn('status', ['enviado', 'visualizado', 'parcial'])->count() ?: null)
                ->badgeColor('warning'),

            'visualizou' => Tab::make('Visualizou s/ Assinar')
                ->modifyQueryUsing(fn (Builder $q) => $q->where('status', 'visualizado'))
                ->badge(AssinafyEnvio::where('status', 'visualizado')->count() ?: null)
                ->badgeColor('info'),

            'pronto_importar' => Tab::make('Pronto p/ Importar')
                ->modifyQueryUsing(fn (Builder $q) => $q->where('status', 'assinado')->whereNull('contrato_venda_id'))
                ->badge(AssinafyEnvio::where('status', 'assinado')->whereNull('contrato_venda_id')->count() ?: null)
                ->badgeColor('success'),

            'importados' => Tab::make('Importados')
                ->modifyQueryUsing(fn (Builder $q) => $q->whereNotNull('contrato_venda_id')),

            'todos' => Tab::make('Todos'),
        ];
    }
}