<?php

namespace App\Filament\Resources\LancamentoCompraItemResource\Pages;

use App\Filament\Resources\LancamentoCompraItemResource;
use App\Filament\Resources\LancamentoCompraResource;
use Asmit\ResizedColumn\HasResizableColumn;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListLancamentoCompraItens extends ListRecords
{
    use HasResizableColumn;

    protected static string $resource = LancamentoCompraItemResource::class;
    protected Width|string|null $maxContentWidth = 'full';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('novoLancamento')
                ->label('+ Novo Lançamento')
                ->icon('heroicon-o-plus')
                ->url(fn () => LancamentoCompraResource::getUrl('create')),
        ];
    }
}