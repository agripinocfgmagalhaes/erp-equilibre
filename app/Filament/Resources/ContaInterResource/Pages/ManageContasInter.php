<?php

namespace App\Filament\Resources\ContaInterResource\Pages;

use App\Filament\Resources\ContaInterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageContasInter extends ManageRecords
{
    protected static string $resource = ContaInterResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
