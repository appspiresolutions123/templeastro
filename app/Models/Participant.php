<?php

namespace App\Models;

use App\Enums\BirthTimeCertainty;
use Database\Factories\ParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded(['id', 'user_id'])]
class Participant extends Model
{
    /** @use HasFactory<ParticipantFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'encrypted',
            'birth_time' => 'encrypted',
            'birth_place' => 'encrypted',
            'gotra' => 'encrypted',
            'nakshatra' => 'encrypted',
            'rashi' => 'encrypted',
            'birth_time_certainty' => BirthTimeCertainty::class,
            'permission_confirmed_at' => 'datetime',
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
     * Birthdays, anniversaries and shraddhams linked to this family member.
     *
     * @return HasMany<FamilyDate, $this>
     */
    public function familyDates(): HasMany
    {
        return $this->hasMany(FamilyDate::class);
    }
}
