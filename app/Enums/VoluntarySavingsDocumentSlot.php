<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum VoluntarySavingsDocumentSlot: string implements HasLabel
{
    case Copy1 = 'ejemplar_1';
    case Copy2 = 'ejemplar_2';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Copy1 => 'Ejemplar 1 (Firmado y con huella)',
            self::Copy2 => 'Ejemplar 2 (Firmado y con huella)',
        };
    }

    public function getShortLabel(): string
    {
        return match ($this) {
            self::Copy1 => 'Ejemplar 1',
            self::Copy2 => 'Ejemplar 2',
        };
    }

    public function getCollectionName(): string
    {
        return match ($this) {
            self::Copy1 => 'signed_copy_1',
            self::Copy2 => 'signed_copy_2',
        };
    }

    public function getStatusColumn(): string
    {
        return match ($this) {
            self::Copy1 => 'copy_1_status',
            self::Copy2 => 'copy_2_status',
        };
    }

    public function getRejectionReasonColumn(): string
    {
        return match ($this) {
            self::Copy1 => 'copy_1_rejection_reason',
            self::Copy2 => 'copy_2_rejection_reason',
        };
    }

    public function getReviewedByColumn(): string
    {
        return match ($this) {
            self::Copy1 => 'copy_1_reviewed_by',
            self::Copy2 => 'copy_2_reviewed_by',
        };
    }

    public function getReviewedAtColumn(): string
    {
        return match ($this) {
            self::Copy1 => 'copy_1_reviewed_at',
            self::Copy2 => 'copy_2_reviewed_at',
        };
    }

    public function getIcon(): Heroicon
    {
        return Heroicon::DocumentCheck;
    }
}
