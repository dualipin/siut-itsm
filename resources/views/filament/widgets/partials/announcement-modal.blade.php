@use('App\Services\PostAttachmentGalleryService')
@use('Illuminate\Support\Str')

@if (! $post)
    <p class="text-sm text-gray-500">
        Este comunicado ya no está disponible o su vigencia ha finalizado.
    </p>
@else
    @php
        $partitionedAttachments = isset($galleryItems, $documentAttachments)
            ? ['gallery' => $galleryItems, 'documents' => $documentAttachments]
            : app(PostAttachmentGalleryService::class)->partitionForPost($post);

        $galleryItems = $partitionedAttachments['gallery'];
        $documentAttachments = $partitionedAttachments['documents'];

        $rawContent = trim((string) ($post->content ?? ''));
        $hasHtmlMarkup = (bool) preg_match('/<[a-z][\s\S]*>/i', $rawContent);
        $renderedContent = $hasHtmlMarkup
            ? Str::sanitizeHtml($rawContent)
            : collect(preg_split("/\r\n\r\n|\n\n|\r\r/", $rawContent) ?: [])
                ->filter(fn (string $paragraph): bool => trim($paragraph) !== '')
                ->map(fn (string $paragraph): string => '<p>' . nl2br(e(trim($paragraph))) . '</p>')
                ->implode('');
    @endphp

    <div class="space-y-5">
        <div class="fi-prose max-w-none text-sm leading-relaxed">
            {!! $renderedContent !!}
        </div>

        @if (! empty($galleryItems))
            <div
                x-data="{ activeImage: null }"
                x-on:keydown.escape.window="if (activeImage !== null) { $event.stopPropagation(); activeImage = null; }"
                class="border-t border-gray-200 pt-4 dark:border-white/10"
            >
                <div class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                    <x-filament::icon icon="heroicon-m-photo" class="h-4 w-4 text-primary-600 dark:text-primary-400" />
                    <span>Galería multimedia ({{ count($galleryItems) }})</span>
                </div>

                <div class="{{ count($galleryItems) === 1 ? 'mx-auto max-w-lg' : 'columns-1 gap-3 sm:columns-2' }}">
                    @foreach ($galleryItems as $item)
                        <div class="mb-3 break-inside-avoid overflow-hidden rounded-xl border border-gray-200 bg-gray-50/70 dark:border-white/10 dark:bg-white/5">
                            @if ($item['kind'] === 'image')
                                <button
                                    type="button"
                                    x-on:click="activeImage = @js($item)"
                                    aria-label="Ampliar imagen: {{ $item['file_name'] }}"
                                    class="block w-full cursor-zoom-in overflow-hidden bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-gray-900"
                                >
                                    <img
                                        src="{{ $item['url'] }}"
                                        alt="{{ $item['name'] ?: $item['file_name'] }}"
                                        loading="lazy"
                                        class="block h-auto w-full object-cover transition duration-200 hover:opacity-95"
                                    />
                                </button>
                            @else
                                <video
                                    src="{{ $item['url'] }}#t=0.001"
                                    controls
                                    preload="metadata"
                                    playsinline
                                    class="block h-auto w-full bg-gray-950"
                                ></video>
                            @endif

                            <div class="flex items-center justify-between gap-2 border-t border-gray-200 px-3 py-2 dark:border-white/10">
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-medium text-gray-900 dark:text-gray-100" title="{{ $item['file_name'] }}">
                                        {{ $item['file_name'] }}
                                    </p>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                        {{ $item['size'] }}
                                    </p>
                                </div>

                                <x-filament::button
                                    tag="a"
                                    :href="$item['download_url']"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    color="gray"
                                    size="xs"
                                    icon="heroicon-m-arrow-down-tray"
                                >
                                    Descargar
                                </x-filament::button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Visor ampliado de imagen con Alpine.js -->
                <div
                    x-show="activeImage !== null"
                    x-cloak
                    x-transition.opacity
                    x-on:click.self="activeImage = null"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Vista ampliada de imagen"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-gray-950/80 p-4 backdrop-blur-xs"
                >
                    <div
                        x-show="activeImage !== null"
                        class="relative max-h-[90vh] w-full max-w-4xl overflow-hidden rounded-2xl border border-white/15 bg-gray-900 shadow-2xl"
                    >
                        <div class="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-3 text-white">
                            <p class="truncate text-sm font-medium" x-text="activeImage?.file_name"></p>
                            <div class="flex items-center gap-2 shrink-0">
                                <a
                                    x-bind:href="activeImage?.download_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-primary-500"
                                >
                                    <x-filament::icon icon="heroicon-m-arrow-down-tray" class="h-3.5 w-3.5" />
                                    <span>Descargar</span>
                                </a>
                                <button
                                    type="button"
                                    x-on:click="activeImage = null"
                                    aria-label="Cerrar vista ampliada"
                                    class="rounded-lg p-1.5 text-gray-300 transition hover:bg-white/10 hover:text-white"
                                >
                                    <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5" />
                                </button>
                            </div>
                        </div>

                        <div class="flex max-h-[78vh] items-center justify-center bg-black p-2 sm:p-4">
                            <img
                                x-bind:src="activeImage?.url"
                                x-bind:alt="activeImage?.name || activeImage?.file_name"
                                class="max-h-[72vh] w-auto max-w-full rounded-lg object-contain"
                            />
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @if ($documentAttachments->isNotEmpty())
            <div class="border-t border-gray-200 pt-4 dark:border-white/10">
                <div class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                    <x-filament::icon icon="heroicon-m-paper-clip" class="h-4 w-4 text-primary-600 dark:text-primary-400" />
                    <span>Archivos adjuntos ({{ $documentAttachments->count() }})</span>
                </div>

                <ul class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 bg-gray-50/50 dark:divide-white/10 dark:border-white/10 dark:bg-white/5">
                    @foreach ($documentAttachments as $attachment)
                        <li class="flex items-center justify-between gap-3 px-3.5 py-2.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-gray-950 dark:text-white">
                                    {{ $attachment->file_name }}
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $attachment->human_readable_size }}
                                </p>
                            </div>

                            <x-filament::button
                                tag="a"
                                :href="route('publications.attachment.download', ['media' => $attachment])"
                                target="_blank"
                                rel="noopener noreferrer"
                                color="primary"
                                size="xs"
                                icon="heroicon-m-arrow-down-tray"
                            >
                                Descargar
                            </x-filament::button>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif
