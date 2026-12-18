@extends('document.layout')

@section('title', 'Relación de Ahorro Voluntario')

@section('content')
<style>
    .report-title {
        font-size: 13pt;
        font-weight: bold;
        color: {{ $documentColors['primary'] ?? '#611232' }};
        margin-bottom: 4px;
        text-transform: uppercase;
    }

    .report-meta {
        font-size: 8.5pt;
        color: #4b5563;
        margin-bottom: 12px;
    }

    .report-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 8.5pt;
    }

    .report-table th,
    .report-table td {
        border: 1px solid #d1d5db;
        padding: 5px 6px;
        text-align: left;
        vertical-align: middle;
    }

    .report-table th {
        background-color: {{ $documentColors['primary'] ?? '#611232' }};
        color: #ffffff;
        font-weight: bold;
        text-transform: uppercase;
        font-size: 7.5pt;
    }

    .report-table tr:nth-child(even) td {
        background-color: #f9fafb;
    }

    .text-right {
        text-align: right !important;
    }

    .text-center {
        text-align: center !important;
    }

    .report-summary {
        margin-top: 12px;
        font-size: 9.5pt;
        font-weight: bold;
        text-align: right;
    }
</style>

<div class="report-title">
    Relación de Trabajadores — Caja de Ahorro Voluntario
    @if($cycle)
        (Ejercicio {{ $cycle->fiscal_year }})
    @endif
</div>
<div class="report-meta">
    Generado el {{ $generatedAt }} • Total de registros: {{ $enrollments->count() }}
</div>

<table class="report-table">
    <thead>
        <tr>
            <th class="text-center" style="width: 4%;">No.</th>
            <th class="text-center" style="width: 6%;">Ciclo</th>
            <th style="width: 22%;">Trabajador</th>
            <th style="width: 14%;">CURP</th>
            <th class="text-right" style="width: 11%;">Monto Quincenal</th>
            <th style="width: 18%;">Beneficiario</th>
            <th style="width: 10%;">Parentesco</th>
            <th class="text-center" style="width: 8%;">Estatus</th>
            <th class="text-center" style="width: 7%;">Originales</th>
        </tr>
    </thead>
    <tbody>
        @forelse($enrollments as $index => $enrollment)
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td class="text-center">{{ $enrollment->cycle?->fiscal_year }}</td>
                <td>{{ $enrollment->user?->full_name }}</td>
                <td style="font-family: monospace; font-size: 7.5pt;">{{ $enrollment->user?->curp ?? '—' }}</td>
                <td class="text-right">${{ number_format((float) $enrollment->biweekly_amount, 2) }}</td>
                <td>{{ $enrollment->beneficiary_name }}</td>
                <td>{{ $enrollment->beneficiary_relationship->getLabel() }}</td>
                <td class="text-center">{{ $enrollment->status->getLabel() }}</td>
                <td class="text-center">{{ $enrollment->originals_received_at ? 'Sí' : 'No' }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="9" class="text-center">No hay registros de ahorro voluntario para los filtros seleccionados.</td>
            </tr>
        @endforelse
    </tbody>
</table>

<div class="report-summary">
    Total de ahorradores: {{ $enrollments->count() }} &nbsp;|&nbsp;
    Suma quincenal comprometida: ${{ number_format((float) $totalBiweekly, 2) }} M.N.
</div>
@endsection
