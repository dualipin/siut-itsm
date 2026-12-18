<?php

use App\Enums\DocumentStatus;
use App\Enums\VoluntarySavingsDocumentSlot;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ReviewVoluntarySavingsDocuments;
use App\Mail\VoluntarySavingsStatusMail;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('generates and streams the official voluntary savings format pdf only for owner or admin', function (): void {
    $cycle = VoluntarySavingsCycle::factory()->open()->create([
        'fiscal_year' => 2027,
        'document_date' => '2026-12-15',
    ]);
    $owner = User::factory()->create(['name' => 'Juan', 'surnames' => 'Pérez Gómez']);
    $other = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $enrollment = VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $owner->id,
        'biweekly_amount' => 1000,
        'beneficiary_name' => 'Ana Pérez',
    ]);

    get(route('portal.voluntary-savings.format', $enrollment))->assertRedirect();

    actingAs($other);
    get(route('portal.voluntary-savings.format', $enrollment))->assertForbidden();

    actingAs($owner);
    get(route('portal.voluntary-savings.format', $enrollment))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    actingAs($admin);
    get(route('portal.voluntary-savings.format', $enrollment))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('transitions to under review when both signed copies are uploaded and sends notifications on approval or rejection', function (): void {
    Storage::fake('local');
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create(['email' => 'trabajador@example.com']);
    $cycle = VoluntarySavingsCycle::factory()->open()->create(['fiscal_year' => 2027]);

    $enrollment = VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $owner->id,
        'status' => VoluntarySavingsStatus::PendingDocuments,
    ]);

    $pdf1 = UploadedFile::fake()->create('ejemplar-1.pdf', 100, 'application/pdf');
    $pdf2 = UploadedFile::fake()->create('ejemplar-2.pdf', 100, 'application/pdf');

    $enrollment->addMedia($pdf1)->toMediaCollection(VoluntarySavingsDocumentSlot::Copy1->getCollectionName());
    $enrollment->addMedia($pdf2)->toMediaCollection(VoluntarySavingsDocumentSlot::Copy2->getCollectionName());

    $service = app(VoluntarySavingsService::class);
    $synced = $service->syncUploadedDocuments($enrollment, $owner);

    expect($synced->status)->toBe(VoluntarySavingsStatus::UnderReview)
        ->and($synced->copy_1_status)->toBe(DocumentStatus::Pending)
        ->and($synced->copy_2_status)->toBe(DocumentStatus::Pending);

    // Probar acceso al endpoint privado de documentos
    $other = User::factory()->create();
    actingAs($other);
    get(route('portal.voluntary-savings.documents.show', [
        'enrollment' => $synced,
        'slot' => VoluntarySavingsDocumentSlot::Copy1->value,
    ]))->assertForbidden();

    actingAs($owner);
    get(route('portal.voluntary-savings.documents.show', [
        'enrollment' => $synced,
        'slot' => VoluntarySavingsDocumentSlot::Copy1->value,
    ]))->assertOk();

    // Rechazar Ejemplar 1 desde ReviewVoluntarySavingsDocuments
    actingAs($admin);
    Livewire::test(ReviewVoluntarySavingsDocuments::class, ['record' => $synced->id])
        ->callAction('rejectSlot', [
            'reason' => 'Falta huella dactilar legible.',
        ], [
            'slot' => VoluntarySavingsDocumentSlot::Copy1->value,
        ])
        ->assertHasNoActionErrors();

    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'id' => $synced->id,
        'status' => VoluntarySavingsStatus::Rejected->value,
        'copy_1_status' => DocumentStatus::Invalid->value,
        'copy_1_rejection_reason' => 'Falta huella dactilar legible.',
    ]);

    Mail::assertQueued(VoluntarySavingsStatusMail::class);

    // Reemplazar Ejemplar 1 y volver a sincronizar -> regresa a En revisión
    $this->travel(2)->seconds();
    $replacement = UploadedFile::fake()->create('ejemplar-1-corregido.pdf', 120, 'application/pdf');
    $synced->addMedia($replacement)->toMediaCollection(VoluntarySavingsDocumentSlot::Copy1->getCollectionName());
    $resubmitted = $service->syncUploadedDocuments($synced, $owner);

    expect($resubmitted->status)->toBe(VoluntarySavingsStatus::UnderReview)
        ->and($resubmitted->copy_1_status)->toBe(DocumentStatus::Pending)
        ->and($resubmitted->copy_1_rejection_reason)->toBeNull();

    // Aprobar ambos ejemplares
    Livewire::test(ReviewVoluntarySavingsDocuments::class, ['record' => $resubmitted->id])
        ->callAction('approveAll')
        ->assertHasNoActionErrors();

    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'id' => $resubmitted->id,
        'status' => VoluntarySavingsStatus::Approved->value,
        'copy_1_status' => DocumentStatus::Valid->value,
        'copy_2_status' => DocumentStatus::Valid->value,
        'approved_by' => $admin->id,
    ]);

    // Marcar originales recibidos en oficina
    $withOriginals = $service->setOriginalsReceived($resubmitted->fresh(), $admin, true);
    expect($withOriginals->originals_received_at)->not->toBeNull()
        ->and($withOriginals->originals_received_by)->toBe($admin->id);
});
