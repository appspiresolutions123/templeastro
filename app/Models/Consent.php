<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
#[WithoutTimestamps]
class Consent extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Record a consent decision.
     */
    public static function record(?User $user, string $purpose, ?int $policyVersionId = null, ?Model $subject = null, bool $granted = true): self
    {
        return static::create([
            'user_id' => $user?->id,
            'purpose' => $purpose,
            'policy_version_id' => $policyVersionId,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'source' => 'web',
            'granted' => $granted,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
