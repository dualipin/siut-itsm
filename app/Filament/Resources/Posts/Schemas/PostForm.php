<?php

namespace App\Filament\Resources\Posts\Schemas;

use App\Enums\PostType;
use App\Models\Post;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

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
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Set $set, ?string $state, string $operation): void {
                        if ($operation === 'create') {
                            $set('slug', filled($state) ? Post::generateUniqueSlug($state) : null);
                        }
                    }),
                TextInput::make('slug')
                    ->label('Identificador URL (Slug)')
                    ->disabled()
                    ->dehydrated(fn (string $operation): bool => $operation === 'create')
                    ->maxLength(255)
                    ->helperText('Se genera automáticamente a partir del título.'),
                RichEditor::make('content')
                    ->label('Contenido de la Publicación')
                    ->required()
                    ->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('thumbnail')
                    ->label('Imagen destacada')
                    ->collection('thumbnail')
                    ->disk('public')
                    ->visibility('public')
                    ->image()
                    ->downloadable()
                    ->openable()
                    ->required()
                    ->validationMessages([
                        'required' => 'La imagen destacada es obligatoria para guardar la publicación.',
                    ]),
                DatePicker::make('expires_at')
                    ->label('Fecha de expiración')
                    ->minDate(now())
                    ->helperText('La publicación expirará después de esta fecha.'),
                SpatieMediaLibraryFileUpload::make('attachments')
                    ->label('Archivos Adjuntos')
                    ->collection('attachments')
                    ->disk('public')
                    ->visibility('public')
                    ->multiple()
                    ->reorderable()
                    ->downloadable()
                    ->openable()
                    ->helperText('Las imágenes y videos adjuntos se mostrarán automáticamente en formato galería tipo Pinterest. Los documentos (PDF, Word, Excel, etc.) aparecerán como archivos descargables.')
                    ->columnSpanFull(),
            ]);
    }
}
