<?php

namespace App\Filament\Resources\LancamentoCompraResource\Pages;

use App\Filament\Resources\LancamentoCompraResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditLancamentoCompra extends EditRecord
{
    protected static string $resource = LancamentoCompraResource::class;
    protected Width|string|null $maxContentWidth = 'full';

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn () => ! $this->record->contasPagar()->exists()),
        ];
    }

    protected function afterSave(): void
    {
        $this->record->recalcularTotal();
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
