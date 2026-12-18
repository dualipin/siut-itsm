<?php

use App\Enums\BeneficiaryRelationship;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\CreateVoluntarySavingsEnrollment;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\EditVoluntarySavingsEnrollment;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ListVoluntarySavingsEnrollments;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

it('allows an agremiado to enroll once in an open cycle', function (): void {
    $agremiado = User::factory()->create();
    $cycle = VoluntarySavingsCycle::factory()->open()->create([
        'fiscal_year' => 2027,
        'max_biweekly_amount' => 1000,
    ]);

    actingAs($agremiado);

    Livewire::test(CreateVoluntarySavingsEnrollment::class)
        ->fillForm([
            'biweekly_amount' => 1000,
            'beneficiary_name' => 'María Elena López',
            'beneficiary_relationship' => BeneficiaryRelationship::Conyuge->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $agremiado->id,
        'biweekly_amount' => 1000,
        'beneficiary_name' => 'María Elena López',
        'beneficiary_relationship' => BeneficiaryRelationship::Conyuge->value,
        'status' => VoluntarySavingsStatus::PendingDocuments->value,
    ]);

    Livewire::test(CreateVoluntarySavingsEnrollment::class)->assertForbidden();
});

it('forbids enrollment when there is no open cycle', function (): void {
    $agremiado = User::factory()->create();
    VoluntarySavingsCycle::factory()->create(['is_open' => false]);

    actingAs($agremiado);

    Livewire::test(CreateVoluntarySavingsEnrollment::class)->assertForbidden();
});

it('validates biweekly amount bounds and required beneficiary fields', function (): void {
    $agremiado = User::factory()->create();
    VoluntarySavingsCycle::factory()->open()->create([
        'min_biweekly_amount' => 1,
        'max_biweekly_amount' => 1000,
    ]);

    actingAs($agremiado);

    Livewire::test(CreateVoluntarySavingsEnrollment::class)
        ->fillForm([
            'biweekly_amount' => 1500,
            'beneficiary_name' => '',
            'beneficiary_relationship' => null,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'biweekly_amount' => 'max',
            'beneficiary_name' => 'required',
            'beneficiary_relationship' => 'required',
        ]);
});

it('allows owner to edit only while pending documents and without uploaded files', function (): void {
    $agremiado = User::factory()->create();
    $cycle = VoluntarySavingsCycle::factory()->open()->create();
    $enrollment = VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $agremiado->id,
        'biweekly_amount' => 500,
        'status' => VoluntarySavingsStatus::PendingDocuments,
    ]);

    actingAs($agremiado);

    Livewire::test(EditVoluntarySavingsEnrollment::class, ['record' => $enrollment->id])
        ->fillForm([
            'biweekly_amount' => 800,
            'beneficiary_name' => 'Pedro Gómez',
            'beneficiary_relationship' => BeneficiaryRelationship::Hijo->value,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'id' => $enrollment->id,
        'biweekly_amount' => 800,
        'beneficiary_name' => 'Pedro Gómez',
    ]);

    $enrollment->update(['status' => VoluntarySavingsStatus::UnderReview]);

    Livewire::test(EditVoluntarySavingsEnrollment::class, ['record' => $enrollment->id])
        ->assertForbidden();
});

it('scopes enrollment list to own records for agremiados and all records for admins', function (): void {
    $cycle = VoluntarySavingsCycle::factory()->open()->create();
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $ownEnrollment = VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $owner->id,
    ]);
    $otherEnrollment = VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $other->id,
    ]);

    actingAs($owner);
    Livewire::test(ListVoluntarySavingsEnrollments::class)
        ->assertCanSeeTableRecords([$ownEnrollment])
        ->assertCanNotSeeTableRecords([$otherEnrollment]);

    actingAs($admin);
    Livewire::test(ListVoluntarySavingsEnrollments::class)
        ->assertCanSeeTableRecords([$ownEnrollment, $otherEnrollment]);
});
