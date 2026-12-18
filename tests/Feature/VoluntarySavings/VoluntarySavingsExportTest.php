<?php

use App\Actions\ExportVoluntarySavingsReport;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ListVoluntarySavingsEnrollments;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('exports voluntary savings report in pdf and utf8 csv with totals', function (): void {
    $cycle = VoluntarySavingsCycle::factory()->open()->create(['fiscal_year' => 2027]);
    $userA = User::factory()->create(['name' => 'Carlos', 'surnames' => 'López']);
    $userB = User::factory()->create(['name' => 'Elena', 'surnames' => 'Martínez']);

    VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $userA->id,
        'biweekly_amount' => 600,
        'status' => VoluntarySavingsStatus::Approved,
    ]);

    VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $userB->id,
        'biweekly_amount' => 400,
        'status' => VoluntarySavingsStatus::Approved,
    ]);

    $exporter = app(ExportVoluntarySavingsReport::class);
    $query = VoluntarySavingsEnrollment::query()->where('voluntary_savings_cycle_id', $cycle->id);

    $pdf = $exporter->toPdf($query, $cycle);
    expect($pdf->output())->toStartWith('%PDF');

    $csvResponse = $exporter->toCsv($query, $cycle);
    ob_start();
    $csvResponse->sendContent();
    $csvContent = (string) ob_get_clean();

    expect($csvContent)
        ->toStartWith("\xEF\xBB\xBF")
        ->toContain('Carlos López')
        ->toContain('Elena Martínez')
        ->toContain('1000.00');
});

it('shows export actions only to leaders and administrators', function (): void {
    $agremiado = User::factory()->create();
    $admin = User::factory()->admin()->create();

    actingAs($agremiado);
    Livewire::test(ListVoluntarySavingsEnrollments::class)
        ->assertActionHidden(TestAction::make('exportPdf')->table())
        ->assertActionHidden(TestAction::make('exportCsv')->table());

    actingAs($admin);
    Livewire::test(ListVoluntarySavingsEnrollments::class)
        ->assertActionVisible(TestAction::make('exportPdf')->table())
        ->assertActionVisible(TestAction::make('exportCsv')->table());
});
