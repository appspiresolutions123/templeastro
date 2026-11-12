<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\FestivalFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Guarded(['id'])]
class Festival extends Model
{
    /** @use HasFactory<FestivalFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'observances' => 'array',
            'related_service_ids' => 'array',
            'related_temple_ids' => 'array',
            'related_article_ids' => 'array',
            'translations' => 'array',
        ];
    }

    /**
     * @return HasMany<FestivalOccurrence, $this>
     */
    public function occurrences(): HasMany
    {
        return $this->hasMany(FestivalOccurrence::class);
    }

    /**
     * @return MorphMany<ContentVersion, $this>
     */
    public function contentVersions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'versionable');
    }
}
