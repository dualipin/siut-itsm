<?php

namespace App\Filament\Resources\VoluntarySavingsCycles\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VoluntarySavingsCyclesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('fiscal_year')
                    ->label('Ciclo')
                    ->sortable()
                    ->badge()
                    ->color('primary'),

                TextColumn::make('document_date')
                    ->label('Fecha del oficio')
                    ->date('d/m/Y')
                    ->sortable(),

                IconColumn::make('is_open')
                    ->label('Inscripciones abiertas')
                    ->boolean(),

                TextColumn::make('max_biweekly_amount')
                    ->label('Monto máx. quincenal')
                    ->money('MXN', locale: 'es_MX'),

                TextColumn::make('enrollments_count')
                    ->label('Inscritos')
                    ->counts('enrollments')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('enrollments_sum_biweekly_amount')
                    ->label('Total quincenal')
                    ->sum('enrollments', 'biweekly_amount')
                    ->money('MXN', locale: 'es_MX'),
            ])
            ->defaultSort('fiscal_year', 'desc')
            ->recordActions([
                EditAction::make(),
            ])
            ->emptyStateHeading('Sin ciclos anuales configurados')
            ->emptyStateDescription('Crea un ciclo anual para definir la fecha del oficio y habilitar las inscripciones de ahorro voluntario.');
    }
}
