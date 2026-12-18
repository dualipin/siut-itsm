<?php

use App\Enums\BeneficiaryRelationship;
use App\Enums\DocumentStatus;
use App\Enums\VoluntarySavingsDocumentSlot;
use App\Enums\VoluntarySavingsStatus;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\CreateManualVoluntarySavingsEnrollment;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ImportVoluntarySavingsEnrollments;
use App\Filament\Resources\VoluntarySavingsEnrollments\Pages\ListVoluntarySavingsEnrollments;
use App\Mail\VoluntarySavingsStatusMail;
use App\Models\User;
use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use App\Services\VoluntarySavingsBulkImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

it('restricts manual creation and bulk import pages to leaders and administrators', function (): void {
    $agremiado = User::factory()->create();
    $admin = User::factory()->admin()->create();

    actingAs($agremiado);
    Livewire::test(CreateManualVoluntarySavingsEnrollment::class)->assertForbidden();
    Livewire::test(ImportVoluntarySavingsEnrollments::class)->assertForbidden();
    Livewire::test(ListVoluntarySavingsEnrollments::class)
        ->assertActionHidden('createManual')
        ->assertActionHidden('importBulk');

    actingAs($admin);
    Livewire::test(CreateManualVoluntarySavingsEnrollment::class)->assertOk();
    Livewire::test(ImportVoluntarySavingsEnrollments::class)->assertOk();
    Livewire::test(ListVoluntarySavingsEnrollments::class)
        ->assertActionVisible('createManual')
        ->assertActionVisible('importBulk');
});

it('allows admin to manually enroll a worker even on a closed cycle with optional files and approval', function (): void {
    Storage::fake('local');
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create(['email' => 'obrero@example.com']);
    $cycle = VoluntarySavingsCycle::factory()->create([
        'fiscal_year' => 2027,
        'is_open' => false,
        'min_biweekly_amount' => 1,
        'max_biweekly_amount' => 1000,
    ]);

    actingAs($admin);

    $file1 = UploadedFile::fake()->create('copia1.pdf', 80, 'application/pdf');
    $file2 = UploadedFile::fake()->create('copia2.pdf', 80, 'application/pdf');

    Livewire::test(CreateManualVoluntarySavingsEnrollment::class)
        ->fillForm([
            'voluntary_savings_cycle_id' => $cycle->id,
            'user_id' => $worker->id,
            'biweekly_amount' => 950,
            'beneficiary_name' => 'Laura Méndez',
            'beneficiary_relationship' => BeneficiaryRelationship::Conyuge->value,
            'initial_status' => VoluntarySavingsStatus::Approved->value,
            'originals_received' => true,
            'notify_user' => true,
            'copy_1_file' => $file1,
            'copy_2_file' => $file2,
        ])
        ->call('submit')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $enrollment = VoluntarySavingsEnrollment::query()
        ->where('voluntary_savings_cycle_id', $cycle->id)
        ->where('user_id', $worker->id)
        ->firstOrFail();

    expect($enrollment->status)->toBe(VoluntarySavingsStatus::Approved)
        ->and($enrollment->biweekly_amount)->toBe(950)
        ->and($enrollment->originals_received_at)->not->toBeNull()
        ->and($enrollment->originals_received_by)->toBe($admin->id)
        ->and($enrollment->copy_1_status)->toBe(DocumentStatus::Valid)
        ->and($enrollment->copy_2_status)->toBe(DocumentStatus::Valid)
        ->and($enrollment->getCopyMedia(VoluntarySavingsDocumentSlot::Copy1))->not->toBeNull()
        ->and($enrollment->getCopyMedia(VoluntarySavingsDocumentSlot::Copy2))->not->toBeNull();

    Mail::assertQueued(VoluntarySavingsStatusMail::class);
});

it('prevents duplicate manual enrollment in the same cycle and validates bounds', function (): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create();
    $cycle = VoluntarySavingsCycle::factory()->open()->create([
        'min_biweekly_amount' => 10,
        'max_biweekly_amount' => 1000,
    ]);

    VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $worker->id,
    ]);

    actingAs($admin);

    Livewire::test(CreateManualVoluntarySavingsEnrollment::class)
        ->fillForm([
            'voluntary_savings_cycle_id' => $cycle->id,
            'user_id' => $worker->id,
            'biweekly_amount' => 1500,
            'beneficiary_name' => 'Beneficiario Test',
            'beneficiary_relationship' => BeneficiaryRelationship::Padre->value,
            'initial_status' => VoluntarySavingsStatus::PendingDocuments->value,
        ])
        ->call('submit')
        ->assertHasFormErrors(['biweekly_amount' => 'max']);

    Livewire::test(CreateManualVoluntarySavingsEnrollment::class)
        ->fillForm([
            'voluntary_savings_cycle_id' => $cycle->id,
            'user_id' => $worker->id,
            'biweekly_amount' => 500,
            'beneficiary_name' => 'Beneficiario Test',
            'beneficiary_relationship' => BeneficiaryRelationship::Padre->value,
            'initial_status' => VoluntarySavingsStatus::PendingDocuments->value,
        ])
        ->call('submit')
        ->assertNoRedirect();

    expect(VoluntarySavingsEnrollment::where('user_id', $worker->id)->count())->toBe(1);
});

it('downloads a utf8 csv template for bulk import', function (): void {
    $response = app(VoluntarySavingsBulkImportService::class)->generateTemplateCsv();

    ob_start();
    $response->sendContent();
    $content = (string) ob_get_clean();

    expect($content)
        ->toStartWith("\xEF\xBB\xBF")
        ->toContain('curp_o_correo,monto_quincenal,beneficiario,parentesco,originales_recibidos');
});

it('performs partial bulk csv import with curp, email, semicolon delimiter, duplicates and row errors', function (): void {
    Storage::fake('local');
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $cycle = VoluntarySavingsCycle::factory()->create([
        'fiscal_year' => 2027,
        'is_open' => false,
        'min_biweekly_amount' => 1,
        'max_biweekly_amount' => 1000,
    ]);

    $workerCurp = User::factory()->create(['curp' => 'ABCD900101HDFRRL01']);
    $workerEmail = User::factory()->create(['email' => 'maria@itsm.edu.mx']);
    $workerAlready = User::factory()->create(['curp' => 'EXISTE010101HDFR01']);
    $workerBadAmount = User::factory()->create(['email' => 'monto@itsm.edu.mx']);
    $workerBadRel = User::factory()->create(['email' => 'parentesco@itsm.edu.mx']);

    VoluntarySavingsEnrollment::factory()->create([
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $workerAlready->id,
        'biweekly_amount' => 300,
    ]);

    $csvRows = implode("\n", [
        'curp_o_correo;monto_quincenal;beneficiario;parentesco;originales_recibidos',
        'abcd900101hdfrrl01;1000;Sofía Ruiz;Esposa;si',
        'MARIA@ITSM.EDU.MX;750;Luis Gómez;Hijo(a);',
        'EXISTE010101HDFR01;500;Otro Nombre;Padre;no',
        'abcd900101hdfrrl01;400;Duplicado En Csv;Madre;no',
        'NOEXISTE000000XX00;500;Sin Usuario;Padre;no',
        'monto@itsm.edu.mx;1500;Excede Maximo;Hijo;no',
        'parentesco@itsm.edu.mx;500;Parentesco Malo;Primo;no',
    ]);

    $csvPath = Storage::disk('local')->path('imports/voluntary-savings/test-bulk.csv');
    if (! is_dir(dirname($csvPath))) {
        mkdir(dirname($csvPath), 0777, true);
    }
    file_put_contents($csvPath, "\xEF\xBB\xBF".$csvRows);

    $report = app(VoluntarySavingsBulkImportService::class)->importFromCsv(
        filePath: $csvPath,
        cycle: $cycle,
        actor: $admin,
        initialStatus: VoluntarySavingsStatus::Approved,
        defaultOriginalsReceived: false,
    );

    expect($report['total_rows'])->toBe(7)
        ->and($report['created_count'])->toBe(2)
        ->and($report['skipped_count'])->toBe(2)
        ->and($report['error_count'])->toBe(3);

    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $workerCurp->id,
        'biweekly_amount' => 1000,
        'beneficiary_relationship' => BeneficiaryRelationship::Conyuge->value,
        'status' => VoluntarySavingsStatus::Approved->value,
    ]);

    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $workerEmail->id,
        'biweekly_amount' => 750,
        'beneficiary_relationship' => BeneficiaryRelationship::Hijo->value,
        'originals_received_at' => null,
    ]);

    // No se debe haber sobrescrito el existente
    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $workerAlready->id,
        'biweekly_amount' => 300,
    ]);

    Mail::assertNothingQueued();
});

it('processes csv upload through the ImportVoluntarySavingsEnrollments filament page', function (): void {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create(['curp' => 'TEST880101HDFRRL09']);
    $cycle = VoluntarySavingsCycle::factory()->open()->create(['fiscal_year' => 2027]);

    $csvContent = "curp_o_correo,monto_quincenal,beneficiario,parentesco,originales_recibidos\n"
        ."TEST880101HDFRRL09,600,Ana Torres,Madre,si\n";

    $uploadedCsv = UploadedFile::fake()->createWithContent('ahorradores.csv', $csvContent);

    actingAs($admin);

    Livewire::test(ImportVoluntarySavingsEnrollments::class)
        ->fillForm([
            'voluntary_savings_cycle_id' => $cycle->id,
            'initial_status' => VoluntarySavingsStatus::PendingDocuments->value,
            'default_originals_received' => false,
            'csv_file' => $uploadedCsv,
        ])
        ->call('processImport')
        ->assertHasNoFormErrors()
        ->assertSet('importReport.created_count', 1)
        ->assertSet('importReport.error_count', 0);

    assertDatabaseHas(VoluntarySavingsEnrollment::class, [
        'voluntary_savings_cycle_id' => $cycle->id,
        'user_id' => $worker->id,
        'biweekly_amount' => 600,
        'beneficiary_name' => 'Ana Torres',
        'status' => VoluntarySavingsStatus::PendingDocuments->value,
    ]);
});
