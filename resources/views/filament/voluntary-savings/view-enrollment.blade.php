<x-filament-panels::page>
    @php
        /** @var \App\Models\VoluntarySavingsEnrollment $enrollment */
        $enrollment = $this->getRecord()->loadMissing(['cycle', 'user']);
        $status = $enrollment->status;
        $isRejected = $status === \App\Enums\VoluntarySavingsStatus::Rejected;
        $isApproved = $status === \App\Enums\VoluntarySavingsStatus::Approved;
        $isUnderReview = $status === \App\Enums\VoluntarySavingsStatus::UnderReview;
        $isPendingDocs = $status === \App\Enums\VoluntarySavingsStatus::PendingDocuments;
    @endphp

    <div class="space-y-6">
        {{-- Resumen de la inscripción --}}
        <x-filament::section
            icon="heroicon-o-banknotes"
            heading="Inscripción al ahorro voluntario"
        >
            <dl class="grid grid-cols-1 divide-y divide-gray-200 rounded-xl border border-gray-200 bg-gray-50/60 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x dark:divide-white/10 dark:border-white/10 dark:bg-white/5">
                <div class="p-3.5">
                    <dt class="text-xs font-medium text-gray-600 dark:text-gray-400">Trabajador</dt>
                    <dd class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">
                        {{ $enrollment->user?->full_name }}
                    </dd>
                </div>

                <div class="p-3.5">
                    <dt class="text-xs font-medium text-gray-600 dark:text-gray-400">Descuento quincenal</dt>
                    <dd class="mt-1 text-sm font-semibold tabular-nums text-gray-950 dark:text-white">
                        ${{ number_format((float) $enrollment->biweekly_amount, 2) }} M.N.
                    </dd>
                </div>

                <div class="p-3.5">
                    <dt class="text-xs font-medium text-gray-600 dark:text-gray-400">Beneficiario designado</dt>
                    <dd class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">
                        {{ $enrollment->beneficiary_name }}
                    </dd>
                    <dd class="text-xs text-gray-600 dark:text-gray-400">
                        {{ $enrollment->beneficiary_relationship->getLabel() }}
                    </dd>
                </div>

                <div class="p-3.5">
                    <dt class="text-xs font-medium text-gray-600 dark:text-gray-400">Estado actual</dt>
                    <dd class="mt-1.5 flex flex-wrap items-center gap-2">
                        <x-filament::badge :color="$status->getColor()">
                            {{ $status->getLabel() }}
                        </x-filament::badge>
                        @if($enrollment->originals_received_at)
                            <x-filament::badge color="success">
                                Originales en oficina
                            </x-filament::badge>
                        @endif
                    </dd>
                </div>
            </dl>

            {{-- Mensaje contextual accionable según el estado --}}
            <div class="mt-4">
                @if($isApproved && $enrollment->originals_received_at)
                    <div role="status" aria-live="polite" class="rounded-xl border border-success-200 bg-success-50/70 px-4 py-3 text-sm text-success-950 dark:border-success-500/30 dark:bg-success-950/30 dark:text-success-100">
                        <p class="font-semibold">Inscripción completada</p>
                        <p class="mt-0.5 text-xs text-success-800 dark:text-success-200">
                            Tus dos ejemplares fueron aprobados y los originales se recibieron en oficina el {{ $enrollment->originals_received_at->format('d/m/Y') }}.
                        </p>
                    </div>
                @elseif($isApproved)
                    <div role="status" aria-live="polite" class="rounded-xl border border-success-200 bg-success-50/70 px-4 py-3 text-sm text-success-950 dark:border-success-500/30 dark:bg-success-950/30 dark:text-success-100">
                        <p class="font-semibold">Ejemplares aprobados — falta entrega física</p>
                        <p class="mt-0.5 text-xs text-success-800 dark:text-success-200">
                            Siguiente paso: entrega los dos documentos originales firmados y con huella en la oficina sindical para concluir tu expediente.
                        </p>
                    </div>
                @elseif($isUnderReview)
                    <div role="status" aria-live="polite" class="rounded-xl border border-info-200 bg-info-50/70 px-4 py-3 text-sm text-info-950 dark:border-info-500/30 dark:bg-info-950/30 dark:text-info-100">
                        <p class="font-semibold">Tus dos ejemplares están en revisión</p>
                        <p class="mt-0.5 text-xs text-info-800 dark:text-info-200">
                            La directiva validará tus documentos. Recibirás una notificación en el portal y por correo electrónico cuando haya una respuesta.
                        </p>
                    </div>
                @elseif($isRejected)
                    <div role="alert" class="rounded-xl border border-danger-200 bg-danger-50/70 px-4 py-3 text-sm text-danger-950 dark:border-danger-500/30 dark:bg-danger-950/30 dark:text-danger-100">
                        <p class="font-semibold">Se requieren correcciones en tus documentos</p>
                        <p class="mt-0.5 text-xs text-danger-800 dark:text-danger-200">
                            Revisa el motivo indicado en el ejemplar rechazado, sube el archivo corregido y envíalo nuevamente a revisión.
                        </p>
                    </div>
                @elseif($isPendingDocs)
                    <div role="status" aria-live="polite" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-warning-300/80 bg-warning-50/70 px-4 py-3.5 text-warning-950 dark:border-warning-500/30 dark:bg-warning-950/30 dark:text-warning-100">
                        <div class="space-y-1 text-xs">
                            <p class="text-sm font-semibold">Cómo completar tu inscripción</p>
                            <ol class="list-inside list-decimal space-y-0.5 text-warning-900 dark:text-warning-200">
                                <li>Descarga el formato PDF e imprime <strong>dos copias</strong>.</li>
                                <li>Coloca tu firma y huella dactilar en ambas copias.</li>
                                <li>Escanea o sube cada ejemplar abajo y entrega después los originales en oficina.</li>
                            </ol>
                        </div>
                        <x-filament::button
                            tag="a"
                            :href="route('portal.voluntary-savings.format', ['enrollment' => $enrollment, 'download' => 1])"
                            target="_blank"
                            rel="noopener noreferrer"
                            icon="heroicon-m-arrow-down-tray"
                            size="sm"
                        >
                            Descargar formato PDF
                        </x-filament::button>
                    </div>
                @endif
            </div>
        </x-filament::section>

        {{-- Formulario de carga de ejemplares --}}
        <form wire:submit="saveUploadedDocuments" class="space-y-6">
            {{ $this->uploadForm }}

            @if(auth()->user()?->can('uploadDocuments', $enrollment))
                <div class="flex justify-end">
                    <x-filament::button
                        type="submit"
                        icon="heroicon-m-paper-airplane"
                        size="lg"
                        wire:loading.attr="disabled"
                        wire:target="saveUploadedDocuments"
                    >
                        <span wire:loading.remove wire:target="saveUploadedDocuments">
                            {{ $isRejected ? 'Reenviar ejemplares a revisión' : 'Guardar y enviar a revisión' }}
                        </span>
                        <span wire:loading wire:target="saveUploadedDocuments">
                            Enviando ejemplares...
                        </span>
                    </x-filament::button>
                </div>
            @endif
        </form>
    </div>
</x-filament-panels::page>
