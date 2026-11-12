<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A partner's private calendar subscription link for their confirmed bookings. Only a SHA-256
 * hash of the token is stored, so the full link is shown once when it is created or regenerated.
 */
#[Guarded(['id'])]
#[Hidden(['token_hash'])]
class PartnerCalendarFeed extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_accessed_at' => 'datetime',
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
     * Create or replace the provider's feed token and return the new plain token.
     */
    public static function issueFor(Provider $provider): string
    {
        $token = Str::random(48);

        static::query()->updateOrCreate(['provider_id' => $provider->id], ['token_hash' => static::hash($token), 'last_accessed_at' => null]);

        return $token;
    }

    /**
     * Whether a plain token matches this feed.
     */
    public function matches(string $token): bool
    {
        return hash_equals($this->token_hash, static::hash($token));
    }

    /**
     * Hash a plain token for storage.
     */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Absolute feed URL for a plain token.
     */
    public static function urlFor(Provider $provider, string $token): string
    {
        return route('partner.calendar.feed', ['provider' => $provider->id, 'token' => $token]);
    }
}
