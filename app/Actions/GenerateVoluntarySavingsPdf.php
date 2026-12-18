<?php

namespace App\Actions;

use App\Models\VoluntarySavingsEnrollment;
use App\Support\DocumentThemePalette;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Barryvdh\DomPDF\PDF;

class GenerateVoluntarySavingsPdf
{
    public function __construct(
        protected readonly DocumentThemePalette $documentThemePalette,
    ) {}

    public function execute(VoluntarySavingsEnrollment $enrollment): PDF
    {
        $enrollment->loadMissing(['cycle', 'user']);

        $cycle = $enrollment->cycle;
        $user = $enrollment->user;

        $amountFormatted = number_format((float) $enrollment->biweekly_amount, 2);
        $amountInWords = NumberToWords::toCurrency($enrollment->biweekly_amount);

        return DomPdf::loadView('pdf.voluntary-savings-format', [
            'enrollment' => $enrollment,
            'cycle' => $cycle,
            'user' => $user,
            'amountFormatted' => $amountFormatted,
            'amountInWords' => $amountInWords,
            'documentDateLong' => $cycle->formattedDocumentDate(),
            'documentColors' => $this->documentThemePalette->resolve(),
            'logoSrc' => public_path('assets/images/logo.webp'),
        ])->setPaper('letter', 'portrait');
    }
}
