<div
    x-data="{
        activeSlot: @entangle('activeSlot'),
    }"
    class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12"
>
    {{-- COLUMNA IZQUIERDA: Selector de ejemplares y datos de la inscripción --}}
    <div class="space-y-5 lg:col-span-4">
        <div class="overflow-hidden rounded-xl border border-gray-200/80 bg-white dark:border-white/10 dark:bg-gray-900">
            <div class="flex items-center justify-between gap-2.5 border-b border-gray-200/80 bg-gray-50/75 px-4 py-3 dark:border-white/10 dark:bg-white/[0.02]">
                <div class="min-w-0 flex-1">
                    <h3 class="truncate text-sm font-semibold text-gray-950 dark:text-white">Ejemplares firmados</h3>
                    <p class="truncate text-xs text-gray-500 dark:text-gray-400">Ciclo {{ $enrollment->cycle?->fiscal_year }}</p>
                </div>
                <x-filament::badge :color="$validCount === $totalSlots ? 'success' : 'warning'" size="sm">
                    <span class="tabular-nums">{{ $validCount }}/{{ $totalSlots }}</span> aprobados
                </x-filament::badge>
            </div>

            <nav class="divide-y divide-gray-100 dark:divide-white/5" role="tablist" aria-label="Ejemplares">
                @foreach($slotsData as $key => $slot)
                    <button
                        type="button"
                        id="slot-tab-{{ $key }}"
                        role="tab"
                        @click="activeSlot = '{{ $key }}'"
                        :aria-selected="activeSlot === '{{ $key }}' ? 'true' : 'false'"
                        :aria-current="activeSlot === '{{ $key }}' ? 'true' : 'false'"
                        aria-controls="slot-panel-{{ $key }}"
                        class="group flex w-full items-start gap-3 p-3.5 px-4 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500"
                        :class="activeSlot === '{{ $key }}'
                            ? 'bg-primary-50/70 text-primary-950 dark:bg-primary-950/35 dark:text-primary-100'
                            : 'text-gray-700 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/5'"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold">{{ $slot['shortLabel'] }}</span>
                                <x-filament::badge :color="$slot['statusColor']" size="sm">
                                    {{ $slot['statusLabel'] }}
                                </x-filament::badge>
                            </div>
                            <div class="mt-1 truncate font-mono text-[11px] text-gray-500 dark:text-gray-400">
                                {{ $slot['fileName'] ?? 'Sin archivo cargado' }}
                            </div>
                        </div>
                    </button>
                @endforeach
            </nav>
        </div>

        {{-- Datos del trabajador y ahorro --}}
        <div class="overflow-hidden rounded-xl border border-gray-200/80 bg-white dark:border-white/10 dark:bg-gray-900">
            <div class="border-b border-gray-200/80 bg-gray-50/75 px-4 py-3 dark:border-white/10 dark:bg-white/[0.02]">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Datos de la inscripción</h3>
            </div>
            <dl class="divide-y divide-gray-100 px-4 text-xs dark:divide-white/5">
                <div class="flex justify-between gap-3 py-2.5">
                    <dt class="text-gray-500 dark:text-gray-400">Trabajador</dt>
                    <dd class="text-right font-semibold text-gray-950 dark:text-white">{{ $enrollment->user?->full_name }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2.5">
                    <dt class="text-gray-500 dark:text-gray-400">CURP</dt>
                    <dd class="font-mono text-gray-900 dark:text-gray-200">{{ $enrollment->user?->curp ?? 'Sin CURP' }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2.5">
                    <dt class="text-gray-500 dark:text-gray-400">Descuento quincenal</dt>
                    <dd class="font-semibold tabular-nums text-gray-950 dark:text-white">${{ number_format((float) $enrollment->biweekly_amount, 2) }} M.N.</dd>
                </div>
                <div class="flex justify-between gap-3 py-2.5">
                    <dt class="text-gray-500 dark:text-gray-400">Beneficiario</dt>
                    <dd class="text-right font-medium text-gray-950 dark:text-white">{{ $enrollment->beneficiary_name }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2.5">
                    <dt class="text-gray-500 dark:text-gray-400">Parentesco</dt>
                    <dd class="font-medium text-gray-950 dark:text-white">{{ $enrollment->beneficiary_relationship->getLabel() }}</dd>
                </div>
                <div class="flex justify-between gap-3 py-2.5">
                    <dt class="text-gray-500 dark:text-gray-400">Originales en oficina</dt>
                    <dd>
                        <x-filament::badge :color="$enrollment->originals_received_at ? 'success' : 'gray'" size="sm">
                            {{ $enrollment->originals_received_at ? 'Recibidos' : 'Pendientes' }}
                        </x-filament::badge>
                    </dd>
                </div>
            </dl>
        </div>
    </div>

    {{-- COLUMNA DERECHA: Visor documental y acciones --}}
    <div class="lg:col-span-8">
        @foreach($slotsData as $key => $slot)
            <template x-if="activeSlot === '{{ $key }}'">
                <div
                    id="slot-panel-{{ $key }}"
                    role="tabpanel"
                    aria-labelledby="slot-tab-{{ $key }}"
                    class="overflow-hidden rounded-xl border border-gray-200/80 bg-white dark:border-white/10 dark:bg-gray-900"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200/80 bg-gray-50/75 px-4 py-3 dark:border-white/10 dark:bg-white/[0.02]">
                        <div class="min-w-0 flex-1">
                            <h3 class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $slot['label'] }}</h3>
                            <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $slot['fileName'] ?? 'Sin archivo cargado' }}</p>
                        </div>

                        @if($slot['documentUrl'])
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-filament::button
                                        tag="a"
                                        :href="$slot['documentUrl']"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        color="gray"
                                        size="sm"
                                        icon="heroicon-m-arrow-top-right-on-square"
                                        outlined
                                    >
                                        Abrir en pestaña nueva
                                    </x-filament::button>
                                    <x-filament::button
                                        tag="a"
                                        :href="$slot['downloadUrl']"
                                        color="gray"
                                        size="sm"
                                        icon="heroicon-m-arrow-down-tray"
                                        outlined
                                    >
                                        Descargar
                                    </x-filament::button>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 border-t border-gray-200 pt-2 sm:border-t-0 sm:border-l sm:pt-0 sm:pl-3 dark:border-white/10">
                                    @if($slot['status'] !== \App\Enums\DocumentStatus::Valid)
                                        <x-filament::button
                                            type="button"
                                            wire:click="approveActiveSlot"
                                            wire:loading.attr="disabled"
                                            wire:target="approveActiveSlot"
                                            color="success"
                                            size="sm"
                                            icon="heroicon-m-check-circle"
                                        >
                                            Aprobar ejemplar
                                        </x-filament::button>
                                    @endif
                                    <x-filament::button
                                        type="button"
                                        wire:click="mountAction('rejectSlot', { slot: '{{ $key }}' })"
                                        color="danger"
                                        size="sm"
                                        icon="heroicon-m-x-circle"
                                        outlined
                                    >
                                        Rechazar ejemplar
                                    </x-filament::button>
                                </div>
                            </div>
                        @endif
                    </div>

                    @if($slot['rejectionReason'])
                        <div role="alert" class="border-b border-danger-200 bg-danger-50 px-4 py-2.5 text-xs text-danger-800 dark:border-danger-500/30 dark:bg-danger-950/30 dark:text-danger-200">
                            <strong>Motivo de rechazo:</strong> {{ $slot['rejectionReason'] }}
                        </div>
                    @endif

                    <div class="p-4">
                        @if($slot['documentUrl'])
                            @if($slot['isPdf'])
                                <iframe
                                    src="{{ $slot['documentUrl'] }}"
                                    loading="lazy"
                                    class="h-[55vh] min-h-[340px] w-full rounded-lg border border-gray-200 lg:h-[680px] dark:border-white/10"
                                    title="{{ $slot['label'] }}"
                                ></iframe>
                            @else
                                <div class="flex justify-center rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-gray-950">
                                    <img
                                        src="{{ $slot['documentUrl'] }}"
                                        alt="{{ $slot['label'] }}"
                                        loading="lazy"
                                        decoding="async"
                                        class="max-h-[60vh] w-auto rounded object-contain lg:max-h-[680px]"
                                    />
                                </div>
                            @endif
                        @else
                            <div class="flex h-64 flex-col items-center justify-center rounded-lg border border-dashed border-gray-300 px-4 text-center dark:border-white/15">
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                                    El trabajador aún no ha subido el {{ $slot['shortLabel'] }}.
                                </p>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Cuando lo cargue desde su portal, aparecerá aquí para su revisión.
                                </p>
                            </div>
                        @endif
                    </div>
                </div>
            </template>
        @endforeach
    </div>
</div>
