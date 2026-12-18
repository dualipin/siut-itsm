<?php

namespace App\Models;

use App\Enums\PostType;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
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
        'slug',
        'content',
        'thumbnail',
        'expires_at',
    ];

    protected $casts = [
        'type' => PostType::class,
        'expires_at' => 'date',
    ];

    /**
     * Boot model to automatically ensure a unique slug when creating a post.
     */
    protected static function booted(): void
    {
        static::creating(function (Post $post): void {
            if (blank($post->slug)) {
                $post->slug = static::generateUniqueSlug($post->title);

                return;
            }

            if (static::query()->where('slug', $post->slug)->exists()) {
                $post->slug = static::generateUniqueSlug($post->slug);
            }
        });
    }

    /**
     * Generate a unique URL-friendly slug from the given title.
     */
    public static function generateUniqueSlug(?string $title, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($title ?? '');

        if ($baseSlug === '') {
            $baseSlug = 'publicacion';
        }

        $baseSlug = rtrim(substr($baseSlug, 0, 240), '-') ?: 'publicacion';
        $slug = $baseSlug;
        $count = 1;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = "{$baseSlug}-{$count}";
            $count++;
        }

        return $slug;
    }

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
        return $this->expires_at !== null && $this->expires_at->isPast();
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
                ->orWhere('expires_at', '>=', now()->toDateString());
        });
    }

    /**
     * Get the thumbnail URL (from media library, external URL, or local storage fallback).
     */
    public function getThumbnailUrlAttribute(): string
    {
        $mediaUrl = $this->getFirstMediaUrl('thumbnail');
        if ($mediaUrl) {
            return $mediaUrl;
        }

        if ($this->thumbnail) {
            if (str_starts_with($this->thumbnail, 'http://') || str_starts_with($this->thumbnail, 'https://')) {
                return $this->thumbnail;
            }

            return Storage::url($this->thumbnail);
        }

        return 'https://img.daisyui.com/images/stock/photo-1625726411847-8cbb60cc71e6.webp';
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
