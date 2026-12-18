<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Schemas;

use App\Enums\DocumentStatus;
use App\Enums\VoluntarySavingsDocumentSlot;
use App\Models\VoluntarySavingsEnrollment;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class VoluntarySavingsDocumentReviewInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.voluntary-savings.review-documents-panel')
                ->columnSpanFull()
                ->viewData(static function (VoluntarySavingsEnrollment $record): array {
                    $record->loadMissing(['user', 'cycle', 'media']);

                    $slotsData = [];
                    $validCount = 0;

                    foreach (VoluntarySavingsDocumentSlot::cases() as $slot) {
                        $media = $record->getCopyMedia($slot);
                        $status = $record->getCopyStatus($slot);
                        $rejectionReason = $record->getCopyRejectionReason($slot);

                        if ($status === DocumentStatus::Valid) {
                            $validCount++;
                        }

                        $slotsData[$slot->value] = [
                            'slot' => $slot,
                            'label' => $slot->getLabel(),
                            'shortLabel' => $slot->getShortLabel(),
                            'icon' => $slot->getIcon(),
                            'media' => $media,
                            'fileName' => $media?->file_name,
                            'mimeType' => $media?->mime_type,
                            'isPdf' => $media?->mime_type === 'application/pdf',
                            'documentUrl' => $media
                                ? route('portal.voluntary-savings.documents.show', [
                                    'enrollment' => $record,
                                    'slot' => $slot->value,
                                    'v' => $media->getKey(),
                                ])
                                : null,
                            'downloadUrl' => $media
                                ? route('portal.voluntary-savings.documents.show', [
                                    'enrollment' => $record,
                                    'slot' => $slot->value,
                                    'download' => 1,
                                ])
                                : null,
                            'status' => $status,
                            'statusLabel' => match ($status) {
                                DocumentStatus::Valid => 'Aprobado',
                                DocumentStatus::Invalid => 'Rechazado',
                                DocumentStatus::Pending => 'Pendiente de revisión',
                                default => $media ? 'Pendiente de revisión' : 'Sin archivo',
                            },
                            'statusColor' => $status?->getColor() ?? ($media ? 'warning' : 'gray'),
                            'rejectionReason' => $rejectionReason,
                        ];
                    }

                    return [
                        'enrollment' => $record,
                        'slotsData' => $slotsData,
                        'validCount' => $validCount,
                        'totalSlots' => count(VoluntarySavingsDocumentSlot::cases()),
                    ];
                }),
        ]);
    }
}
