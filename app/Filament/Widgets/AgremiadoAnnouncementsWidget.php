<?php

namespace App\Filament\Widgets;

use App\Enums\PostType;
use App\Models\Post;
use App\Services\PostAttachmentGalleryService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class AgremiadoAnnouncementsWidget extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected string $view = 'filament.widgets.agremiado-announcements-widget';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /**
     * @var array<int, ?Post>
     */
    protected array $resolvedAnnouncements = [];

    /**
     * @var array<int, array{gallery: array<int, array<string, mixed>>, documents: \Illuminate\Support\Collection<int, Media>}>
     */
    protected array $resolvedPartitions = [];

    public static function canView(): bool
    {
        return auth()->user()?->isAgremiado() ?? false;
    }

    public function readAnnouncementAction(): Action
    {
        return Action::make('readAnnouncement')
            ->authorize(fn (): bool => auth()->user()?->isAgremiado() ?? false)
            ->modalHeading(fn (array $arguments): string => $this->resolveAnnouncement($arguments['post'] ?? null)?->title ?? 'Comunicado no disponible')
            ->modalDescription(function (array $arguments): ?string {
                $post = $this->resolveAnnouncement($arguments['post'] ?? null);

                if (! $post) {
                    return null;
                }

                return ($post->type?->getLabel() ?? 'Comunicado').' · Publicado el '.$post->created_at->translatedFormat('d \d\e F \d\e Y');
            })
            ->modalContent(function (array $arguments): View {
                $post = $this->resolveAnnouncement($arguments['post'] ?? null);
                $partitioned = $post
                    ? $this->resolvePartition($post)
                    : ['gallery' => [], 'documents' => collect()];

                return view('filament.widgets.partials.announcement-modal', [
                    'post' => $post,
                    'galleryItems' => $partitioned['gallery'],
                    'documentAttachments' => $partitioned['documents'],
                ]);
            })
            ->modalWidth(function (array $arguments): Width {
                $post = $this->resolveAnnouncement($arguments['post'] ?? null);
                $hasGallery = $post
                    && $this->resolvePartition($post)['gallery'] !== [];

                return $hasGallery ? Width::ThreeExtraLarge : Width::TwoExtraLarge;
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar');
    }

    /**
     * @return array{announcements: Collection<int, Post>}
     */
    protected function getViewData(): array
    {
        return [
            'announcements' => $this->getAnnouncements(),
        ];
    }

    /**
     * @return Collection<int, Post>
     */
    protected function getAnnouncements(): Collection
    {
        return Post::query()
            ->active()
            ->whereIn('type', [PostType::Aviso, PostType::Noticia])
            ->with('media')
            ->latest('created_at')
            ->latest('id')
            ->take(5)
            ->get();
    }

    protected function resolveAnnouncement(mixed $postId): ?Post
    {
        if (! is_numeric($postId)) {
            return null;
        }

        $id = (int) $postId;

        if (! array_key_exists($id, $this->resolvedAnnouncements)) {
            $this->resolvedAnnouncements[$id] = Post::query()
                ->active()
                ->whereIn('type', [PostType::Aviso, PostType::Noticia])
                ->with('media')
                ->find($id);
        }

        return $this->resolvedAnnouncements[$id];
    }

    /**
     * @return array{gallery: array<int, array<string, mixed>>, documents: \Illuminate\Support\Collection<int, Media>}
     */
    protected function resolvePartition(Post $post): array
    {
        if (! array_key_exists($post->id, $this->resolvedPartitions)) {
            $this->resolvedPartitions[$post->id] = app(PostAttachmentGalleryService::class)->partitionForPost($post);
        }

        return $this->resolvedPartitions[$post->id];
    }
}
