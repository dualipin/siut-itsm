<?php

use App\Filament\Resources\VoluntarySavingsCycles\Pages\CreateVoluntarySavingsCycle;
use App\Filament\Resources\VoluntarySavingsCycles\Pages\EditVoluntarySavingsCycle;
use App\Filament\Resources\VoluntarySavingsCycles\Pages\ListVoluntarySavingsCycles;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

it('allows administrators to list and create annual voluntary savings cycles', function (): void {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    Livewire::test(ListVoluntarySavingsCycles::class)
        ->assertOk();

    Livewire::test(CreateVoluntarySavingsCycle::class)
        ->fillForm([
            'fiscal_year' => 2027,
            'document_date' => '2026-12-10',
            'min_biweekly_amount' => 1,
            'max_biweekly_amount' => 1000,
            'is_open' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    assertDatabaseHas(VoluntarySavingsCycle::class, [
        'fiscal_year' => 2027,
        'max_biweekly_amount' => 1000,
        'is_open' => true,
        'created_by' => $admin->id,
    ]);
});

it('allows administrators to edit an existing cycle', function (): void {
    $admin = User::factory()->admin()->create();
    $cycle = VoluntarySavingsCycle::factory()->create([
        'fiscal_year' => 2027,
        'is_open' => false,
    ]);

    actingAs($admin);

    Livewire::test(EditVoluntarySavingsCycle::class, ['record' => $cycle->id])
        ->fillForm([
            'is_open' => true,
            'max_biweekly_amount' => 1200,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseHas(VoluntarySavingsCycle::class, [
        'id' => $cycle->id,
        'is_open' => true,
        'max_biweekly_amount' => 1200,
    ]);
});

it('forbids agremiados from accessing cycle management pages', function (): void {
    $agremiado = User::factory()->create();
    $cycle = VoluntarySavingsCycle::factory()->create();

    actingAs($agremiado);

    Livewire::test(ListVoluntarySavingsCycles::class)->assertForbidden();
    Livewire::test(CreateVoluntarySavingsCycle::class)->assertForbidden();
    Livewire::test(EditVoluntarySavingsCycle::class, ['record' => $cycle->id])->assertForbidden();
});
