<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Pages;

use App\Enums\DocumentStatus;
use App\Enums\VoluntarySavingsDocumentSlot;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ViewVoluntarySavingsEnrollment extends ViewRecord
{
    protected static string $resource = VoluntarySavingsEnrollmentResource::class;

    protected string $view = 'filament.voluntary-savings.view-enrollment';

    /** @var array<string, mixed>|null */
    public ?array $uploadData = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->uploadForm->fill();
    }

    public function getTitle(): string
    {
        /** @var VoluntarySavingsEnrollment $record */
        $record = $this->getRecord();

        return "Ahorro Voluntario — Ciclo {$record->cycle?->fiscal_year}";
    }

    protected function getForms(): array
    {
        return [
            'uploadForm',
        ];
    }

    public function uploadForm(Schema $schema): Schema
    {
        /** @var VoluntarySavingsEnrollment $record */
        $record = $this->getRecord();
        /** @var User|null $currentUser */
        $currentUser = auth()->user();
        $isLeaderOrAdmin = $currentUser?->isLeaderOrAdmin() ?? false;

        [$sectionHeading, $sectionDescription] = match ($record->status) {
            VoluntarySavingsStatus::Approved => [
                'Ejemplares firmados',
                'Ambos documentos fueron aprobados y ya no requieren cambios.',
            ],
            VoluntarySavingsStatus::UnderReview => [
                'Ejemplares enviados a revisión',
                'Puedes consultar los archivos cargados mientras la directiva completa la validación.',
            ],
            default => [
                'Ejemplares firmados y con huella',
                'Sube cada ejemplar por separado en formato PDF, JPG o PNG (máximo 15 MB por archivo).',
            ],
        };

        return $schema
            ->model($record)
            ->statePath('uploadData')
            ->components([
                Section::make($sectionHeading)
                    ->description($sectionDescription)
                    ->icon(Heroicon::DocumentArrowUp)
                    ->schema([
                        $this->makeSlotSection($record, VoluntarySavingsDocumentSlot::Copy1, 'data-savings-copy-1-upload', $isLeaderOrAdmin),
                        $this->makeSlotSection($record, VoluntarySavingsDocumentSlot::Copy2, 'data-savings-copy-2-upload', $isLeaderOrAdmin),
                    ]),
            ]);
    }

    protected function makeSlotSection(
        VoluntarySavingsEnrollment $record,
        VoluntarySavingsDocumentSlot $slot,
        string $dataAttribute,
        bool $isLeaderOrAdmin,
    ): Section {
        $copyStatus = $record->getCopyStatus($slot);
        $rejectionReason = $record->getCopyRejectionReason($slot);
        $canUpload = $isLeaderOrAdmin || $record->canUserUploadCopy($slot);
        $collection = $slot->getCollectionName();

        $description = match ($copyStatus) {
            DocumentStatus::Valid => 'Aprobado por la directiva.',
            DocumentStatus::Invalid => 'Rechazado. Sube una copia corregida y envíala nuevamente a revisión.',
            DocumentStatus::Pending => 'Cargado y en espera de revisión.',
            default => 'Pendiente de subir.',
        };

        $components = [];

        if ($copyStatus === DocumentStatus::Invalid && filled($rejectionReason)) {
            $components[] = Callout::make('Motivo de rechazo')
                ->description($rejectionReason)
                ->danger()
                ->columnSpanFull();
        }

        $components[] = SpatieMediaLibraryFileUpload::make($collection)
            ->label($slot->getLabel() ?? $slot->getShortLabel())
            ->collection($collection)
            ->disk('local')
            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(15360)
            ->downloadable()
            ->openable()
            ->deletable($canUpload)
            ->disabled(! $canUpload)
            ->extraAttributes([$dataAttribute => 'true'])
            ->getUploadedFileUsing(static function (SpatieMediaLibraryFileUpload $component, string $file) use ($record, $slot): ?array {
                $media = $record->getMedia($slot->getCollectionName())->firstWhere('uuid', $file);

                if (! $media instanceof Media) {
                    return null;
                }

                return [
                    'name' => $media->getAttributeValue('name') ?? $media->getAttributeValue('file_name'),
                    'size' => $media->getAttributeValue('size'),
                    'type' => $media->getAttributeValue('mime_type'),
                    'url' => route('portal.voluntary-savings.documents.show', [
                        'enrollment' => $record,
                        'slot' => $slot->value,
                    ]),
                ];
            })
            ->columnSpanFull();

        if ($canUpload) {
            $components[] = View::make('filament.transparency-records.document-scanner')
                ->viewData([
                    'targetSelector' => "[{$dataAttribute}]",
                    'triggerLabel' => 'Escanear '.$slot->getShortLabel(),
                    'defaultFilenamePrefix' => "{$slot->value}-ahorro-{$record->cycle?->fiscal_year}",
                ])
                ->columnSpanFull();
        }

        return Section::make($slot->getLabel() ?? $slot->getShortLabel())
            ->description($description)
            ->schema($components);
    }

    public function saveUploadedDocuments(): void
    {
        /** @var VoluntarySavingsEnrollment $record */
        $record = $this->getRecord();
        /** @var User $actor */
        $actor = auth()->user();

        abort_unless($actor->can('uploadDocuments', $record), 403);

        $this->uploadForm->getState();
        $this->uploadForm->saveRelationships();

        $updated = app(VoluntarySavingsService::class)->syncUploadedDocuments($record, $actor);

        $this->record = $updated;
        $this->uploadForm->fill();

        if ($updated->status === VoluntarySavingsStatus::UnderReview) {
            Notification::make()
                ->title('Ejemplares enviados a revisión')
                ->body('Tus dos ejemplares quedaron registrados para revisión. Recuerda entregar los originales en la oficina sindical.')
                ->success()
                ->send();
        } else {
            $missing = 2 - $updated->uploadedCopiesCount();
            Notification::make()
                ->title('Avance guardado')
                ->body("Falta subir {$missing} ejemplar para poder enviar tu inscripción a revisión.")
                ->info()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        /** @var VoluntarySavingsEnrollment $record */
        $record = $this->getRecord();

        return [
            Action::make('downloadFormat')
                ->label('Descargar Formato PDF')
                ->icon(Heroicon::ArrowDownTray)
                ->color('primary')
                ->url(route('portal.voluntary-savings.format', [
                    'enrollment' => $record,
                    'download' => 1,
                ]))
                ->openUrlInNewTab(),

            EditAction::make()
                ->label('Editar monto / beneficiario')
                ->visible(fn (): bool => auth()->user()?->can('update', $record) ?? false),

            Action::make('reviewDocuments')
                ->label('Revisar documentos')
                ->icon(Heroicon::DocumentCheck)
                ->color('info')
                ->visible(fn (): bool => (auth()->user()?->can('review', $record) ?? false)
                    && $record->uploadedCopiesCount() > 0)
                ->url(VoluntarySavingsEnrollmentResource::getUrl('review-documents', [
                    'record' => $record,
                ])),
        ];
    }
}
