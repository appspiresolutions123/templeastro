<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A manually entered Panchangam day awaiting review. `data` holds the panchangam_days
 * attributes in the public shape (limbs {name, ends_at ISO-8601 with offset, next};
 * windows {kind, name, starts, ends}). Statuses: draft, in_review, returned, published, discarded.
 */
#[Guarded(['id'])]
class PanchangamDraft extends Model
{
    /** Statuses the author may still edit. */
    public const EDITABLE = ['draft', 'returned'];

    /** Statuses still waiting on someone. */
    public const OPEN = ['draft', 'returned', 'in_review'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'data' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PanchangamDay, $this>
     */
    public function day(): BelongsTo
    {
        return $this->belongsTo(PanchangamDay::class, 'panchangam_day_id');
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
