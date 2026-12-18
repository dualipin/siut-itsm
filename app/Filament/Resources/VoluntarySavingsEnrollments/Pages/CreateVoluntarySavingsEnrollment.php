<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Pages;

use App\Enums\BeneficiaryRelationship;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Services\VoluntarySavingsService;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVoluntarySavingsEnrollment extends CreateRecord
{
    protected static string $resource = VoluntarySavingsEnrollmentResource::class;

    protected static ?string $title = 'Inscripción a Caja de Ahorro Voluntario';

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();
        $cycle = VoluntarySavingsCycle::activeCycle();

        if (! $cycle) {
            Notification::make()
                ->title('Registro cerrado')
                ->body('No hay un ciclo anual abierto para ahorro voluntario.')
                ->danger()
                ->send();

            $this->halt();
        }

        $relationship = $data['beneficiary_relationship'] instanceof BeneficiaryRelationship
            ? $data['beneficiary_relationship']
            : BeneficiaryRelationship::from((string) $data['beneficiary_relationship']);

        try {
            return app(VoluntarySavingsService::class)->createEnrollment(
                $user,
                $cycle,
                (int) $data['biweekly_amount'],
                (string) $data['beneficiary_name'],
                $relationship,
            );
        } catch (DomainException $e) {
            Notification::make()
                ->title('No fue posible completar el registro')
                ->body($e->getMessage())
                ->danger()
                ->send();

            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return VoluntarySavingsEnrollmentResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
