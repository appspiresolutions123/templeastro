<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\FestivalOccurrenceFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
class FestivalOccurrence extends Model
{
    /** @use HasFactory<FestivalOccurrenceFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'sources' => 'array',
            'is_primary' => 'boolean',
            'reviewed_at' => 'datetime',
            'translations' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Festival, $this>
     */
    public function festival(): BelongsTo
    {
        return $this->belongsTo(Festival::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Published occurrences.
     *
     * @param  Builder<FestivalOccurrence>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    /**
     * Calendar projection.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'year' => $this->year,
            'region' => $this->region ? __($this->region) : null,
            'convention' => $this->convention ? __($this->convention) : null,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'timing_note' => $this->translated('timing_note'),
            'is_primary' => $this->is_primary,
            'festival' => $this->festival ? [
                'name' => $this->festival->translated('name'),
                'slug' => $this->festival->slug,
                'deity' => $this->festival->translated('deity'),
                'summary' => $this->festival->translated('summary'),
                'accent' => $this->festival->accent,
                'image_url' => $this->festival->image_path ? asset($this->festival->image_path) : null,
            ] : null,
        ];
    }
}
