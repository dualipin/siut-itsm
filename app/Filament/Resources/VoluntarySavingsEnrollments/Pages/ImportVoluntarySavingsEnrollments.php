<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Pages;

use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsBulkImportService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportVoluntarySavingsEnrollments extends Page
{
    protected static string $resource = VoluntarySavingsEnrollmentResource::class;

    protected static ?string $title = 'Carga Masiva de Ahorro Voluntario (CSV)';

    protected static ?string $breadcrumb = 'Carga masiva';

    protected string $view = 'filament.voluntary-savings.import-enrollments';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $importReport = null;

    public string $reportFilter = 'all';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('import', VoluntarySavingsEnrollment::class) ?? false;
    }

    public function mount(): void
    {
        $defaultCycleId = VoluntarySavingsCycle::activeCycle()?->id
            ?? VoluntarySavingsCycle::query()->orderByDesc('fiscal_year')->value('id');

        $this->form->fill([
            'voluntary_savings_cycle_id' => $defaultCycleId,
            'initial_status' => VoluntarySavingsStatus::PendingDocuments->value,
            'default_originals_received' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Configuración de la importación')
                    ->description('Selecciona el ciclo destino y el estado inicial que tendrán las inscripciones creadas.')
                    ->icon(Heroicon::ArrowUpTray)
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('voluntary_savings_cycle_id')
                                ->label('Ciclo anual destino')
                                ->options(fn (): array => VoluntarySavingsCycle::query()
                                    ->orderByDesc('fiscal_year')
                                    ->get()
                                    ->mapWithKeys(fn (VoluntarySavingsCycle $cycle): array => [
                                        $cycle->id => "Ciclo {$cycle->fiscal_year}".($cycle->is_open ? ' (Abierto)' : ' (Cerrado)'),
                                    ])
                                    ->all())
                                ->required()
                                ->native(false),

                            Select::make('initial_status')
                                ->label('Estado inicial de las inscripciones')
                                ->options([
                                    VoluntarySavingsStatus::PendingDocuments->value => 'Pendiente de documentos',
                                    VoluntarySavingsStatus::Approved->value => 'Aprobado',
                                ])
                                ->required()
                                ->native(false)
                                ->default(VoluntarySavingsStatus::PendingDocuments->value),

                            Toggle::make('default_originals_received')
                                ->label('Marcar originales recibidos cuando la columna venga vacía')
                                ->helperText('Si la fila incluye "si" o "no" en originales_recibidos, se respeta el valor del archivo.')
                                ->default(false)
                                ->columnSpanFull(),

                            FileUpload::make('csv_file')
                                ->label('Archivo CSV')
                                ->required()
                                ->disk('local')
                                ->directory('imports/voluntary-savings')
                                ->rules(['extensions:csv,txt'])
                                ->maxSize(5120)
                                ->helperText('Tamaño máximo: 5 MB. Codificación UTF-8, separado por coma o punto y coma.')
                                ->columnSpanFull(),
                        ]),
                    ]),
            ]);
    }

    public function downloadTemplate(): StreamedResponse
    {
        return app(VoluntarySavingsBulkImportService::class)->generateTemplateCsv();
    }

    public function processImport(): void
    {
        $state = $this->form->getState();

        /** @var User $actor */
        $actor = auth()->user();
        $cycle = VoluntarySavingsCycle::findOrFail((int) $state['voluntary_savings_cycle_id']);
        $initialStatus = VoluntarySavingsStatus::from((string) $state['initial_status']);
        $defaultOriginals = (bool) ($state['default_originals_received'] ?? false);
        $csvRelPath = is_string($state['csv_file'] ?? null) ? $state['csv_file'] : null;

        if (! $csvRelPath) {
            Notification::make()
                ->title('Archivo requerido')
                ->body('Selecciona un archivo CSV antes de procesar.')
                ->danger()
                ->send();

            return;
        }

        $csvAbsPath = Storage::disk('local')->path($csvRelPath);

        try {
            $report = app(VoluntarySavingsBulkImportService::class)->importFromCsv(
                filePath: $csvAbsPath,
                cycle: $cycle,
                actor: $actor,
                initialStatus: $initialStatus,
                defaultOriginalsReceived: $defaultOriginals,
            );
        } catch (DomainException $e) {
            Notification::make()
                ->title('Error al procesar el archivo CSV')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        } finally {
            Storage::disk('local')->delete($csvRelPath);
        }

        $this->importReport = $report;
        $this->reportFilter = 'all';
        $this->form->fill([
            'voluntary_savings_cycle_id' => $cycle->id,
            'initial_status' => $initialStatus->value,
            'default_originals_received' => $defaultOriginals,
            'csv_file' => null,
        ]);

        Notification::make()
            ->title('Importación completada')
            ->body("Registrados: {$report['created_count']} • Omitidos: {$report['skipped_count']} • Con error: {$report['error_count']}")
            ->color($report['error_count'] > 0 ? 'warning' : 'success')
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')
                ->label('Descargar plantilla CSV')
                ->icon(Heroicon::DocumentArrowDown)
                ->color('gray')
                ->outlined()
                ->action(fn (): StreamedResponse => $this->downloadTemplate()),

            Action::make('back')
                ->label('Volver al listado')
                ->icon(Heroicon::ArrowLeft)
                ->color('gray')
                ->url(VoluntarySavingsEnrollmentResource::getUrl('index')),
        ];
    }
}
