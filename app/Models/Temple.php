<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\TempleFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Guarded(['id'])]
class Temple extends Model
{
    /** @use HasFactory<TempleFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'related_festival_ids' => 'array',
            'related_service_ids' => 'array',
            'related_article_ids' => 'array',
            'sources' => 'array',
            'hidden_fields' => 'array',
            'translations' => 'array',
            'official_url_verified' => 'boolean',
            'last_checked_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return MorphMany<ContentVersion, $this>
     */
    public function contentVersions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'versionable');
    }

    /**
     * @return MorphMany<CorrectionRequest, $this>
     */
    public function corrections(): MorphMany
    {
        return $this->morphMany(CorrectionRequest::class, 'subject');
    }

    /**
     * Published listings.
     *
     * @param  Builder<Temple>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    /**
     * Whether visit logistics are overdue for review (90 days).
     */
    public function isStale(): bool
    {
        return $this->last_checked_at === null || $this->last_checked_at->lt(now()->subDays(90));
    }

    /**
     * Value for a field unless an admin hid it.
     */
    public function visible(string $field): mixed
    {
        return in_array($field, $this->hidden_fields ?? [], true) ? null : $this->translated($field);
    }

    /**
     * Card projection.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->translated('name'),
            'slug' => $this->slug,
            'local_name' => $this->local_name,
            'deity' => $this->translated('deity'),
            'tradition' => $this->translated('tradition'),
            'category' => $this->translated('category'),
            'city' => $this->city?->toSummary(),
            'image_url' => $this->image_path ? asset($this->image_path) : null,
            'accent' => $this->accent,
            'last_checked_at' => $this->last_checked_at?->toDateString(),
            'relationship' => $this->relationship,
        ];
    }
}
