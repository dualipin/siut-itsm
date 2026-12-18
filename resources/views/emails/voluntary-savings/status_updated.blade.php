<x-mail::message>
# Actualización de tu Caja de Ahorro Voluntario ({{ $enrollment->cycle?->fiscal_year }})

Hola **{{ $enrollment->user?->full_name }}**,

@if($enrollment->status === \App\Enums\VoluntarySavingsStatus::Approved)
Tus **dos ejemplares firmados** para la Caja de Ahorro Voluntario del ejercicio **{{ $enrollment->cycle?->fiscal_year }}** (ahorro quincenal de **${{ number_format($enrollment->biweekly_amount) }}.00 M.N.**) han sido **aprobados**.

**Siguiente paso obligatorio:** recuerda entregar ambos documentos originales firmados y con huella dactilar en la oficina sindical para concluir tu expediente físico.
@elseif($enrollment->status === \App\Enums\VoluntarySavingsStatus::Rejected)
Se detectaron observaciones en los documentos que subiste para la Caja de Ahorro Voluntario del ejercicio **{{ $enrollment->cycle?->fiscal_year }}**. Por favor revisa el motivo y vuelve a subir el ejemplar observado desde el portal:

@if($enrollment->copy_1_status === \App\Enums\DocumentStatus::Invalid && filled($enrollment->copy_1_rejection_reason))
- **Ejemplar 1:** {{ $enrollment->copy_1_rejection_reason }}
@endif
@if($enrollment->copy_2_status === \App\Enums\DocumentStatus::Invalid && filled($enrollment->copy_2_rejection_reason))
- **Ejemplar 2:** {{ $enrollment->copy_2_rejection_reason }}
@endif
@else
El estado actual de tu inscripción es: **{{ $enrollment->status->getLabel() }}**.
@endif

<x-mail::button :url="url('/portal/voluntary-savings-enrollments/' . $enrollment->id)">
Ver mi trámite en el portal
</x-mail::button>

Atentamente,<br>
{{ config('app.name') }}
</x-mail::message>
