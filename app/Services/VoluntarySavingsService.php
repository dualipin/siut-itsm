<?php

namespace App\Services;

use App\Enums\BeneficiaryRelationship;
use App\Enums\DocumentStatus;
use App\Enums\UserRole;
use App\Enums\VoluntarySavingsDocumentSlot;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Mail\VoluntarySavingsStatusMail;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class VoluntarySavingsService
{
    public function createEnrollment(
        User $user,
        VoluntarySavingsCycle $cycle,
        int $biweeklyAmount,
        string $beneficiaryName,
        BeneficiaryRelationship $relationship,
    ): VoluntarySavingsEnrollment {
        $normalizedBeneficiary = trim($beneficiaryName);

        if ($normalizedBeneficiary === '') {
            throw new DomainException('Debes indicar el nombre completo del beneficiario.');
        }

        if ($biweeklyAmount < $cycle->min_biweekly_amount || $biweeklyAmount > $cycle->max_biweekly_amount) {
            throw new DomainException(
                "El monto quincenal debe estar entre \${$cycle->min_biweekly_amount} y \${$cycle->max_biweekly_amount}."
            );
        }

        return DB::transaction(function () use ($user, $cycle, $biweeklyAmount, $normalizedBeneficiary, $relationship): VoluntarySavingsEnrollment {
            /** @var VoluntarySavingsCycle $lockedCycle */
            $lockedCycle = VoluntarySavingsCycle::query()
                ->whereKey($cycle->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedCycle->is_open) {
                throw new DomainException('El periodo de registro para este ciclo de ahorro voluntario se encuentra cerrado.');
            }

            $alreadyEnrolled = VoluntarySavingsEnrollment::query()
                ->where('voluntary_savings_cycle_id', $lockedCycle->id)
                ->where('user_id', $user->id)
                ->exists();

            if ($alreadyEnrolled) {
                throw new DomainException('Ya cuentas con un registro de ahorro voluntario para este ciclo anual.');
            }

            $enrollment = VoluntarySavingsEnrollment::create([
                'voluntary_savings_cycle_id' => $lockedCycle->id,
                'user_id' => $user->id,
                'biweekly_amount' => $biweeklyAmount,
                'beneficiary_name' => $normalizedBeneficiary,
                'beneficiary_relationship' => $relationship,
                'status' => VoluntarySavingsStatus::PendingDocuments,
            ]);

            AuditService::log('voluntary_savings_created', $user->id, $enrollment->id, [
                'cycle_id' => $lockedCycle->id,
                'fiscal_year' => $lockedCycle->fiscal_year,
                'biweekly_amount' => $biweeklyAmount,
            ]);

            return $enrollment;
        });
    }

    public function updateEnrollmentData(
        VoluntarySavingsEnrollment $enrollment,
        User $actor,
        int $biweeklyAmount,
        string $beneficiaryName,
        BeneficiaryRelationship $relationship,
    ): VoluntarySavingsEnrollment {
        $isAdmin = $actor->isLeaderOrAdmin();

        if (! $isAdmin && ($actor->id !== $enrollment->user_id || ! $enrollment->canUserEditEnrollmentData())) {
            throw new DomainException('Ya no es posible editar los datos de este registro porque los documentos fueron cargados o validados.');
        }

        $cycle = $enrollment->cycle;

        if ($biweeklyAmount < $cycle->min_biweekly_amount || $biweeklyAmount > $cycle->max_biweekly_amount) {
            throw new DomainException(
                "El monto quincenal debe estar entre \${$cycle->min_biweekly_amount} y \${$cycle->max_biweekly_amount}."
            );
        }

        $normalizedBeneficiary = trim($beneficiaryName);

        if ($normalizedBeneficiary === '') {
            throw new DomainException('Debes indicar el nombre completo del beneficiario.');
        }

        return DB::transaction(function () use ($enrollment, $actor, $biweeklyAmount, $normalizedBeneficiary, $relationship): VoluntarySavingsEnrollment {
            $enrollment->update([
                'biweekly_amount' => $biweeklyAmount,
                'beneficiary_name' => $normalizedBeneficiary,
                'beneficiary_relationship' => $relationship,
            ]);

            AuditService::log('voluntary_savings_updated', $actor->id, $enrollment->id, [
                'biweekly_amount' => $biweeklyAmount,
            ]);

            return $enrollment->refresh();
        });
    }

    public function syncUploadedDocuments(
        VoluntarySavingsEnrollment $enrollment,
        User $actor,
    ): VoluntarySavingsEnrollment {
        return DB::transaction(function () use ($enrollment, $actor): VoluntarySavingsEnrollment {
            /** @var VoluntarySavingsEnrollment $locked */
            $locked = VoluntarySavingsEnrollment::query()
                ->whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->load('media', 'user', 'cycle');

            $updates = [];

            foreach (VoluntarySavingsDocumentSlot::cases() as $slot) {
                $media = $locked->getCopyMedia($slot);
                $currentStatus = $locked->getCopyStatus($slot);

                if ($media === null) {
                    $updates[$slot->getStatusColumn()] = null;
                    $updates[$slot->getRejectionReasonColumn()] = null;

                    continue;
                }

                $uploadedAfterReview = $slot === VoluntarySavingsDocumentSlot::Copy1
                    ? ($locked->copy_1_reviewed_at === null || $media->created_at?->greaterThan($locked->copy_1_reviewed_at))
                    : ($locked->copy_2_reviewed_at === null || $media->created_at?->greaterThan($locked->copy_2_reviewed_at));

                if ($currentStatus === null || ($currentStatus === DocumentStatus::Invalid && $uploadedAfterReview)) {
                    $updates[$slot->getStatusColumn()] = DocumentStatus::Pending;
                    $updates[$slot->getRejectionReasonColumn()] = null;
                    $updates[$slot->getReviewedByColumn()] = null;
                    $updates[$slot->getReviewedAtColumn()] = null;
                }
            }

            if ($updates !== []) {
                $locked->fill($updates);
            }

            $bothPresent = $locked->hasBothCopiesUploaded();
            $anyInvalid = $locked->copy_1_status === DocumentStatus::Invalid
                || $locked->copy_2_status === DocumentStatus::Invalid;
            $bothValid = $locked->copy_1_status === DocumentStatus::Valid
                && $locked->copy_2_status === DocumentStatus::Valid;

            $movedToReview = false;

            if ($bothPresent && ! $anyInvalid && ! $bothValid) {
                if ($locked->status !== VoluntarySavingsStatus::UnderReview) {
                    $movedToReview = true;
                }
                $locked->status = VoluntarySavingsStatus::UnderReview;
                $locked->documents_submitted_at = now();
            } elseif (! $bothPresent && $locked->status !== VoluntarySavingsStatus::Rejected) {
                $locked->status = VoluntarySavingsStatus::PendingDocuments;
            }

            $locked->save();

            AuditService::log('voluntary_savings_documents_synced', $actor->id, $locked->id, [
                'status' => $locked->status->value,
                'copies_count' => $locked->uploadedCopiesCount(),
            ]);

            if ($movedToReview) {
                DB::afterCommit(function () use ($locked): void {
                    $admins = User::query()
                        ->whereIn('role', [UserRole::Admin, UserRole::Lider])
                        ->where('is_active', true)
                        ->get();

                    $reviewUrl = VoluntarySavingsEnrollmentResource::getUrl('review-documents', ['record' => $locked]);

                    foreach ($admins as $admin) {
                        Notification::make()
                            ->title('Ahorro Voluntario pendiente de revisión')
                            ->body("{$locked->user?->full_name} subió sus dos ejemplares firmados ({$locked->cycle?->fiscal_year}).")
                            ->info()
                            ->actions([
                                Action::make('review')
                                    ->label('Revisar')
                                    ->url($reviewUrl),
                            ])
                            ->sendToDatabase($admin);
                    }
                });
            }

            return $locked->refresh();
        });
    }

    public function approveCopy(
        VoluntarySavingsEnrollment $enrollment,
        VoluntarySavingsDocumentSlot $slot,
        User $reviewer,
    ): VoluntarySavingsEnrollment {
        return DB::transaction(function () use ($enrollment, $slot, $reviewer): VoluntarySavingsEnrollment {
            /** @var VoluntarySavingsEnrollment $locked */
            $locked = VoluntarySavingsEnrollment::query()
                ->with(['user', 'cycle', 'media'])
                ->whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->getCopyMedia($slot) === null) {
                throw new DomainException("El {$slot->getShortLabel()} aún no ha sido cargado.");
            }

            $locked->update([
                $slot->getStatusColumn() => DocumentStatus::Valid,
                $slot->getRejectionReasonColumn() => null,
                $slot->getReviewedByColumn() => $reviewer->id,
                $slot->getReviewedAtColumn() => now(),
            ]);

            $locked->refresh();

            $bothValid = $locked->copy_1_status === DocumentStatus::Valid
                && $locked->copy_2_status === DocumentStatus::Valid;

            if ($bothValid) {
                $locked->update([
                    'status' => VoluntarySavingsStatus::Approved,
                    'approved_by' => $reviewer->id,
                    'approved_at' => now(),
                ]);

                $this->dispatchStatusNotifications($locked);
            }

            AuditService::log('voluntary_savings_copy_approved', $reviewer->id, $locked->id, [
                'slot' => $slot->value,
                'status' => $locked->status->value,
            ]);

            return $locked->refresh();
        });
    }

    public function approveAllCopies(
        VoluntarySavingsEnrollment $enrollment,
        User $reviewer,
    ): VoluntarySavingsEnrollment {
        return DB::transaction(function () use ($enrollment, $reviewer): VoluntarySavingsEnrollment {
            /** @var VoluntarySavingsEnrollment $locked */
            $locked = VoluntarySavingsEnrollment::query()
                ->with(['user', 'cycle', 'media'])
                ->whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->hasBothCopiesUploaded()) {
                throw new DomainException('Deben estar cargados ambos ejemplares antes de aprobar la totalidad del trámite.');
            }

            $now = now();

            $locked->update([
                'copy_1_status' => DocumentStatus::Valid,
                'copy_1_rejection_reason' => null,
                'copy_1_reviewed_by' => $reviewer->id,
                'copy_1_reviewed_at' => $now,
                'copy_2_status' => DocumentStatus::Valid,
                'copy_2_rejection_reason' => null,
                'copy_2_reviewed_by' => $reviewer->id,
                'copy_2_reviewed_at' => $now,
                'status' => VoluntarySavingsStatus::Approved,
                'approved_by' => $reviewer->id,
                'approved_at' => $now,
            ]);

            $locked->refresh();

            $this->dispatchStatusNotifications($locked);

            AuditService::log('voluntary_savings_approved_all', $reviewer->id, $locked->id, [
                'fiscal_year' => $locked->cycle?->fiscal_year,
            ]);

            return $locked;
        });
    }

    public function rejectCopy(
        VoluntarySavingsEnrollment $enrollment,
        VoluntarySavingsDocumentSlot $slot,
        User $reviewer,
        string $reason,
    ): VoluntarySavingsEnrollment {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new DomainException('Debes especificar el motivo del rechazo.');
        }

        return DB::transaction(function () use ($enrollment, $slot, $reviewer, $trimmedReason): VoluntarySavingsEnrollment {
            /** @var VoluntarySavingsEnrollment $locked */
            $locked = VoluntarySavingsEnrollment::query()
                ->with(['user', 'cycle', 'media'])
                ->whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->getCopyMedia($slot) === null) {
                throw new DomainException("No existe un archivo cargado para el {$slot->getShortLabel()}.");
            }

            $locked->update([
                $slot->getStatusColumn() => DocumentStatus::Invalid,
                $slot->getRejectionReasonColumn() => $trimmedReason,
                $slot->getReviewedByColumn() => $reviewer->id,
                $slot->getReviewedAtColumn() => now(),
                'status' => VoluntarySavingsStatus::Rejected,
                'approved_by' => null,
                'approved_at' => null,
            ]);

            $locked->refresh();

            $this->dispatchStatusNotifications($locked, $slot, $trimmedReason);

            AuditService::log('voluntary_savings_copy_rejected', $reviewer->id, $locked->id, [
                'slot' => $slot->value,
            ]);

            return $locked;
        });
    }

    public function setOriginalsReceived(
        VoluntarySavingsEnrollment $enrollment,
        User $actor,
        bool $received,
    ): VoluntarySavingsEnrollment {
        return DB::transaction(function () use ($enrollment, $actor, $received): VoluntarySavingsEnrollment {
            $enrollment->update([
                'originals_received_at' => $received ? now() : null,
                'originals_received_by' => $received ? $actor->id : null,
            ]);

            AuditService::log('voluntary_savings_originals_updated', $actor->id, $enrollment->id, [
                'received' => $received,
            ]);

            return $enrollment->refresh();
        });
    }

    public function createManualEnrollment(
        User $actor,
        User $targetUser,
        VoluntarySavingsCycle $cycle,
        int $biweeklyAmount,
        string $beneficiaryName,
        BeneficiaryRelationship $relationship,
        VoluntarySavingsStatus $initialStatus = VoluntarySavingsStatus::PendingDocuments,
        bool $originalsReceived = false,
        ?string $copy1AbsolutePath = null,
        ?string $copy2AbsolutePath = null,
        bool $notifyUser = false,
    ): VoluntarySavingsEnrollment {
        if (! $actor->isLeaderOrAdmin()) {
            throw new DomainException('No tienes autorización para registrar inscripciones manualmente.');
        }

        if (! in_array($initialStatus, [VoluntarySavingsStatus::PendingDocuments, VoluntarySavingsStatus::Approved], true)) {
            throw new DomainException('El estado inicial solo puede ser Pendiente de documentos o Aprobado.');
        }

        $normalizedBeneficiary = trim($beneficiaryName);

        if ($normalizedBeneficiary === '') {
            throw new DomainException('Debes indicar el nombre completo del beneficiario.');
        }

        if ($biweeklyAmount < $cycle->min_biweekly_amount || $biweeklyAmount > $cycle->max_biweekly_amount) {
            throw new DomainException(
                "El monto quincenal debe estar entre \${$cycle->min_biweekly_amount} y \${$cycle->max_biweekly_amount}."
            );
        }

        return DB::transaction(function () use (
            $actor,
            $targetUser,
            $cycle,
            $biweeklyAmount,
            $normalizedBeneficiary,
            $relationship,
            $initialStatus,
            $originalsReceived,
            $copy1AbsolutePath,
            $copy2AbsolutePath,
            $notifyUser
        ): VoluntarySavingsEnrollment {
            /** @var VoluntarySavingsCycle $lockedCycle */
            $lockedCycle = VoluntarySavingsCycle::query()
                ->whereKey($cycle->id)
                ->lockForUpdate()
                ->firstOrFail();

            $alreadyEnrolled = VoluntarySavingsEnrollment::query()
                ->where('voluntary_savings_cycle_id', $lockedCycle->id)
                ->where('user_id', $targetUser->id)
                ->exists();

            if ($alreadyEnrolled) {
                throw new DomainException("El trabajador {$targetUser->full_name} ya cuenta con un registro en el ciclo {$lockedCycle->fiscal_year}.");
            }

            $hasCopy1 = filled($copy1AbsolutePath) && is_file((string) $copy1AbsolutePath);
            $hasCopy2 = filled($copy2AbsolutePath) && is_file((string) $copy2AbsolutePath);
            $now = now();

            $resolvedStatus = $initialStatus;
            if ($initialStatus === VoluntarySavingsStatus::PendingDocuments && $hasCopy1 && $hasCopy2) {
                $resolvedStatus = VoluntarySavingsStatus::UnderReview;
            }

            $copyStatus = $initialStatus === VoluntarySavingsStatus::Approved
                ? DocumentStatus::Valid
                : DocumentStatus::Pending;

            $enrollment = VoluntarySavingsEnrollment::create([
                'voluntary_savings_cycle_id' => $lockedCycle->id,
                'user_id' => $targetUser->id,
                'biweekly_amount' => $biweeklyAmount,
                'beneficiary_name' => $normalizedBeneficiary,
                'beneficiary_relationship' => $relationship,
                'status' => $resolvedStatus,
                'copy_1_status' => $hasCopy1 ? $copyStatus : ($initialStatus === VoluntarySavingsStatus::Approved ? DocumentStatus::Valid : null),
                'copy_1_reviewed_by' => ($hasCopy1 && $initialStatus === VoluntarySavingsStatus::Approved) ? $actor->id : null,
                'copy_1_reviewed_at' => ($hasCopy1 && $initialStatus === VoluntarySavingsStatus::Approved) ? $now : null,
                'copy_2_status' => $hasCopy2 ? $copyStatus : ($initialStatus === VoluntarySavingsStatus::Approved ? DocumentStatus::Valid : null),
                'copy_2_reviewed_by' => ($hasCopy2 && $initialStatus === VoluntarySavingsStatus::Approved) ? $actor->id : null,
                'copy_2_reviewed_at' => ($hasCopy2 && $initialStatus === VoluntarySavingsStatus::Approved) ? $now : null,
                'documents_submitted_at' => ($hasCopy1 && $hasCopy2) ? $now : null,
                'approved_by' => $initialStatus === VoluntarySavingsStatus::Approved ? $actor->id : null,
                'approved_at' => $initialStatus === VoluntarySavingsStatus::Approved ? $now : null,
                'originals_received_at' => $originalsReceived ? $now : null,
                'originals_received_by' => $originalsReceived ? $actor->id : null,
            ]);

            if ($hasCopy1) {
                $enrollment->addMedia((string) $copy1AbsolutePath)
                    ->preservingOriginal()
                    ->toMediaCollection(VoluntarySavingsDocumentSlot::Copy1->getCollectionName());
            }

            if ($hasCopy2) {
                $enrollment->addMedia((string) $copy2AbsolutePath)
                    ->preservingOriginal()
                    ->toMediaCollection(VoluntarySavingsDocumentSlot::Copy2->getCollectionName());
            }

            AuditService::log('voluntary_savings_manual_created', $actor->id, $enrollment->id, [
                'target_user_id' => $targetUser->id,
                'cycle_id' => $lockedCycle->id,
                'fiscal_year' => $lockedCycle->fiscal_year,
                'initial_status' => $resolvedStatus->value,
                'originals_received' => $originalsReceived,
            ]);

            $enrollment->load(['user', 'cycle', 'media']);

            if ($notifyUser && $enrollment->status === VoluntarySavingsStatus::Approved) {
                $this->dispatchStatusNotifications($enrollment);
            }

            return $enrollment;
        });
    }

    protected function dispatchStatusNotifications(
        VoluntarySavingsEnrollment $enrollment,
        ?VoluntarySavingsDocumentSlot $rejectedSlot = null,
        ?string $rejectionReason = null,
    ): void {
        DB::afterCommit(function () use ($enrollment, $rejectedSlot, $rejectionReason): void {
            $user = $enrollment->user;

            if (! $user) {
                return;
            }

            $fiscalYear = $enrollment->cycle?->fiscal_year ?? '';
            $viewUrl = VoluntarySavingsEnrollmentResource::getUrl('view', ['record' => $enrollment]);

            if ($enrollment->status === VoluntarySavingsStatus::Approved) {
                Notification::make()
                    ->title("Ahorro Voluntario {$fiscalYear} aprobado")
                    ->body('Tus dos ejemplares firmados fueron aprobados. Recuerda entregar los originales en oficina.')
                    ->success()
                    ->actions([
                        Action::make('view')
                            ->label('Ver trámite')
                            ->url($viewUrl),
                    ])
                    ->sendToDatabase($user);
            } elseif ($enrollment->status === VoluntarySavingsStatus::Rejected) {
                $slotLabel = $rejectedSlot?->getShortLabel() ?? 'documento';

                Notification::make()
                    ->title("Ahorro Voluntario {$fiscalYear}: {$slotLabel} rechazado")
                    ->body($rejectionReason ?? 'Revisa las observaciones y vuelve a subir el ejemplar corregido.')
                    ->danger()
                    ->actions([
                        Action::make('view')
                            ->label('Corregir')
                            ->url($viewUrl),
                    ])
                    ->sendToDatabase($user);
            }

            if (filled($user->email)) {
                Mail::to($user->email)->queue(new VoluntarySavingsStatusMail($enrollment));
            }
        });
    }
}
