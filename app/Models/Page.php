<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Editorially managed static page (About, Accessibility and similar), rendered from Markdown.
 */
#[Guarded(['id'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'published_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return MorphMany<ContentVersion, $this>
     */
    public function contentVersions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'versionable');
    }

    /**
     * Published pages.
     *
     * @param  Builder<Page>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    /**
     * Card projection.
     *
     * @return array{id: int, slug: string, title: string, summary: string|null, image_url: string|null, reviewed_at: string|null, has_translation: bool}
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => (string) $this->translated('title'),
            'summary' => $this->translated('summary'),
            'image_url' => $this->image_path ? asset($this->image_path) : null,
            'reviewed_at' => $this->reviewed_at?->toDateString(),
            'has_translation' => $this->hasApprovedTranslation(),
        ];
    }
}
