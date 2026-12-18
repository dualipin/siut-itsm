<?php

use App\Enums\PostAttachmentKind;
use App\Services\PostAttachmentGalleryService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

test('classifies supported raster images as image', function (string $mimeType, string $fileName) {
    $service = new PostAttachmentGalleryService;
    $media = new Media([
        'mime_type' => $mimeType,
        'file_name' => $fileName,
    ]);

    expect($service->classify($media))->toBe(PostAttachmentKind::Image)
        ->and($service->classify($media)->isMultimedia())->toBeTrue();
})->with([
    'jpeg' => ['image/jpeg', 'foto.jpg'],
    'png' => ['image/png', 'captura.png'],
    'webp' => ['image/webp', 'banner.webp'],
    'gif' => ['image/gif', 'animacion.gif'],
    'avif' => ['image/avif', 'moderna.avif'],
    'bmp' => ['image/bmp', 'mapa.bmp'],
]);

test('classifies video mime types as video', function (string $mimeType, string $fileName) {
    $service = new PostAttachmentGalleryService;
    $media = new Media([
        'mime_type' => $mimeType,
        'file_name' => $fileName,
    ]);

    expect($service->classify($media))->toBe(PostAttachmentKind::Video)
        ->and($service->classify($media)->isMultimedia())->toBeTrue();
})->with([
    'mp4' => ['video/mp4', 'resumen.mp4'],
    'webm' => ['video/webm', 'clip.webm'],
    'quicktime' => ['video/quicktime', 'evento.mov'],
]);

test('falls back to file extension when mime type is empty or octet stream', function (string $mimeType, string $fileName, PostAttachmentKind $expected) {
    $service = new PostAttachmentGalleryService;
    $media = new Media([
        'mime_type' => $mimeType,
        'file_name' => $fileName,
    ]);

    expect($service->classify($media))->toBe($expected);
})->with([
    'octet-stream jpg' => ['application/octet-stream', 'evento.JPG', PostAttachmentKind::Image],
    'empty png' => ['', 'comunicado.png', PostAttachmentKind::Image],
    'octet-stream mp4' => ['application/octet-stream', 'asamblea.mp4', PostAttachmentKind::Video],
    'empty webm' => ['', 'mensaje.webm', PostAttachmentKind::Video],
    'octet-stream pdf' => ['application/octet-stream', 'oficio.pdf', PostAttachmentKind::Document],
]);

test('classifies svg and office documents as document', function (string $mimeType, string $fileName) {
    $service = new PostAttachmentGalleryService;
    $media = new Media([
        'mime_type' => $mimeType,
        'file_name' => $fileName,
    ]);

    expect($service->classify($media))->toBe(PostAttachmentKind::Document)
        ->and($service->classify($media)->isMultimedia())->toBeFalse();
})->with([
    'svg mime' => ['image/svg+xml', 'diagrama.svg'],
    'svg extension with octet-stream' => ['application/octet-stream', 'icono.svg'],
    'pdf' => ['application/pdf', 'convocatoria.pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'minuta.docx'],
    'zip' => ['application/zip', 'anexos.zip'],
]);
