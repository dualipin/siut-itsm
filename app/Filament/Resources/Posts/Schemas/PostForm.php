<?php

namespace App\Filament\Resources\Posts\Schemas;

use App\Enums\PostType;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Hidden::make('author_id')
                    ->default(fn () => auth()->id()),
                Select::make('type')
                    ->label('Tipo de Publicación')
                    ->options(PostType::class)
                    ->default(PostType::Aviso)
                    ->required(),
                TextInput::make('title')
                    ->label('Título de la Publicación')
                    ->required()
                    ->maxLength(255),
                RichEditor::make('content')
                    ->label('Contenido de la Publicación')
                    ->disableToolbarButtons(['attachFiles'])
                    ->fileAttachments(false)
                    ->required()
                    ->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('thumbnail')
                    ->label('Imagen destacada')
                    ->collection('thumbnail')
                    ->disk('public')
                    ->visibility('public')
                    ->acceptedFileTypes([
                        'image/jpeg',
                        'image/png',
                        'image/webp',
                        'image/gif',
                        'image/avif',
                    ])
                    ->automaticallyResizeImagesMode('contain')
                    ->automaticallyResizeImagesToWidth('1600')
                    ->automaticallyUpscaleImagesWhenResizing(false)
                    ->maxSize(10240)
                    ->getUploadedFileUsing(static fn (SpatieMediaLibraryFileUpload $component, string $file): ?array => self::resolveUploadedMediaFile($component, $file))
                    ->downloadable()
                    ->openable()
                    ->required()
                    ->validationMessages([
                        'required' => 'La imagen destacada es obligatoria para guardar la publicación.',
                    ]),
                DatePicker::make('expires_at')
                    ->label('Fecha de expiración')
                    ->minDate(fn (string $operation): ?Carbon => $operation === 'create' ? today() : null)
                    ->helperText('La publicación expirará después de esta fecha.'),
                SpatieMediaLibraryFileUpload::make('attachments')
                    ->label('Archivos Adjuntos')
                    ->collection('attachments')
                    ->disk('public')
                    ->visibility('public')
                    ->multiple()
                    ->maxFiles(15)
                    ->maxParallelUploads(2)
                    ->maxSize(10240)
                    ->acceptedFileTypes([
                        'image/jpeg',
                        'image/png',
                        'image/webp',
                        'image/gif',
                        'image/avif',
                        'image/bmp',
                        'video/mp4',
                        'video/webm',
                        'video/ogg',
                        'video/quicktime',
                        'application/pdf',
                        'application/msword',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'application/vnd.ms-powerpoint',
                        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        'application/zip',
                        'application/x-zip-compressed',
                    ])
                    ->reorderable()
                    ->getUploadedFileUsing(static fn (SpatieMediaLibraryFileUpload $component, string $file): ?array => self::resolveUploadedMediaFile($component, $file))
                    ->downloadable()
                    ->openable()
                    ->helperText('Las imágenes y videos adjuntos se mostrarán automáticamente en formato galería tipo Pinterest. Los documentos (PDF, Word, Excel, etc.) aparecerán como archivos descargables.')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Resolve uploaded media metadata with a relative same-origin URL so FilePond
     * avoids CORS failures across localhost/127.0.0.1 or www/apex domains.
     *
     * @return array{name: string, size: int|null, type: string|null, url: string|null}|null
     */
    protected static function resolveUploadedMediaFile(SpatieMediaLibraryFileUpload $component, string $file): ?array
    {
        if (! $component->getRecord()) {
            return null;
        }

        /** @var ?Media $media */
        $media = $component->getRecord()->getRelationValue('media')->firstWhere('uuid', $file);

        if (! $media instanceof Media) {
            return null;
        }

        $conversion = $component->getConversion();
        $url = ($conversion && $media->hasGeneratedConversion($conversion))
            ? $media->getUrl($conversion)
            : $media->getUrl();

        $parsed = parse_url($url);
        $relativeUrl = ($parsed['path'] ?? '').(isset($parsed['query']) ? '?'.$parsed['query'] : '');

        return [
            'name' => $media->getAttributeValue('name') ?? $media->getAttributeValue('file_name'),
            'size' => $media->getAttributeValue('size'),
            'type' => $media->getAttributeValue('mime_type'),
            'url' => Str::sanitizeUrl($relativeUrl),
        ];
    }
}
