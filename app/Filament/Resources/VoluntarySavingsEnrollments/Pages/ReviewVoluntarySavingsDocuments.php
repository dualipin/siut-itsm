<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Pages;

use App\Enums\VoluntarySavingsDocumentSlot;
use App\Filament\Resources\VoluntarySavingsEnrollments\Schemas\VoluntarySavingsDocumentReviewInfolist;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ReviewVoluntarySavingsDocuments extends ViewRecord
{
    protected static string $resource = VoluntarySavingsEnrollmentResource::class;

    protected static ?string $title = 'Revisión de Ejemplares — Ahorro Voluntario';

    public string $activeSlot = 'ejemplar_1';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        abort_unless(
            auth()->user()?->can('review', $this->getRecord()),
            403,
            'No tienes autorización para revisar documentos de ahorro voluntario.'
        );

        $requested = (string) request()->query('slot', '');
        if (VoluntarySavingsDocumentSlot::tryFrom($requested) !== null) {
            $this->activeSlot = $requested;
        } else {
            $this->activeSlot = VoluntarySavingsDocumentSlot::Copy1->value;
        }
    }

    public function infolist(Schema $schema): Schema
    {
        return VoluntarySavingsDocumentReviewInfolist::configure($schema);
    }

    protected function getHeaderActions(): array
    {
        /** @var VoluntarySavingsEnrollment $enrollment */
        $enrollment = $this->getRecord();

        return [
            Action::make('backToEnrollment')
                ->label('Volver a la inscripción')
                ->icon(Heroicon::ArrowLeft)
                ->color('gray')
                ->url(VoluntarySavingsEnrollmentResource::getUrl('view', ['record' => $enrollment])),

            Action::make('downloadFormat')
                ->label('Ver formato PDF')
                ->icon(Heroicon::DocumentText)
                ->color('gray')
                ->url(route('portal.voluntary-savings.format', [
                    'enrollment' => $enrollment,
                    'download' => 1,
                ]))
                ->openUrlInNewTab(),

            Action::make('toggleOriginals')
                ->label(fn (): string => $this->getRecord()->originals_received_at
                    ? 'Originales en oficina'
                    : 'Confirmar originales en oficina')
                ->icon(Heroicon::InboxArrowDown)
                ->color(fn (): string => $this->getRecord()->originals_received_at ? 'success' : 'gray')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => $this->getRecord()->originals_received_at
                    ? 'Quitar marca de originales recibidos'
                    : 'Confirmar recepción de originales')
                ->modalDescription(fn (): string => $this->getRecord()->originals_received_at
                    ? "La inscripción de {$this->getRecord()->user?->full_name} volverá a figurar con originales pendientes de entrega."
                    : "Se registrará que {$this->getRecord()->user?->full_name} entregó los dos formatos originales firmados en la oficina sindical.")
                ->modalSubmitActionLabel(fn (): string => $this->getRecord()->originals_received_at
                    ? 'Quitar marca'
                    : 'Confirmar recepción')
                ->action(function (): void {
                    /** @var VoluntarySavingsEnrollment $record */
                    $record = $this->getRecord();
                    /** @var User $actor */
                    $actor = auth()->user();

                    $next = $record->originals_received_at === null;
                    $this->record = app(VoluntarySavingsService::class)->setOriginalsReceived($record, $actor, $next);

                    Notification::make()
                        ->title($next ? 'Originales marcados como recibidos' : 'Marca de originales removida')
                        ->success()
                        ->send();
                }),

            Action::make('approveAll')
                ->label('Aprobar ambos ejemplares')
                ->icon(Heroicon::CheckCircle)
                ->color('success')
                ->visible(fn (): bool => $this->getRecord()->hasBothCopiesUploaded())
                ->requiresConfirmation()
                ->modalHeading(fn (): string => "Aprobar ambos ejemplares de {$this->getRecord()->user?->full_name}")
                ->modalDescription('La inscripción cambiará a estado Aprobado y se enviará una notificación en el portal y un correo electrónico al trabajador.')
                ->modalSubmitActionLabel('Aprobar y notificar')
                ->action(function (): void {
                    /** @var VoluntarySavingsEnrollment $record */
                    $record = $this->getRecord();
                    /** @var User $reviewer */
                    $reviewer = auth()->user();

                    try {
                        $this->record = app(VoluntarySavingsService::class)->approveAllCopies($record, $reviewer);

                        Notification::make()
                            ->title('Ahorro voluntario aprobado')
                            ->body('Se aprobaron ambos ejemplares y se notificó al agremiado.')
                            ->success()
                            ->send();
                    } catch (DomainException $e) {
                        Notification::make()
                            ->title('No se pudo aprobar')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    public function approveActiveSlot(): void
    {
        /** @var VoluntarySavingsEnrollment $record */
        $record = $this->getRecord();
        /** @var User $reviewer */
        $reviewer = auth()->user();

        abort_unless($reviewer->can('review', $record), 403);

        $slot = VoluntarySavingsDocumentSlot::from($this->activeSlot);

        try {
            $this->record = app(VoluntarySavingsService::class)->approveCopy($record, $slot, $reviewer);

            Notification::make()
                ->title("{$slot->getShortLabel()} aprobado")
                ->success()
                ->send();
        } catch (DomainException $e) {
            Notification::make()
                ->title('Error al aprobar')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function rejectSlotAction(): Action
    {
        return Action::make('rejectSlot')
            ->label('Rechazar ejemplar')
            ->icon(Heroicon::XCircle)
            ->color('danger')
            ->modalHeading('Rechazar ejemplar')
            ->modalDescription('El trabajador recibirá el motivo por correo y en el portal para corregir y volver a subir únicamente este ejemplar.')
            ->modalSubmitActionLabel('Rechazar y notificar')
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo del rechazo')
                    ->required()
                    ->rows(3)
                    ->placeholder('Ej. Falta firma o huella dactilar legible en la hoja.'),
            ])
            ->action(function (array $data, array $arguments): void {
                /** @var VoluntarySavingsEnrollment $record */
                $record = $this->getRecord();
                /** @var User $reviewer */
                $reviewer = auth()->user();

                abort_unless($reviewer->can('review', $record), 403);

                $slotValue = (string) ($arguments['slot'] ?? $this->activeSlot);
                $slot = VoluntarySavingsDocumentSlot::from($slotValue);

                try {
                    $this->record = app(VoluntarySavingsService::class)->rejectCopy(
                        $record,
                        $slot,
                        $reviewer,
                        (string) $data['reason'],
                    );

                    Notification::make()
                        ->title("{$slot->getShortLabel()} rechazado")
                        ->body('Se notificó al trabajador para que vuelva a subir el ejemplar.')
                        ->warning()
                        ->send();
                } catch (DomainException $e) {
                    Notification::make()
                        ->title('Error al rechazar')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}
