<?php

namespace App\Actions;

use App\Models\VoluntarySavingsCycle;
use App\Models\VoluntarySavingsEnrollment;
use App\Support\DocumentThemePalette;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Barryvdh\DomPDF\PDF;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportVoluntarySavingsReport
{
    public function __construct(
        protected readonly DocumentThemePalette $documentThemePalette,
    ) {}

    /**
     * @param  Builder<VoluntarySavingsEnrollment>  $query
     */
    public function toPdf(Builder $query, ?VoluntarySavingsCycle $cycle = null): PDF
    {
        $enrollments = $this->resolveRows($query);
        $totalBiweekly = $enrollments->sum('biweekly_amount');

        return DomPdf::loadView('pdf.voluntary-savings-report', [
            'enrollments' => $enrollments,
            'cycle' => $cycle,
            'totalBiweekly' => $totalBiweekly,
            'generatedAt' => now()->locale('es')->translatedFormat('d \d\e F \d\e Y H:i'),
            'documentColors' => $this->documentThemePalette->resolve(),
            'logoSrc' => public_path('assets/images/logo.webp'),
        ])->setPaper('letter', 'landscape');
    }

    /**
     * @param  Builder<VoluntarySavingsEnrollment>  $query
     */
    public function toCsv(Builder $query, ?VoluntarySavingsCycle $cycle = null): StreamedResponse
    {
        $enrollments = $this->resolveRows($query);
        $filename = $cycle
            ? "relacion-ahorro-voluntario-{$cycle->fiscal_year}.csv"
            : 'relacion-ahorro-voluntario-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($enrollments): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM para compatibilidad directa con Excel
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'No.',
                'Ciclo',
                'Trabajador',
                'CURP',
                'Categoría',
                'Monto Quincenal (MXN)',
                'Beneficiario',
                'Parentesco',
                'Estatus',
                'Originales en Oficina',
                'Fecha Registro',
            ]);

            $index = 1;
            $totalAmount = 0;

            foreach ($enrollments as $enrollment) {
                /** @var VoluntarySavingsEnrollment $enrollment */
                $totalAmount += $enrollment->biweekly_amount;

                fputcsv($handle, [
                    $index++,
                    $enrollment->cycle?->fiscal_year ?? '',
                    $enrollment->user?->full_name ?? '',
                    $enrollment->user?->curp ?? '',
                    $enrollment->user?->category ?? '',
                    number_format((float) $enrollment->biweekly_amount, 2, '.', ''),
                    $enrollment->beneficiary_name,
                    $enrollment->beneficiary_relationship->getLabel() ?? '',
                    $enrollment->status->getLabel() ?? '',
                    $enrollment->originals_received_at ? 'Sí ('.$enrollment->originals_received_at->format('d/m/Y').')' : 'Pendiente',
                    $enrollment->created_at?->format('d/m/Y H:i') ?? '',
                ]);
            }

            fputcsv($handle, [
                '',
                '',
                'TOTAL PARTICIPANTES: '.$enrollments->count(),
                '',
                'TOTAL QUINCENAL:',
                number_format((float) $totalAmount, 2, '.', ''),
                '',
                '',
                '',
                '',
                '',
            ]);

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  Builder<VoluntarySavingsEnrollment>  $query
     * @return Collection<int, VoluntarySavingsEnrollment>
     */
    protected function resolveRows(Builder $query): Collection
    {
        return (clone $query)
            ->with(['user', 'cycle'])
            ->join('users', 'voluntary_savings_enrollments.user_id', '=', 'users.id')
            ->orderBy('users.name')
            ->orderBy('users.surnames')
            ->select('voluntary_savings_enrollments.*')
            ->get();
    }
}
