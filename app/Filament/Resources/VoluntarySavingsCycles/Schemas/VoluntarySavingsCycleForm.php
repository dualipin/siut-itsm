<?php

namespace App\Filament\Resources\VoluntarySavingsCycles\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class VoluntarySavingsCycleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Configuración del ciclo anual')
                ->description('Define el año del ciclo, la fecha impresa en el oficio y los límites de ahorro quincenal.')
                ->icon(Heroicon::CalendarDays)
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('fiscal_year')
                            ->label('Año del ciclo')
                            ->numeric()
                            ->integer()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->minValue(2024)
                            ->maxValue(2100)
                            ->default(now()->addYear()->year),

                        DatePicker::make('document_date')
                            ->label('Fecha del oficio')
                            ->helperText('Se imprime en el encabezado del formato (Macuspana, Tabasco a ...).')
                            ->required()
                            ->default(now()),

                        TextInput::make('min_biweekly_amount')
                            ->label('Monto mínimo quincenal (MXN)')
                            ->numeric()
                            ->integer()
                            ->prefix('$')
                            ->required()
                            ->minValue(1)
                            ->default(1),

                        TextInput::make('max_biweekly_amount')
                            ->label('Monto máximo quincenal (MXN)')
                            ->numeric()
                            ->integer()
                            ->prefix('$')
                            ->required()
                            ->gte('min_biweekly_amount')
                            ->default(1000),

                        Toggle::make('is_open')
                            ->label('Permitir nuevas inscripciones')
                            ->helperText('Actívalo para que los trabajadores se inscriban desde su portal. La directiva puede capturar registros manuales o importar CSV aunque esté cerrado.')
                            ->default(true)
                            ->columnSpanFull(),
                    ]),
                ]),

            Section::make('Datos del Formato PDF')
                ->description('Personaliza los destinatarios y las quincenas de vigencia impresas en el oficio.')
                ->icon(Heroicon::DocumentText)
                ->collapsible()
                ->collapsed()
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('director_name')
                            ->label('Nombre del Director General')
                            ->required()
                            ->maxLength(255)
                            ->default('LIC. MANOLO GÓMEZ MORALES.'),

                        TextInput::make('director_title')
                            ->label('Cargo del Director General')
                            ->required()
                            ->maxLength(255)
                            ->default('DIRECTOR GENERAL DEL I.T.S.M.'),

                        TextInput::make('attention_name')
                            ->label("Nombre en AT'N")
                            ->required()
                            ->maxLength(255)
                            ->default('L.C.P. YOLANDA OROPEZA GUTIÉRREZ.'),

                        TextInput::make('attention_title')
                            ->label("Cargo en AT'N")
                            ->required()
                            ->maxLength(255)
                            ->default('SUBDIRECCIÓN DE SERVICIOS ADMINISTRATIVOS DEL ITSM.'),

                        TextInput::make('start_fortnight_label')
                            ->label('Texto de quincena de inicio')
                            ->required()
                            ->maxLength(255)
                            ->default('1ra. Quincena de enero'),

                        TextInput::make('end_fortnight_label')
                            ->label('Texto de quincena de conclusión')
                            ->required()
                            ->maxLength(255)
                            ->default('1ra quincena del mes de octubre'),

                        TextInput::make('ccp_personnel_text')
                            ->label('C.C.P. Departamento de Personal')
                            ->required()
                            ->maxLength(255)
                            ->default('C.C.P. Isaí Vásquez Díaz /depto. de personal del ITSM. para su conocimiento')
                            ->columnSpanFull(),
                    ]),
                ]),
        ]);
    }
}
