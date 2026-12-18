<?php

namespace App\Filament\Resources\VoluntarySavingsCycles\Pages;

use App\Filament\Resources\VoluntarySavingsCycles\VoluntarySavingsCycleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVoluntarySavingsCycle extends CreateRecord
{
    protected static string $resource = VoluntarySavingsCycleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        $data['updated_by'] = auth()->id();

        return $data;
    }
}
