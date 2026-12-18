<?php

namespace App\Filament\Resources\VoluntarySavingsCycles\Pages;

use App\Filament\Resources\VoluntarySavingsCycles\VoluntarySavingsCycleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVoluntarySavingsCycles extends ListRecords
{
    protected static string $resource = VoluntarySavingsCycleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nuevo Ciclo Anual'),
        ];
    }
}
