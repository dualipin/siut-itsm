@props([
    'items' => [],
    'variant' => 'landing',
])

@if (! empty($items))
    @php
        $isCompact = $variant === 'compact';
        $count = count($items);

        $columnsClass = $isCompact
            ? match (true) {
                $count === 1 => 'mx-auto max-w-lg',
                $count === 2 => 'columns-2 gap-3',
                default => 'columns-2 sm:columns-3 gap-3',
            }
            : match (true) {
                $count === 1 => 'mx-auto max-w-2xl',
                $count === 2 => 'columns-2 gap-4',
                $count === 3 => 'columns-2 sm:columns-3 gap-4',
                $count === 4 => 'columns-2 sm:columns-3 md:columns-4 gap-4',
                default => 'columns-2 sm:columns-3 md:columns-4 lg:columns-5 gap-4',
            };
    @endphp

    <section
        data-media-gallery
        aria-label="Galería multimedia de la publicación"
        class="{{ $isCompact ? 'border-t border-gray-200 pt-4 dark:border-white/10' : 'mb-12 rounded-3xl border border-gray-200 bg-gray-50/70 p-5 sm:p-8' }}"
    >
        @if ($isCompact)
            <div class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                <svg class="h-4 w-4 shrink-0 text-primary-600 dark:text-primary-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M1 5.25A2.25 2.25 0 0 1 3.25 3h13.5A2.25 2.25 0 0 1 19 5.25v9.5A2.25 2.25 0 0 1 16.75 17H3.25A2.25 2.25 0 0 1 1 14.75v-9.5Zm1.5 5.81v3.69c0 .414.336.75.75.75h13.5a.75.75 0 0 0 .75-.75v-2.69l-2.22-2.219a2.25 2.25 0 0 0-3.182 0l-1.44 1.44a.75.75 0 0 1-1.06 0l-1.97-1.97a2.25 2.25 0 0 0-3.182 0L2.5 11.06Zm10.75-4.31a1.25 1.25 0 1 0 0 2.5 1.25 1.25 0 0 0 0-2.5Z" clip-rule="evenodd" />
                </svg>
                <span>Galería multimedia ({{ $count }})</span>
            </div>
        @else
            <div class="mb-6 flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-gray-900/5 text-gray-800">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-900">Galería Multimedia</h2>
                    <p class="text-xs text-gray-600">
                        {{ $count }} {{ $count === 1 ? 'elemento multimedia' : 'elementos multimedia' }}
                    </p>
                </div>
            </div>
        @endif

        <div class="{{ $columnsClass }}">
            @foreach ($items as $index => $item)
                <article class="group relative break-inside-avoid {{ $isCompact ? 'mb-3' : 'mb-4' }} overflow-hidden rounded-2xl bg-gray-100 shadow-xs transition duration-300 hover:shadow-lg dark:bg-gray-900">
                    @if ($item['kind'] === 'image')
                        <button
                            type="button"
                            data-gallery-open
                            data-gallery-index="{{ $index }}"
                            aria-label="Ampliar imagen: {{ $item['file_name'] }}"
                            class="relative block w-full cursor-zoom-in overflow-hidden focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900 focus-visible:ring-inset"
                        >
                            <img
                                src="{{ $item['url'] }}"
                                alt="{{ $item['name'] ?: $item['file_name'] }}"
                                loading="lazy"
                                decoding="async"
                                class="block h-auto w-full transition duration-300 ease-out group-hover:scale-[1.03]"
                            />

                            <span
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-0 bg-black/0 transition-colors duration-200 group-hover:bg-black/25 group-focus-visible:bg-black/25"
                            ></span>

                            <span
                                aria-hidden="true"
                                class="pointer-events-none absolute bottom-3 right-3 flex h-8 w-8 items-center justify-center rounded-full bg-black/60 text-white opacity-0 shadow-sm backdrop-blur-xs transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                                </svg>
                            </span>
                        </button>
                    @else
                        <video
                            src="{{ $item['url'] }}#t=0.001"
                            controls
                            preload="metadata"
                            playsinline
                            class="block h-auto w-full bg-gray-950"
                        ></video>

                        <button
                            type="button"
                            data-gallery-open
                            data-gallery-index="{{ $index }}"
                            aria-label="Ampliar video: {{ $item['file_name'] }}"
                            title="Ampliar"
                            class="absolute top-2.5 right-2.5 flex h-8 w-8 items-center justify-center rounded-full bg-black/65 text-white opacity-90 backdrop-blur-xs transition hover:bg-black/85 sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                            </svg>
                        </button>
                    @endif
                </article>
            @endforeach
        </div>

        <script type="application/json" data-gallery-items>{!! json_encode(array_values($items), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>

        <dialog
            data-gallery-dialog
            aria-label="Visor de galería multimedia"
            class="m-auto w-[92vw] max-w-5xl overflow-hidden rounded-2xl border border-gray-200 bg-white p-0 shadow-2xl backdrop:bg-black/80 backdrop:backdrop-blur-xs dark:border-white/15 dark:bg-gray-900"
        >
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-3 sm:px-6 dark:border-white/10">
                <div class="flex min-w-0 items-center gap-2">
                    <span data-gallery-counter class="shrink-0 rounded-md bg-gray-900 px-2 py-0.5 text-xs font-semibold text-white tabular-nums dark:bg-white/15"></span>
                    <span data-gallery-kind class="shrink-0 rounded-md bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-white/10 dark:text-gray-300"></span>
                    <span data-gallery-filename class="truncate text-xs font-semibold text-gray-900 sm:text-sm dark:text-white"></span>
                    <span data-gallery-size class="hidden shrink-0 text-xs text-gray-500 sm:inline dark:text-gray-400"></span>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <a
                        data-gallery-download
                        href="#"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gray-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-gray-800 dark:bg-white/15 dark:hover:bg-white/25"
                    >
                        <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                        </svg>
                        <span>Descargar</span>
                    </a>

                    <button
                        type="button"
                        data-gallery-close
                        aria-label="Cerrar visor"
                        class="rounded-lg p-1.5 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <div class="relative flex min-h-[45vh] max-h-[78vh] items-center justify-center bg-gray-950 p-2 sm:p-4">
                <div data-gallery-stage class="flex items-center justify-center"></div>

                <button
                    type="button"
                    data-gallery-prev
                    aria-label="Elemento anterior"
                    class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/85 p-2 text-gray-900 shadow-md transition hover:bg-white"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                </button>

                <button
                    type="button"
                    data-gallery-next
                    aria-label="Elemento siguiente"
                    class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/85 p-2 text-gray-900 shadow-md transition hover:bg-white"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </button>
            </div>
        </dialog>
    </section>

    @once
        <script src="{{ asset('assets/js/components/post-media-gallery.js') }}" defer></script>
    @endonce
@endif
