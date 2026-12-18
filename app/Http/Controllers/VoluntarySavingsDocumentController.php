<?php

namespace App\Http\Controllers;

use App\Actions\GenerateVoluntarySavingsPdf;
use App\Enums\VoluntarySavingsDocumentSlot;
use App\Models\VoluntarySavingsEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VoluntarySavingsDocumentController extends Controller
{
    public function downloadFormat(
        Request $request,
        VoluntarySavingsEnrollment $enrollment,
        GenerateVoluntarySavingsPdf $generator,
    ): Response {
        Gate::authorize('downloadFormat', $enrollment);

        $pdf = $generator->execute($enrollment);
        $fiscalYear = $enrollment->cycle?->fiscal_year ?? now()->year;
        $filename = "formato-ahorro-voluntario-{$fiscalYear}-{$enrollment->id}.pdf";

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    public function showCopy(
        Request $request,
        VoluntarySavingsEnrollment $enrollment,
        string $slot,
    ): StreamedResponse {
        Gate::authorize('view', $enrollment);

        $documentSlot = VoluntarySavingsDocumentSlot::tryFrom($slot);

        abort_unless($documentSlot !== null, 404, 'Ejemplar no válido.');

        $media = $enrollment->getCopyMedia($documentSlot);

        abort_unless($media !== null, 404, 'El ejemplar solicitado aún no ha sido cargado.');

        if ($request->boolean('download')) {
            return $media->toResponse($request);
        }

        return $media->toInlineResponse($request);
    }
}
