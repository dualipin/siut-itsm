<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Pages;

use App\Enums\BeneficiaryRelationship;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsService;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditVoluntarySavingsEnrollment extends EditRecord
{
    protected static string $resource = VoluntarySavingsEnrollmentResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var VoluntarySavingsEnrollment $enrollment */
        $enrollment = $record;
        /** @var User $actor */
        $actor = auth()->user();

        $relationship = $data['beneficiary_relationship'] instanceof BeneficiaryRelationship
            ? $data['beneficiary_relationship']
            : BeneficiaryRelationship::from((string) $data['beneficiary_relationship']);

        try {
            return app(VoluntarySavingsService::class)->updateEnrollmentData(
                $enrollment,
                $actor,
                (int) $data['biweekly_amount'],
                (string) $data['beneficiary_name'],
                $relationship,
            );
        } catch (DomainException $e) {
            Notification::make()
                ->title('No fue posible actualizar el registro')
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
