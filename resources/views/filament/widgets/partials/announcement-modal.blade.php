@use('App\Services\PostAttachmentGalleryService')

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
    @endphp

    <div class="space-y-5">
        <div class="fi-prose max-w-none text-sm leading-relaxed">
            {!! $post->renderedContent() !!}
        </div>

        <x-post-media-gallery :items="$galleryItems" variant="compact" />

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
