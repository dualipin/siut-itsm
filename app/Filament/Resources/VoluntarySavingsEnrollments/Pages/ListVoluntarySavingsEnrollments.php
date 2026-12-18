<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Pages;

use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListVoluntarySavingsEnrollments extends ListRecords
{
    protected static string $resource = VoluntarySavingsEnrollmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Inscribirme al Ahorro')
                ->visible(fn (): bool => auth()->user()?->can('create', VoluntarySavingsEnrollment::class) ?? false),

            Action::make('createManual')
                ->label('Registrar trabajador')
                ->icon(Heroicon::UserPlus)
                ->color('primary')
                ->visible(fn (): bool => auth()->user()?->can('createManual', VoluntarySavingsEnrollment::class) ?? false)
                ->url(VoluntarySavingsEnrollmentResource::getUrl('create-manual')),

            Action::make('importBulk')
                ->label('Importar CSV')
                ->icon(Heroicon::ArrowUpTray)
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => auth()->user()?->can('import', VoluntarySavingsEnrollment::class) ?? false)
                ->url(VoluntarySavingsEnrollmentResource::getUrl('import')),
        ];
    }

    public function getSubheading(): ?string
    {
        $activeCycle = VoluntarySavingsCycle::activeCycle();

        if (! $activeCycle) {
            return 'No hay un ciclo anual abierto para nuevas inscripciones en este momento.';
        }

        return "Ciclo activo: {$activeCycle->fiscal_year} — Monto máximo quincenal: \${$activeCycle->max_biweekly_amount} MXN.";
    }

    public function getTabs(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user?->isLeaderOrAdmin()) {
            return [];
        }

        return [
            'all' => Tab::make('Todos'),
            'under_review' => Tab::make('En revisión')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', VoluntarySavingsStatus::UnderReview))
                ->badge(VoluntarySavingsEnrollment::query()->where('status', VoluntarySavingsStatus::UnderReview)->count() ?: null)
                ->badgeColor('warning'),
            'pending_documents' => Tab::make('Pendientes')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', VoluntarySavingsStatus::PendingDocuments)),
            'approved' => Tab::make('Aprobados')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', VoluntarySavingsStatus::Approved)),
            'rejected' => Tab::make('Rechazados')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', VoluntarySavingsStatus::Rejected)),
        ];
    }
}
