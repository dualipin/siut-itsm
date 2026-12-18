<?php

namespace App\Filament\Resources\VoluntarySavingsEnrollments\Pages;

use App\Enums\BeneficiaryRelationship;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

class CreateManualVoluntarySavingsEnrollment extends Page
{
    protected static string $resource = VoluntarySavingsEnrollmentResource::class;

    protected static ?string $title = 'Registro Manual de Ahorro Voluntario';

    protected static ?string $breadcrumb = 'Registro manual';

    protected string $view = 'filament.voluntary-savings.create-manual';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, VoluntarySavingsCycle|null> */
    protected array $cycleCache = [];

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('createManual', VoluntarySavingsEnrollment::class) ?? false;
    }

    public function mount(): void
    {
        $defaultCycleId = VoluntarySavingsCycle::activeCycle()?->id
            ?? VoluntarySavingsCycle::query()->orderByDesc('fiscal_year')->value('id');

        $this->form->fill([
            'voluntary_savings_cycle_id' => $defaultCycleId,
            'initial_status' => VoluntarySavingsStatus::PendingDocuments->value,
            'originals_received' => false,
            'notify_user' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Datos del Trabajador y Ahorro')
                    ->description('Registra manualmente la inscripción de un trabajador en cualquier ciclo anual.')
                    ->icon(Heroicon::UserPlus)
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('voluntary_savings_cycle_id')
                                ->label('Ciclo anual')
                                ->options(fn (): array => VoluntarySavingsCycle::query()
                                    ->orderByDesc('fiscal_year')
                                    ->get()
                                    ->mapWithKeys(fn (VoluntarySavingsCycle $cycle): array => [
                                        $cycle->id => "Ciclo {$cycle->fiscal_year}".($cycle->is_open ? ' (Abierto)' : ' (Cerrado)'),
                                    ])
                                    ->all())
                                ->required()
                                ->native(false)
                                ->live()
                                ->afterStateUpdated(fn (Set $set) => $set('user_id', null)),

                            Select::make('user_id')
                                ->label('Trabajador')
                                ->placeholder('Busca por nombre, apellidos, CURP o correo')
                                ->noSearchResultsMessage('No hay trabajadores activos disponibles sin inscripción en este ciclo.')
                                ->loadingMessage('Buscando trabajadores...')
                                ->required()
                                ->searchable()
                                ->getSearchResultsUsing(function (string $search, Get $get): array {
                                    $cycleId = (int) $get('voluntary_savings_cycle_id');

                                    $enrolledIds = $cycleId > 0
                                        ? VoluntarySavingsEnrollment::query()
                                            ->where('voluntary_savings_cycle_id', $cycleId)
                                            ->pluck('user_id')
                                        : collect();

                                    return User::query()
                                        ->where('is_active', true)
                                        ->when($enrolledIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $enrolledIds))
                                        ->where(function ($q) use ($search): void {
                                            $q->where('name', 'like', "%{$search}%")
                                                ->orWhere('surnames', 'like', "%{$search}%")
                                                ->orWhere('curp', 'like', "%{$search}%")
                                                ->orWhere('email', 'like', "%{$search}%");
                                        })
                                        ->orderBy('name')
                                        ->limit(30)
                                        ->get()
                                        ->mapWithKeys(fn (User $user): array => [
                                            $user->id => "{$user->full_name}".($user->curp ? " ({$user->curp})" : ''),
                                        ])
                                        ->all();
                                })
                                ->getOptionLabelUsing(function (mixed $value): ?string {
                                    $user = User::find($value);

                                    return $user ? "{$user->full_name}".($user->curp ? " ({$user->curp})" : '') : null;
                                }),

                            TextInput::make('biweekly_amount')
                                ->label('Monto quincenal a ahorrar (MXN)')
                                ->numeric()
                                ->integer()
                                ->prefix('$')
                                ->suffix('.00 M.N.')
                                ->required()
                                ->minValue(fn (Get $get): int => $this->resolveSelectedCycle($get)?->min_biweekly_amount ?? 1)
                                ->maxValue(fn (Get $get): int => $this->resolveSelectedCycle($get)?->max_biweekly_amount ?? 1000)
                                ->helperText(function (Get $get): string {
                                    $cycle = $this->resolveSelectedCycle($get);
                                    $min = $cycle?->min_biweekly_amount ?? 1;
                                    $max = $cycle?->max_biweekly_amount ?? 1000;

                                    return "Entero sin centavos entre \${$min} y \${$max} MXN.";
                                }),

                            Select::make('beneficiary_relationship')
                                ->label('Parentesco del beneficiario')
                                ->options(BeneficiaryRelationship::class)
                                ->required()
                                ->native(false),

                            TextInput::make('beneficiary_name')
                                ->label('Nombre completo del beneficiario')
                                ->required()
                                ->maxLength(255)
                                ->columnSpanFull(),
                        ]),
                    ]),

                Section::make('Estado Inicial y Entrega Física')
                    ->icon(Heroicon::CheckBadge)
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('initial_status')
                                ->label('Estado inicial de la inscripción')
                                ->options([
                                    VoluntarySavingsStatus::PendingDocuments->value => 'Pendiente de documentos',
                                    VoluntarySavingsStatus::Approved->value => 'Aprobado',
                                ])
                                ->helperText('Elige Pendiente si el trabajador o la directiva subirán los ejemplares después; elige Aprobado si ya fueron validados.')
                                ->required()
                                ->native(false)
                                ->default(VoluntarySavingsStatus::PendingDocuments->value),

                            Toggle::make('originals_received')
                                ->label('Originales recibidos en oficina')
                                ->helperText('Marca esta opción si el trabajador ya entregó los dos formatos originales firmados.')
                                ->default(false),

                            Toggle::make('notify_user')
                                ->label('Notificar aprobación al trabajador')
                                ->helperText('Envía aviso en el portal y correo electrónico. Solo aplica cuando el estado inicial es Aprobado.')
                                ->default(false)
                                ->columnSpanFull(),
                        ]),
                    ]),

                Section::make('Ejemplares Firmados (Opcional)')
                    ->description('Puedes adjuntar o escanear los 2 ejemplares ahora, o dejarlos pendientes para después.')
                    ->icon(Heroicon::DocumentArrowUp)
                    ->collapsible()
                    ->schema([
                        FileUpload::make('copy_1_file')
                            ->label('Ejemplar 1 (Firmado y con huella)')
                            ->disk('local')
                            ->directory('imports/voluntary-savings-manual')
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(15360)
                            ->extraAttributes(['data-savings-manual-copy-1' => 'true'])
                            ->columnSpanFull(),

                        View::make('filament.transparency-records.document-scanner')
                            ->viewData([
                                'targetSelector' => '[data-savings-manual-copy-1]',
                                'triggerLabel' => 'Escanear Ejemplar 1',
                                'defaultFilenamePrefix' => 'ejemplar_1-manual',
                            ])
                            ->columnSpanFull(),

                        FileUpload::make('copy_2_file')
                            ->label('Ejemplar 2 (Firmado y con huella)')
                            ->disk('local')
                            ->directory('imports/voluntary-savings-manual')
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(15360)
                            ->extraAttributes(['data-savings-manual-copy-2' => 'true'])
                            ->columnSpanFull(),

                        View::make('filament.transparency-records.document-scanner')
                            ->viewData([
                                'targetSelector' => '[data-savings-manual-copy-2]',
                                'triggerLabel' => 'Escanear Ejemplar 2',
                                'defaultFilenamePrefix' => 'ejemplar_2-manual',
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function submit(bool $createAnother = false): void
    {
        $state = $this->form->getState();

        /** @var User $actor */
        $actor = auth()->user();
        $cycle = VoluntarySavingsCycle::findOrFail((int) $state['voluntary_savings_cycle_id']);
        $targetUser = User::findOrFail((int) $state['user_id']);
        $relationship = $state['beneficiary_relationship'] instanceof BeneficiaryRelationship
            ? $state['beneficiary_relationship']
            : BeneficiaryRelationship::from((string) $state['beneficiary_relationship']);
        $initialStatus = VoluntarySavingsStatus::from((string) $state['initial_status']);

        $copy1RelPath = is_string($state['copy_1_file'] ?? null) ? $state['copy_1_file'] : null;
        $copy2RelPath = is_string($state['copy_2_file'] ?? null) ? $state['copy_2_file'] : null;
        $copy1AbsPath = $copy1RelPath ? Storage::disk('local')->path($copy1RelPath) : null;
        $copy2AbsPath = $copy2RelPath ? Storage::disk('local')->path($copy2RelPath) : null;

        try {
            $enrollment = app(VoluntarySavingsService::class)->createManualEnrollment(
                actor: $actor,
                targetUser: $targetUser,
                cycle: $cycle,
                biweeklyAmount: (int) $state['biweekly_amount'],
                beneficiaryName: (string) $state['beneficiary_name'],
                relationship: $relationship,
                initialStatus: $initialStatus,
                originalsReceived: (bool) ($state['originals_received'] ?? false),
                copy1AbsolutePath: $copy1AbsPath,
                copy2AbsolutePath: $copy2AbsPath,
                notifyUser: (bool) ($state['notify_user'] ?? false),
            );
        } catch (DomainException $e) {
            Notification::make()
                ->title('No fue posible registrar al trabajador')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        } finally {
            if ($copy1RelPath) {
                Storage::disk('local')->delete($copy1RelPath);
            }
            if ($copy2RelPath) {
                Storage::disk('local')->delete($copy2RelPath);
            }
        }

        Notification::make()
            ->title('Registro manual guardado')
            ->body("Se registró a {$targetUser->full_name} en el ejercicio {$cycle->fiscal_year}.")
            ->success()
            ->send();

        if ($createAnother) {
            $this->form->fill([
                'voluntary_savings_cycle_id' => $cycle->id,
                'initial_status' => $initialStatus->value,
                'originals_received' => (bool) ($state['originals_received'] ?? false),
                'notify_user' => false,
            ]);

            return;
        }

        $this->redirect(VoluntarySavingsEnrollmentResource::getUrl('view', ['record' => $enrollment]));
    }

    protected function resolveSelectedCycle(Get $get): ?VoluntarySavingsCycle
    {
        $cycleId = (int) $get('voluntary_savings_cycle_id');

        if ($cycleId > 0) {
            if (! array_key_exists($cycleId, $this->cycleCache)) {
                $this->cycleCache[$cycleId] = VoluntarySavingsCycle::find($cycleId);
            }

            return $this->cycleCache[$cycleId];
        }

        if (! array_key_exists(0, $this->cycleCache)) {
            $this->cycleCache[0] = VoluntarySavingsCycle::activeCycle();
        }

        return $this->cycleCache[0];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Volver al listado')
                ->icon(Heroicon::ArrowLeft)
                ->color('gray')
                ->url(VoluntarySavingsEnrollmentResource::getUrl('index')),
        ];
    }
}
