<?php

namespace App\Filament\Resources\InterContas\Pages;

use App\Filament\Resources\InterContas\InterContaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInterContas extends ManageRecords
{
    protected static string $resource = InterContaResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
