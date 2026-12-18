<?php

namespace App\Filament\Resources\VoluntarySavingsCycles;

use App\Filament\Resources\VoluntarySavingsCycles\Pages\CreateVoluntarySavingsCycle;
use App\Filament\Resources\VoluntarySavingsCycles\Pages\EditVoluntarySavingsCycle;
use App\Filament\Resources\VoluntarySavingsCycles\Pages\ListVoluntarySavingsCycles;
use App\Filament\Resources\VoluntarySavingsCycles\Schemas\VoluntarySavingsCycleForm;
use App\Filament\Resources\VoluntarySavingsCycles\Tables\VoluntarySavingsCyclesTable;
use App\Models\VoluntarySavingsCycle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class VoluntarySavingsCycleResource extends Resource
{
    protected static ?string $model = VoluntarySavingsCycle::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::CalendarDays;

    protected static ?string $recordTitleAttribute = 'fiscal_year';

    protected static ?string $modelLabel = 'Ciclo de Ahorro';

    protected static ?string $pluralModelLabel = 'Ciclos de Ahorro';

    protected static ?string $navigationLabel = 'Ciclos de Ahorro';

    protected static ?string $breadcrumb = 'Ciclos de Ahorro';

    protected static \UnitEnum|string|null $navigationGroup = 'Administración';

    protected static ?int $navigationSort = 12;

    public static function form(Schema $schema): Schema
    {
        return VoluntarySavingsCycleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VoluntarySavingsCyclesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVoluntarySavingsCycles::route('/'),
            'create' => CreateVoluntarySavingsCycle::route('/create'),
            'edit' => EditVoluntarySavingsCycle::route('/{record}/edit'),
        ];
    }
}
