<?php

namespace App\Filament\Resources\VoluntarySavingsCycles\Pages;

use App\Filament\Resources\VoluntarySavingsCycles\VoluntarySavingsCycleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditVoluntarySavingsCycle extends EditRecord
{
    protected static string $resource = VoluntarySavingsCycleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['updated_by'] = auth()->id();

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
