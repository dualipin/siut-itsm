<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Schemas;

use App\Enums\BeneficiaryRelationship;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class VoluntarySavingsEnrollmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Inscripción a Caja de Ahorro Voluntario')
                ->description('Indica el monto quincenal que deseas ahorrar y designa a tu beneficiario.')
                ->icon(Heroicon::Banknotes)
                ->schema([
                    Placeholder::make('cycle_info')
                        ->label('Ciclo anual vigente')
                        ->content(function (?VoluntarySavingsEnrollment $record): string {
                            $cycle = $record?->cycle ?? VoluntarySavingsCycle::activeCycle();

                            if (! $cycle) {
                                return 'No hay un ciclo anual abierto para nuevas inscripciones en este momento.';
                            }

                            return "Ciclo {$cycle->fiscal_year} — Oficio fechado al {$cycle->formattedDocumentDate()}. Monto permitido: \${$cycle->min_biweekly_amount} a \${$cycle->max_biweekly_amount} MXN quincenales.";
                        })
                        ->columnSpanFull(),

                    Grid::make(2)->schema([
                        TextInput::make('biweekly_amount')
                            ->label('Monto quincenal a ahorrar (MXN)')
                            ->numeric()
                            ->integer()
                            ->prefix('$')
                            ->suffix('.00 M.N.')
                            ->required()
                            ->minValue(function (?VoluntarySavingsEnrollment $record): int {
                                $cycle = $record?->cycle ?? VoluntarySavingsCycle::activeCycle();

                                return $cycle?->min_biweekly_amount ?? 1;
                            })
                            ->maxValue(function (?VoluntarySavingsEnrollment $record): int {
                                $cycle = $record?->cycle ?? VoluntarySavingsCycle::activeCycle();

                                return $cycle?->max_biweekly_amount ?? 1000;
                            })
                            ->helperText(function (?VoluntarySavingsEnrollment $record): string {
                                $cycle = $record?->cycle ?? VoluntarySavingsCycle::activeCycle();
                                $max = $cycle?->max_biweekly_amount ?? 1000;

                                return "Ingresa un monto entero sin centavos (máximo \${$max} MXN). Se descontará de tu nómina quincenal.";
                            })
                            ->columnSpanFull(),

                        TextInput::make('beneficiary_name')
                            ->label('Nombre completo del beneficiario')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Ej. María Elena López Pérez')
                            ->helperText('Persona designada para recibir tus aportaciones y utilidades en caso de fallecimiento.'),

                        Select::make('beneficiary_relationship')
                            ->label('Parentesco')
                            ->options(BeneficiaryRelationship::class)
                            ->required()
                            ->native(false),
                    ]),
                ]),
        ]);
    }
}
