<?php

use App\Http\Controllers\DeployWebhookController;
use App\Http\Controllers\LoanApplicationController;
use App\Http\Controllers\LoanSimulatorController;
use App\Http\Controllers\MessageAttachmentController;
use App\Http\Controllers\PublicPetitionController;
use App\Http\Controllers\TransparencyRecordMediaController;
use App\Http\Controllers\UserBulkImportController;
use App\Http\Controllers\UserDocumentController;
use App\Http\Controllers\VoluntarySavingsDocumentController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Middleware\ShareErrorsFromSession;

require __DIR__.'/landing.php';

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/portal/messages/attachments/{media}', [MessageAttachmentController::class, 'download'])
        ->name('portal.messages.attachment.download');

    Route::get('/portal/users/{user}/documents/{type}', [UserDocumentController::class, 'show'])
        ->name('portal.users.documents.show');

    Route::post('/portal/users/import/chunk', [UserBulkImportController::class, 'storeChunk'])
        ->name('portal.users.import.chunk');

    Route::post('/portal/users/import/process', [UserBulkImportController::class, 'processBatch'])
        ->name('portal.users.import.process');

    Route::delete('/portal/users/import/{batchId}', [UserBulkImportController::class, 'cleanup'])
        ->where('batchId', '[a-zA-Z0-9_-]+')
        ->name('portal.users.import.cleanup');

    Route::get('/portal/transparency-records/{record}/documents/{media}', [TransparencyRecordMediaController::class, 'show'])
        ->name('portal.transparency.documents.show');

    // Módulo de Préstamos - Solicitud y Documentos
    Route::post('/api/prestamos', [LoanApplicationController::class, 'store'])
        ->name('loans.store');

    Route::post('/api/prestamos/evidencias', [LoanApplicationController::class, 'uploadEvidence'])
        ->name('loans.evidences.upload');

    Route::post('/api/prestamos/{loan}/firmar', [LoanApplicationController::class, 'sign'])
        ->name('loans.sign');

    Route::post('/api/prestamos/{loan}/enviar', [LoanApplicationController::class, 'submit'])
        ->name('loans.submit');

    Route::get('/portal/prestamos/{loan}/documentos/{document}', [LoanApplicationController::class, 'downloadDocument'])
        ->name('loans.documents.download');

    Route::get('/portal/prestamos/{loan}/evidencias/{evidence}', [LoanApplicationController::class, 'downloadEvidence'])
        ->name('loans.evidences.download');

    Route::get('/portal/ahorro-voluntario/{enrollment}/formato', [VoluntarySavingsDocumentController::class, 'downloadFormat'])
        ->name('portal.voluntary-savings.format');

    Route::get('/portal/ahorro-voluntario/{enrollment}/documentos/{slot}', [VoluntarySavingsDocumentController::class, 'showCopy'])
        ->name('portal.voluntary-savings.documents.show');
});

Route::post('/api/petitions/{annualPetition}/submit', [PublicPetitionController::class, 'store'])
    ->name('public.petitions.store');

Route::get('/petitions/voucher/{annual_petition}/{curp}', [PublicPetitionController::class, 'downloadVoucher'])
    ->where('annual_petition', '[0-9]{4}')
    ->where('curp', '[A-Za-z0-9]{18}')
    ->name('public.petitions.voucher');

Route::get('/pliegos-anuales/convocatorias/{media}', [PublicPetitionController::class, 'downloadConvocationAttachment'])
    ->name('public.petitions.convocation.download');

Route::post('/api/simulador-prestamo/simulate', [LoanSimulatorController::class, 'simulate'])
    ->name('public.simulator.simulate');

Route::get('/api/simulador-prestamo/download/{token}', [LoanSimulatorController::class, 'download'])
    ->name('public.simulator.download');

/**
 * Ruta para servir archivos de almacenamiento público (/storage/...) en servidores
 * compartidos (como Neubox / cPanel) donde no se pueden crear enlaces simbólicos físicos.
 * Si en el servidor web existe un enlace simbólico físico (Apache/Nginx), el servidor web
 * despacha el archivo directamente sin ejecutar PHP.
 */
Route::get('/storage/{path}', function (Request $request, string $path) {
    $cleanPath = ltrim(str_replace("\0", '', $path), '/\\');

    if ($cleanPath === '' || str_contains($cleanPath, '..')) {
        abort(404);
    }

    $disk = Storage::disk('public');
    $root = realpath($disk->path(''));

    if ($root === false) {
        abort(404);
    }

    $fullPath = realpath($disk->path($cleanPath));

    if ($fullPath === false || ! is_file($fullPath) || ! str_starts_with($fullPath, $root.DIRECTORY_SEPARATOR)) {
        abort(404);
    }

    $headers = [
        'Cache-Control' => 'public, max-age=86400, must-revalidate',
        'X-Content-Type-Options' => 'nosniff',
    ];

    $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    if (in_array($extension, ['svg', 'svgz'], true)) {
        $headers['Content-Security-Policy'] = 'sandbox';
    }

    $response = response()->file($fullPath, $headers);
    $response->setAutoEtag();
    $response->setAutoLastModified();
    $response->isNotModified($request);

    return $response;
})->where('path', '.*')
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ])
    ->name('public.storage');

Route::middleware(['web', 'auth'])->get('/portal/maintenance/clear', function () {
    if (! auth()->user()?->isAdmin()) {
        abort(403);
    }

    Artisan::call('optimize:clear');

    return redirect('/portal')->with('status', 'Caché optimizada limpiada correctamente.');
})->name('portal.maintenance.clear');

Route::post('/api/deploy-webhook', DeployWebhookController::class)
    ->name('deploy.webhook');

Route::fallback(function (Request $request) {
    if ($request->expectsJson() || $request->is('api/*') || $request->hasHeader('X-Livewire')) {
        return response()->json([
            'message' => 'Recurso no encontrado.',
        ], 404);
    }

    return response()->view('errors.404-landing', [], 404);
});
