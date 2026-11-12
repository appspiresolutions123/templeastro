<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One delivery of one message on one channel, with the rendered subject and body (encrypted).
 * Sensitive messages (sign-in and verification codes) are only ever readable outside production.
 */
#[Guarded(['id'])]
class NotificationLog extends Model
{
    /**
     * Shown instead of a sensitive message body where codes must not be revealed.
     */
    public const REDACTED = '[Redacted: contains a one-time code]';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
            'subject' => 'encrypted',
            'body' => 'encrypted',
            'is_sensitive' => 'boolean',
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
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Whether one-time codes may be shown in outboxes (never in production).
     */
    public static function revealsSecrets(): bool
    {
        return ! app()->isProduction();
    }

    /**
     * Hash used to find messages by recipient address without storing it in plain text.
     */
    public static function recipientHash(string $address): string
    {
        return hash('sha256', mb_strtolower(trim($address)));
    }

    /**
     * Subject safe to display here.
     */
    public function displaySubject(): ?string
    {
        return $this->is_sensitive && ! self::revealsSecrets() ? self::REDACTED : $this->subject;
    }

    /**
     * Body safe to display here.
     */
    public function displayBody(): ?string
    {
        return $this->is_sensitive && ! self::revealsSecrets() ? self::REDACTED : $this->body;
    }
}
