<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Tables;

use App\Actions\ExportVoluntarySavingsReport;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VoluntarySavingsEnrollmentsTable
{
    public static function configure(Table $table): Table
    {
        $isLeaderOrAdmin = static fn (): bool => auth()->user() instanceof User
            && auth()->user()->isLeaderOrAdmin();

        return $table
            ->columns([
                TextColumn::make('cycle.fiscal_year')
                    ->label('Ciclo')
                    ->badge()
                    ->color('primary')
                    ->sortable(),

                TextColumn::make('user.full_name')
                    ->label('Trabajador')
                    ->searchable(['users.name', 'users.surnames', 'users.curp'])
                    ->visible($isLeaderOrAdmin),

                TextColumn::make('biweekly_amount')
                    ->label('Monto quincenal')
                    ->money('MXN', locale: 'es_MX')
                    ->sortable(),

                TextColumn::make('beneficiary_name')
                    ->label('Beneficiario')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('beneficiary_relationship')
                    ->label('Parentesco')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->sortable(),

                TextColumn::make('uploaded_copies')
                    ->label('Ejemplares')
                    ->state(fn (VoluntarySavingsEnrollment $record): string => $record->uploadedCopiesCount().'/2')
                    ->badge()
                    ->color(fn (VoluntarySavingsEnrollment $record): string => $record->hasBothCopiesUploaded() ? 'success' : 'warning'),

                IconColumn::make('originals_received_at')
                    ->label('Originales en oficina')
                    ->boolean()
                    ->getStateUsing(fn (VoluntarySavingsEnrollment $record): bool => $record->originals_received_at !== null)
                    ->trueIcon(Heroicon::CheckCircle)
                    ->falseIcon(Heroicon::Clock)
                    ->trueColor('success')
                    ->falseColor('gray'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('voluntary_savings_cycle_id')
                    ->label('Ciclo anual')
                    ->options(fn (): array => VoluntarySavingsCycle::query()
                        ->orderByDesc('fiscal_year')
                        ->pluck('fiscal_year', 'id')
                        ->mapWithKeys(fn (int $year, int $id): array => [$id => "Ciclo {$year}"])
                        ->all())
                    ->default(fn (): ?int => VoluntarySavingsCycle::query()->orderByDesc('fiscal_year')->value('id')),

                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(VoluntarySavingsStatus::class),

                TernaryFilter::make('originals_received')
                    ->label('Originales en oficina')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('originals_received_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('originals_received_at'),
                    )
                    ->visible($isLeaderOrAdmin),
            ])
            ->headerActions([
                Action::make('exportPdf')
                    ->label('Exportar PDF')
                    ->icon(Heroicon::DocumentArrowDown)
                    ->color('primary')
                    ->outlined()
                    ->visible($isLeaderOrAdmin)
                    ->action(function (Table $table): StreamedResponse {
                        $query = $table->getLivewire()->getFilteredTableQuery();
                        $cycleId = $table->getLivewire()->getTableFilterState('voluntary_savings_cycle_id')['value'] ?? null;
                        $cycle = $cycleId ? VoluntarySavingsCycle::find($cycleId) : null;

                        $pdf = app(ExportVoluntarySavingsReport::class)->toPdf($query, $cycle);
                        $filename = $cycle
                            ? "relacion-ahorro-voluntario-{$cycle->fiscal_year}.pdf"
                            : 'relacion-ahorro-voluntario.pdf';

                        return response()->streamDownload(
                            static function () use ($pdf): void {
                                echo $pdf->output();
                            },
                            $filename,
                            ['Content-Type' => 'application/pdf']
                        );
                    }),

                Action::make('exportCsv')
                    ->label('Exportar CSV (Excel)')
                    ->icon(Heroicon::TableCells)
                    ->color('success')
                    ->outlined()
                    ->visible($isLeaderOrAdmin)
                    ->action(function (Table $table): StreamedResponse {
                        $query = $table->getLivewire()->getFilteredTableQuery();
                        $cycleId = $table->getLivewire()->getTableFilterState('voluntary_savings_cycle_id')['value'] ?? null;
                        $cycle = $cycleId ? VoluntarySavingsCycle::find($cycleId) : null;

                        return app(ExportVoluntarySavingsReport::class)->toCsv($query, $cycle);
                    }),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Gestionar'),

                EditAction::make()
                    ->visible(fn (VoluntarySavingsEnrollment $record): bool => auth()->user()?->can('update', $record) ?? false),

                Action::make('downloadFormat')
                    ->label('Formato PDF')
                    ->icon(Heroicon::ArrowDownTray)
                    ->color('gray')
                    ->url(fn (VoluntarySavingsEnrollment $record): string => route('portal.voluntary-savings.format', [
                        'enrollment' => $record,
                        'download' => 1,
                    ]))
                    ->openUrlInNewTab(),

                Action::make('reviewDocuments')
                    ->label('Revisar documentos')
                    ->icon(Heroicon::DocumentCheck)
                    ->color('info')
                    ->visible(fn (VoluntarySavingsEnrollment $record): bool => (auth()->user()?->can('review', $record) ?? false)
                        && $record->uploadedCopiesCount() > 0)
                    ->url(fn (VoluntarySavingsEnrollment $record): string => VoluntarySavingsEnrollmentResource::getUrl('review-documents', [
                        'record' => $record,
                    ])),

                Action::make('toggleOriginals')
                    ->label(fn (VoluntarySavingsEnrollment $record): string => $record->originals_received_at
                        ? 'Quitar marca de originales'
                        : 'Confirmar originales en oficina')
                    ->icon(Heroicon::InboxArrowDown)
                    ->color(fn (VoluntarySavingsEnrollment $record): string => $record->originals_received_at ? 'gray' : 'success')
                    ->visible(fn (VoluntarySavingsEnrollment $record): bool => auth()->user()?->can('markOriginals', $record) ?? false)
                    ->requiresConfirmation()
                    ->modalHeading(fn (VoluntarySavingsEnrollment $record): string => $record->originals_received_at
                        ? 'Quitar marca de originales recibidos'
                        : 'Confirmar recepción de originales')
                    ->modalDescription(fn (VoluntarySavingsEnrollment $record): string => $record->originals_received_at
                        ? "La inscripción de {$record->user?->full_name} volverá a figurar con originales pendientes de entrega."
                        : "Se registrará que {$record->user?->full_name} entregó los dos formatos originales firmados en la oficina sindical.")
                    ->modalSubmitActionLabel(fn (VoluntarySavingsEnrollment $record): string => $record->originals_received_at
                        ? 'Quitar marca'
                        : 'Confirmar recepción')
                    ->action(function (VoluntarySavingsEnrollment $record): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        $nextState = $record->originals_received_at === null;

                        app(VoluntarySavingsService::class)->setOriginalsReceived($record, $actor, $nextState);

                        Notification::make()
                            ->title($nextState ? 'Originales confirmados en oficina' : 'Marca de originales removida')
                            ->success()
                            ->send();
                    }),
            ])
            ->emptyStateHeading('Sin inscripciones registradas')
            ->emptyStateDescription(function () use ($isLeaderOrAdmin): string {
                if ($isLeaderOrAdmin()) {
                    return 'No hay inscripciones que coincidan con los filtros actuales. Puedes registrar un trabajador manualmente o importar un archivo CSV.';
                }

                return VoluntarySavingsCycle::activeCycle()
                    ? 'Aún no te has inscrito al ciclo activo. Usa el botón "Inscribirme al Ahorro" para comenzar.'
                    : 'Aún no tienes inscripciones registradas y no hay un ciclo abierto en este momento.';
            });
    }
}
