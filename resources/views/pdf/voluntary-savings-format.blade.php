@extends('document.layout')

@section('title', 'Ahorro Voluntario ' . $cycle->fiscal_year . ' - ' . $user->full_name)

@section('content')
<style>
    .savings-page {
        font-family: Arial, sans-serif;
        font-size: 10.5pt;
        color: #000000;
        line-height: 1.4;
    }

    .savings-fecha {
        text-align: right;
        margin-bottom: 10px;
        font-size: 10.5pt;
    }

    .savings-asunto {
        text-align: right;
        margin-bottom: 18px;
        font-size: 10.5pt;
    }

    .savings-destinatario {
        margin-bottom: 14px;
        font-size: 10pt;
    }

    .savings-destinatario p {
        margin: 0;
        font-weight: bold;
        text-transform: uppercase;
        line-height: 1.3;
    }

    .savings-atencion {
        margin: 14px 0 22px 0;
        padding-left: 16%;
        font-size: 10pt;
    }

    .savings-atencion p {
        margin: 0;
        font-weight: bold;
        text-transform: uppercase;
        line-height: 1.3;
    }

    .savings-body {
        text-align: justify;
        margin-bottom: 18px;
        font-size: 10.5pt;
        line-height: 1.55;
    }

    .savings-underline {
        font-weight: bold;
        text-decoration: underline;
    }

    .savings-signature-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 24px;
        margin-bottom: 24px;
    }

    .savings-signature-table td {
        vertical-align: bottom;
    }

    .savings-sign-col {
        width: 66%;
        text-align: center;
        padding-right: 20px;
    }

    .savings-fingerprint-col {
        width: 34%;
        text-align: center;
    }

    .savings-atentamente {
        font-weight: bold;
        font-size: 10pt;
        margin-bottom: 48px;
    }

    .savings-worker-name {
        font-weight: bold;
        font-size: 9.5pt;
        text-transform: uppercase;
        margin-bottom: 3px;
    }

    .savings-sign-line {
        border-top: 1px solid #000000;
        width: 82%;
        margin: 0 auto 4px auto;
    }

    .savings-sign-label {
        font-weight: bold;
        font-size: 9.5pt;
    }

    .savings-fingerprint-box {
        width: 105px;
        height: 112px;
        border: 1px solid #333333;
        margin: 0 auto 6px auto;
    }

    .savings-fingerprint-label {
        font-size: 8pt;
        font-weight: bold;
        line-height: 1.2;
    }

    .savings-ccp {
        margin-top: 18px;
        font-size: 8.5pt;
        line-height: 1.35;
    }

    .savings-ccp p {
        margin: 2px 0;
    }
</style>

<div class="savings-page">
    <p class="savings-fecha">
        Macuspana, Tabasco a {{ $documentDateLong }}.
    </p>

    <p class="savings-asunto">
        <strong>ASUNTO:</strong> El que se indica.
    </p>

    <div class="savings-destinatario">
        <p>{{ $cycle->director_name }}</p>
        <p>{{ $cycle->director_title }}</p>
        <p>P R E S E N T E:</p>
    </div>

    <div class="savings-atencion">
        <p>AT'N: {{ $cycle->attention_name }}</p>
        <p style="padding-left: 44px;">{{ $cycle->attention_title }}</p>
    </div>

    <p class="savings-body">
        Por medio del presente, tengo a bien solicitarle se me descuente de mi nómina quincenal la cantidad de
        <span class="savings-underline">${{ $amountFormatted }}</span>
        <span class="savings-underline">{{ $amountInWords }}</span>.
        Por concepto de participación de Ahorro voluntario en la caja de Ahorro del Sindicato Único de Trabajadores del Instituto Tecnológico Superior de Macuspana, el cual dará inicio a partir de la {{ $cycle->start_fortnight_label }}, concluyendo en la {{ $cycle->end_fortnight_label }} {{ $cycle->fiscal_year }}, como descuento último por este concepto.
    </p>

    <p class="savings-body">
        En caso de fallecimiento, establezco que el beneficiario de mis aportaciones y utilidades será:
        <span class="savings-underline">{{ mb_strtoupper($enrollment->beneficiary_name) }}</span>
        con quien mantengo el siguiente parentesco
        <span class="savings-underline">{{ mb_strtoupper($enrollment->beneficiary_relationship->getLabel() ?? '') }}</span>,
        quien de ser necesario deberá presentar identificación oficial.
    </p>

    <table class="savings-signature-table">
        <tr>
            <td class="savings-sign-col">
                <div class="savings-atentamente">ATENTAMENTE</div>
                <div class="savings-worker-name">{{ $user->full_name }}</div>
                <div class="savings-sign-line"></div>
                <div class="savings-sign-label">NOMBRE Y FIRMA</div>
            </td>
            <td class="savings-fingerprint-col">
                <div class="savings-fingerprint-box"></div>
                <div class="savings-fingerprint-label">
                    HUELLA DACTILAR<br>DEL TRABAJADOR
                </div>
            </td>
        </tr>
    </table>

    <div class="savings-ccp">
        <p>C.C.P. Sindicato Único de Trabajadores del Instituto Tecnológico Superior de Macuspana.</p>
        <p>{{ $cycle->ccp_personnel_text }}</p>
        <p>C.C.P. Expediente/Archivo.</p>
    </div>
</div>
@endsection
