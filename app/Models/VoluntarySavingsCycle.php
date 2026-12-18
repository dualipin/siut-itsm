<?php

namespace App\Models;

use Database\Factories\VoluntarySavingsCycleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class VoluntarySavingsCycle extends Model
{
    /** @use HasFactory<VoluntarySavingsCycleFactory> */
    use HasFactory;

    protected $fillable = [
        'fiscal_year',
        'document_date',
        'min_biweekly_amount',
        'max_biweekly_amount',
        'is_open',
        'director_name',
        'director_title',
        'attention_name',
        'attention_title',
        'ccp_personnel_text',
        'start_fortnight_label',
        'end_fortnight_label',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'document_date' => 'date',
            'min_biweekly_amount' => 'integer',
            'max_biweekly_amount' => 'integer',
            'is_open' => 'boolean',
        ];
    }

    /**
     * @return HasMany<VoluntarySavingsEnrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(VoluntarySavingsEnrollment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_open', true);
    }

    public static function activeCycle(): ?self
    {
        return static::query()
            ->open()
            ->orderByDesc('fiscal_year')
            ->first();
    }

    public function formattedDocumentDate(): string
    {
        /** @var Carbon|null $date */
        $date = $this->document_date;

        if (! $date instanceof Carbon) {
            return '';
        }

        return $date->copy()->locale('es')->translatedFormat('d \d\e F \d\e Y');
    }
}
