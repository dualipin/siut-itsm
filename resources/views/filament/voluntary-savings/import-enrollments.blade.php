<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section
            icon="heroicon-o-document-text"
            heading="Formato del archivo CSV"
            description="Las filas válidas se registran de inmediato; los trabajadores ya inscritos en el ciclo se omiten sin sobrescribir y las filas con error se detallan al finalizar."
        >
            <div class="grid grid-cols-1 gap-4 text-xs text-gray-700 sm:grid-cols-2 dark:text-gray-300">
                <div>
                    <p class="font-semibold text-gray-950 dark:text-white">Columnas obligatorias</p>
                    <ul class="mt-1.5 list-inside list-disc space-y-1">
                        <li><code class="font-mono text-gray-900 dark:text-gray-100">curp_o_correo</code>: CURP o correo registrado en el padrón.</li>
                        <li><code class="font-mono text-gray-900 dark:text-gray-100">monto_quincenal</code>: número entero sin centavos ni signos.</li>
                        <li><code class="font-mono text-gray-900 dark:text-gray-100">beneficiario</code>: nombre completo.</li>
                        <li><code class="font-mono text-gray-900 dark:text-gray-100">parentesco</code>: Cónyuge, Concubino(a), Hijo(a), Padre, Madre, Hermano(a), Abuelo(a), Nieto(a), Tío(a) o Sobrino(a).</li>
                    </ul>
                </div>
                <div>
                    <p class="font-semibold text-gray-950 dark:text-white">Columna opcional</p>
                    <ul class="mt-1.5 list-inside list-disc space-y-1">
                        <li><code class="font-mono text-gray-900 dark:text-gray-100">originales_recibidos</code>: escribe <code class="font-mono">si</code> o <code class="font-mono">no</code>. Si queda vacía, se usará la opción predeterminada del formulario.</li>
                    </ul>
                </div>
            </div>
        </x-filament::section>

        <form wire:submit="processImport" class="space-y-6">
            {{ $this->form }}

            <div class="flex justify-end">
                <x-filament::button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="processImport"
                    icon="heroicon-m-arrow-up-tray"
                >
                    <span wire:loading.remove wire:target="processImport">Procesar archivo CSV</span>
                    <span wire:loading wire:target="processImport">Procesando archivo...</span>
                </x-filament::button>
            </div>
        </form>

        @if($importReport !== null)
            @php
                $allRows = $importReport['rows'] ?? [];
                $filteredRows = $reportFilter === 'all'
                    ? $allRows
                    : array_values(array_filter($allRows, static fn (array $r): bool => ($r['status'] ?? '') === $reportFilter));
                $visibleRows = array_slice($filteredRows, 0, 100);
                $isTruncated = count($filteredRows) > 100;
            @endphp

            <div role="status" aria-live="polite">
                <x-filament::section
                    icon="heroicon-o-clipboard-document-list"
                    heading="Resultado de la importación"
                    description="Revisa el detalle por fila. Los trabajadores omitidos o con error pueden corregirse en un nuevo CSV o registrarse manualmente."
                >
                    <dl class="mb-5 grid grid-cols-2 divide-y divide-gray-200 rounded-xl border border-gray-200 bg-gray-50/60 sm:grid-cols-4 sm:divide-x sm:divide-y-0 dark:divide-white/10 dark:border-white/10 dark:bg-white/5">
                        <div class="p-3.5">
                            <dt class="text-xs font-medium text-gray-600 dark:text-gray-400">Filas procesadas</dt>
                            <dd class="mt-1 text-xl font-bold tabular-nums text-gray-950 dark:text-white">{{ $importReport['total_rows'] }}</dd>
                        </div>
                        <div class="bg-success-50/50 p-3.5 dark:bg-success-950/20">
                            <dt class="text-xs font-medium text-success-700 dark:text-success-300">Registrados</dt>
                            <dd class="mt-1 text-xl font-bold tabular-nums text-success-800 dark:text-success-200">{{ $importReport['created_count'] }}</dd>
                        </div>
                        <div class="bg-warning-50/50 p-3.5 dark:bg-warning-950/20">
                            <dt class="text-xs font-medium text-warning-700 dark:text-warning-300">Omitidos</dt>
                            <dd class="mt-1 text-xl font-bold tabular-nums text-warning-800 dark:text-warning-200">{{ $importReport['skipped_count'] }}</dd>
                        </div>
                        <div class="bg-danger-50/50 p-3.5 dark:bg-danger-950/20">
                            <dt class="text-xs font-medium text-danger-700 dark:text-danger-300">Con error</dt>
                            <dd class="mt-1 text-xl font-bold tabular-nums text-danger-800 dark:text-danger-200">{{ $importReport['error_count'] }}</dd>
                        </div>
                    </dl>

                    @if(count($allRows) > 0)
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filtrar filas del reporte">
                                @foreach([
                                    'all' => 'Todos (' . count($allRows) . ')',
                                    'error' => 'Con error (' . $importReport['error_count'] . ')',
                                    'skipped' => 'Omitidos (' . $importReport['skipped_count'] . ')',
                                    'created' => 'Registrados (' . $importReport['created_count'] . ')',
                                ] as $filterKey => $filterLabel)
                                    <button
                                        type="button"
                                        wire:click="$set('reportFilter', '{{ $filterKey }}')"
                                        class="rounded-lg border px-2.5 py-1 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 {{ $reportFilter === $filterKey ? 'border-primary-500 bg-primary-50 text-primary-700 dark:bg-primary-950/40 dark:text-primary-300' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-300' }}"
                                    >
                                        {{ $filterLabel }}
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                            <table class="min-w-full divide-y divide-gray-200 text-left text-xs dark:divide-white/10">
                                <caption class="sr-only">Detalle por fila de la importación CSV</caption>
                                <thead class="bg-gray-50 dark:bg-white/5">
                                    <tr>
                                        <th scope="col" class="px-3 py-2.5 font-semibold text-gray-700 dark:text-gray-200">Fila</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold text-gray-700 dark:text-gray-200">CURP / Correo</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold text-gray-700 dark:text-gray-200">Trabajador</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold text-gray-700 dark:text-gray-200">Resultado</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold text-gray-700 dark:text-gray-200">Detalle</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 bg-white dark:divide-white/5 dark:bg-gray-900">
                                    @forelse($visibleRows as $row)
                                        <tr>
                                            <td class="px-3 py-2 font-mono tabular-nums text-gray-600 dark:text-gray-400">{{ $row['row_number'] }}</td>
                                            <td class="px-3 py-2 font-mono text-gray-900 dark:text-gray-100">{{ $row['identifier'] }}</td>
                                            <td class="px-3 py-2 font-medium text-gray-900 dark:text-gray-100">{{ $row['worker_name'] }}</td>
                                            <td class="px-3 py-2">
                                                @if($row['status'] === 'created')
                                                    <x-filament::badge color="success" size="sm">Registrado</x-filament::badge>
                                                @elseif($row['status'] === 'skipped')
                                                    <x-filament::badge color="warning" size="sm">Omitido</x-filament::badge>
                                                @else
                                                    <x-filament::badge color="danger" size="sm">Error</x-filament::badge>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $row['message'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">
                                                No hay filas en esta categoría.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if($isTruncated)
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                Mostrando las primeras 100 filas de {{ count($filteredRows) }} en esta vista. Usa los filtros superiores para revisar errores u omitidos.
                            </p>
                        @endif
                    @endif

                    <div class="mt-4 flex justify-end">
                        <x-filament::button
                            tag="a"
                            :href="\App\Filament\Resources\VoluntarySavingsEnrollments\VoluntarySavingsEnrollmentResource::getUrl('index')"
                            color="gray"
                            size="sm"
                            icon="heroicon-m-arrow-right"
                            icon-position="after"
                            outlined
                        >
                            Ver inscripciones del ciclo
                        </x-filament::button>
                    </div>
                </x-filament::section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
