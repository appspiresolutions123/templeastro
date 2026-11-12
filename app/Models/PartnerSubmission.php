<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A change proposed by a partner (pandit, astrologer, Vastu expert) that an admin must approve
 * before it reaches devotees: new services, service edits, personal prices, profile edits and
 * (for tour operators) pilgrimage packages.
 */
#[Guarded(['id'])]
class PartnerSubmission extends Model
{
    public const SUBJECT_SERVICE = 'service';

    public const SUBJECT_PRICE = 'price';

    public const SUBJECT_PROFILE = 'profile';

    public const SUBJECT_PACKAGE = 'package';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * Submissions waiting for an admin.
     *
     * @param  Builder<PartnerSubmission>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', 'pending');
    }
}
