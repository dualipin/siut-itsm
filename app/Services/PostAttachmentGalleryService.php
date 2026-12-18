<?php

namespace App\Services;

use App\Enums\PostAttachmentKind;
use App\Models\Post;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PostAttachmentGalleryService
{
    /**
     * @var array<int, string>
     */
    private const array IMAGE_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/avif',
        'image/bmp',
    ];

    /**
     * @var array<int, string>
     */
    private const array IMAGE_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'webp',
        'gif',
        'avif',
        'bmp',
    ];

    /**
     * @var array<int, string>
     */
    private const array VIDEO_EXTENSIONS = [
        'mp4',
        'webm',
        'ogv',
        'mov',
        'm4v',
    ];

    public function classify(Media $media): PostAttachmentKind
    {
        $mime = strtolower(trim((string) ($media->mime_type ?? '')));
        $extension = strtolower(pathinfo((string) $media->file_name, PATHINFO_EXTENSION));

        // Keep SVG files out of inline gallery rendering for security.
        if ($mime === 'image/svg+xml' || $extension === 'svg') {
            return PostAttachmentKind::Document;
        }

        if (in_array($mime, self::IMAGE_MIME_TYPES, true)) {
            return PostAttachmentKind::Image;
        }

        if (str_starts_with($mime, 'video/')) {
            return PostAttachmentKind::Video;
        }

        if (in_array($mime, ['', 'application/octet-stream', 'application/x-empty', 'inode/x-empty'], true)) {
            if (in_array($extension, self::IMAGE_EXTENSIONS, true)) {
                return PostAttachmentKind::Image;
            }

            if (in_array($extension, self::VIDEO_EXTENSIONS, true)) {
                return PostAttachmentKind::Video;
            }
        }

        return PostAttachmentKind::Document;
    }

    /**
     * Partition a post's attachments into multimedia gallery items and downloadable documents.
     *
     * @return array{
     *     gallery: array<int, array{
     *         id: int,
     *         kind: string,
     *         name: string,
     *         file_name: string,
     *         mime_type: string,
     *         size: string,
     *         url: string,
     *         download_url: string,
     *     }>,
     *     documents: Collection<int, Media>,
     * }
     */
    public function partitionForPost(Post $post): array
    {
        $attachments = $post->getMedia('attachments');

        $gallery = [];
        $documents = collect();

        foreach ($attachments as $media) {
            $kind = $this->classify($media);

            if ($kind->isMultimedia()) {
                $gallery[] = [
                    'id' => (int) $media->id,
                    'kind' => $kind->value,
                    'name' => $media->name ?: pathinfo((string) $media->file_name, PATHINFO_FILENAME),
                    'file_name' => (string) $media->file_name,
                    'mime_type' => (string) ($media->mime_type ?? ''),
                    'size' => (string) $media->human_readable_size,
                    'url' => $media->getUrl(),
                    'download_url' => route('publications.attachment.download', ['media' => $media]),
                ];

                continue;
            }

            $documents->push($media);
        }

        return [
            'gallery' => $gallery,
            'documents' => $documents->values(),
        ];
    }
}
