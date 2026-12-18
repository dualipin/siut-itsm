<?php

namespace App\Models;

use App\Enums\BeneficiaryRelationship;
use App\Enums\DocumentStatus;
use App\Enums\VoluntarySavingsDocumentSlot;
use App\Enums\VoluntarySavingsStatus;
use Database\Factories\VoluntarySavingsEnrollmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class VoluntarySavingsEnrollment extends Model implements HasMedia
{
    /** @use HasFactory<VoluntarySavingsEnrollmentFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    protected $fillable = [
        'voluntary_savings_cycle_id',
        'user_id',
        'biweekly_amount',
        'beneficiary_name',
        'beneficiary_relationship',
        'status',
        'copy_1_status',
        'copy_1_rejection_reason',
        'copy_1_reviewed_by',
        'copy_1_reviewed_at',
        'copy_2_status',
        'copy_2_rejection_reason',
        'copy_2_reviewed_by',
        'copy_2_reviewed_at',
        'documents_submitted_at',
        'approved_by',
        'approved_at',
        'originals_received_at',
        'originals_received_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'biweekly_amount' => 'integer',
            'beneficiary_relationship' => BeneficiaryRelationship::class,
            'status' => VoluntarySavingsStatus::class,
            'copy_1_status' => DocumentStatus::class,
            'copy_1_reviewed_at' => 'datetime',
            'copy_2_status' => DocumentStatus::class,
            'copy_2_reviewed_at' => 'datetime',
            'documents_submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'originals_received_at' => 'datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(VoluntarySavingsDocumentSlot::Copy1->getCollectionName())
            ->useDisk('local')
            ->singleFile();

        $this->addMediaCollection(VoluntarySavingsDocumentSlot::Copy2->getCollectionName())
            ->useDisk('local')
            ->singleFile();
    }

    /**
     * @return BelongsTo<VoluntarySavingsCycle, $this>
     */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(VoluntarySavingsCycle::class, 'voluntary_savings_cycle_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function originalsReceivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'originals_received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function copy1ReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'copy_1_reviewed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function copy2ReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'copy_2_reviewed_by');
    }

    public function getCopyMedia(VoluntarySavingsDocumentSlot $slot): ?Media
    {
        return $this->getFirstMedia($slot->getCollectionName());
    }

    public function getCopyStatus(VoluntarySavingsDocumentSlot $slot): ?DocumentStatus
    {
        return match ($slot) {
            VoluntarySavingsDocumentSlot::Copy1 => $this->copy_1_status,
            VoluntarySavingsDocumentSlot::Copy2 => $this->copy_2_status,
        };
    }

    public function getCopyRejectionReason(VoluntarySavingsDocumentSlot $slot): ?string
    {
        return match ($slot) {
            VoluntarySavingsDocumentSlot::Copy1 => $this->copy_1_rejection_reason,
            VoluntarySavingsDocumentSlot::Copy2 => $this->copy_2_rejection_reason,
        };
    }

    public function hasBothCopiesUploaded(): bool
    {
        return $this->getCopyMedia(VoluntarySavingsDocumentSlot::Copy1) !== null
            && $this->getCopyMedia(VoluntarySavingsDocumentSlot::Copy2) !== null;
    }

    public function uploadedCopiesCount(): int
    {
        $count = 0;

        if ($this->getCopyMedia(VoluntarySavingsDocumentSlot::Copy1) !== null) {
            $count++;
        }

        if ($this->getCopyMedia(VoluntarySavingsDocumentSlot::Copy2) !== null) {
            $count++;
        }

        return $count;
    }

    public function canUserEditEnrollmentData(): bool
    {
        return $this->status === VoluntarySavingsStatus::PendingDocuments
            && $this->uploadedCopiesCount() === 0;
    }

    public function canUserUploadCopy(VoluntarySavingsDocumentSlot $slot): bool
    {
        if ($this->status === VoluntarySavingsStatus::Approved) {
            return false;
        }

        return $this->getCopyStatus($slot) !== DocumentStatus::Valid;
    }
}
