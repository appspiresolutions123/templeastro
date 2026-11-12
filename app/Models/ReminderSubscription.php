<?php

namespace App\Models;

use App\Enums\ReminderKind;
use App\Enums\ReminderLead;
use Database\Factories\ReminderSubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * An optional, consented personal reminder (festival day or daily Panchangam summary).
 */
#[Guarded(['id'])]
class ReminderSubscription extends Model
{
    /** @use HasFactory<ReminderSubscriptionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ReminderKind::class,
            'lead' => ReminderLead::class,
            'active' => 'boolean',
            'consent_at' => 'datetime',
            'last_sent_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * The festival (or other record) this reminder follows.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Subscriptions allowed to send: active with recorded consent.
     *
     * @param  Builder<ReminderSubscription>  $query
     */
    public function scopeDeliverable(Builder $query): void
    {
        $query->where('active', true)->whereNotNull('consent_at');
    }
}
