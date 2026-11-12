<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Guarded(['id'])]
class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => 'array',
            'references' => 'array',
            'tags' => 'array',
            'related_service_ids' => 'array',
            'related_temple_ids' => 'array',
            'related_festival_ids' => 'array',
            'rights' => 'array',
            'translations' => 'array',
            'reviewed_at' => 'datetime',
            'review_due_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LibraryCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(LibraryCategory::class, 'library_category_id');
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
     * Published articles.
     *
     * @param  Builder<Article>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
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
            'type' => $this->type,
            'title' => $this->translated('title'),
            'slug' => $this->slug,
            'summary' => $this->translated('summary'),
            'reading_minutes' => $this->reading_minutes,
            'tags' => $this->tags ?? [],
            'tradition' => $this->tradition ? __($this->tradition) : null,
            'category' => $this->category?->toSummary(),
            'image_url' => $this->image_path ? asset($this->image_path) : null,
            'reviewed_at' => $this->reviewed_at?->toDateString(),
            'has_translation' => $this->hasApprovedTranslation(),
        ];
    }
}
