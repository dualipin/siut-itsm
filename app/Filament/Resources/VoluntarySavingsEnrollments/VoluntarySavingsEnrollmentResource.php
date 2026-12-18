<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments;

use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\CreateManualVoluntarySavingsEnrollment;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\CreateVoluntarySavingsEnrollment;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\EditVoluntarySavingsEnrollment;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ImportVoluntarySavingsEnrollments;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ListVoluntarySavingsEnrollments;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ReviewVoluntarySavingsDocuments;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ViewVoluntarySavingsEnrollment;
use App\Filament\Resources\VoluntarySavingsEnrollments\Schemas\VoluntarySavingsEnrollmentForm;
use App\Filament\Resources\VoluntarySavingsEnrollments\Tables\VoluntarySavingsEnrollmentsTable;
use App\Models\User;
use App\Models\VoluntarySavingsEnrollment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class VoluntarySavingsEnrollmentResource extends Resource
{
    protected static ?string $model = VoluntarySavingsEnrollment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::BuildingLibrary;

    protected static ?string $recordTitleAttribute = 'beneficiary_name';

    protected static ?string $modelLabel = 'Ahorro Voluntario';

    protected static ?string $pluralModelLabel = 'Caja de Ahorro Voluntario';

    protected static ?string $navigationLabel = 'Caja de Ahorro Voluntario';

    protected static ?string $breadcrumb = 'Caja de Ahorro Voluntario';

    protected static \UnitEnum|string|null $navigationGroup = 'Administración';

    protected static ?int $navigationSort = 11;

    public static function getNavigationBadge(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user || ! $user->isLeaderOrAdmin()) {
            return null;
        }

        $count = static::getModel()::query()
            ->where('status', VoluntarySavingsStatus::UnderReview)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return VoluntarySavingsEnrollmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VoluntarySavingsEnrollmentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVoluntarySavingsEnrollments::route('/'),
            'create' => CreateVoluntarySavingsEnrollment::route('/create'),
            'create-manual' => CreateManualVoluntarySavingsEnrollment::route('/registro-manual'),
            'import' => ImportVoluntarySavingsEnrollments::route('/carga-masiva'),
            'view' => ViewVoluntarySavingsEnrollment::route('/{record}'),
            'edit' => EditVoluntarySavingsEnrollment::route('/{record}/edit'),
            'review-documents' => ReviewVoluntarySavingsDocuments::route('/{record}/review-documents'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['user', 'cycle', 'media']);

        /** @var User|null $user */
        $user = auth()->user();

        if ($user && $user->isLeaderOrAdmin()) {
            $query->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
        } elseif ($user) {
            $query->where('user_id', $user->id);
        }

        return $query;
    }
}
