<?php

namespace App\Models;

use App\Enums\PostType;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Post extends Model implements HasMedia
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, InteractsWithMedia;

    protected $fillable = [
        'author_id',
        'type',
        'title',
        'content',
        'expires_at',
    ];

    protected $casts = [
        'type' => PostType::class,
        'expires_at' => 'date',
    ];

    /**
     * Get the author that owns the post.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Determine if the post has expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(today());
    }

    /**
     * Register media collections for the post.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('thumbnail')
            ->useDisk('public')
            ->singleFile();

        $this->addMediaCollection('attachments')
            ->useDisk('public');
    }

    /**
     * Scope a query to only include active (non-expired) posts.
     */
    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>=', today()->toDateString());
        });
    }

    /**
     * Render sanitized HTML content, preserving paragraph breaks for plain text posts.
     */
    public function renderedContent(): string
    {
        $rawContent = trim((string) ($this->content ?? ''));

        if ($rawContent === '') {
            return '';
        }

        $hasHtmlMarkup = (bool) preg_match('/<[a-z][\s\S]*>/i', $rawContent);

        if ($hasHtmlMarkup) {
            return Str::sanitizeHtml($rawContent);
        }

        return collect(preg_split("/\r\n\r\n|\n\n|\r\r/", $rawContent) ?: [])
            ->filter(static fn (string $paragraph): bool => trim($paragraph) !== '')
            ->map(static fn (string $paragraph): string => '<p>'.nl2br(e(trim($paragraph))).'</p>')
            ->implode('');
    }

    /**
     * Return a plain-text excerpt with decoded HTML entities and normalized whitespace.
     */
    public function excerpt(int $limit = 140): string
    {
        $plainText = trim((string) preg_replace(
            '/\s+/u',
            ' ',
            html_entity_decode(strip_tags((string) ($this->content ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        ));

        return Str::limit($plainText, $limit);
    }

    /**
     * Get the thumbnail URL from media library or local fallback asset.
     */
    public function getThumbnailUrlAttribute(): string
    {
        $mediaUrl = $this->getFirstMediaUrl('thumbnail');

        if ($mediaUrl !== '') {
            return $mediaUrl;
        }

        return asset('assets/images/about_2-min.jpg');
    }

    /**
     * Get estimated reading time in minutes based on content word count.
     */
    public function getReadingTimeAttribute(): int
    {
        $wordCount = str_word_count(strip_tags($this->content ?? ''));

        return max(1, (int) ceil($wordCount / 200));
    }

    /**
     * Get the slug for this post's type.
     */
    public function getTypeSlugAttribute(): string
    {
        return $this->type?->getSlug() ?? 'publicaciones';
    }
}
