<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compliance record of a tour operator: travel licence or registration number, tax
 * registration and an insurance or permit note. An admin verifies it before any of the
 * operator's packages can be published; editing a verified field clears the verification.
 */
#[Guarded(['id'])]
class TourOperatorProfile extends Model
{
    /** Fields whose change needs a fresh verification. */
    public const VERIFIED_FIELDS = ['licence_number', 'tax_registration', 'insurance_note'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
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
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Whether every compliance field is filled in.
     */
    public function isComplete(): bool
    {
        return filled($this->licence_number) && filled($this->tax_registration) && filled($this->insurance_note);
    }

    /**
     * Whether an admin verified the current details.
     */
    public function isVerified(): bool
    {
        return $this->verified_at !== null && $this->isComplete();
    }

    /**
     * Projection for admin and partner screens.
     *
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        return [
            'licence_number' => $this->licence_number,
            'tax_registration' => $this->tax_registration,
            'insurance_note' => $this->insurance_note,
            'complete' => $this->isComplete(),
            'verified' => $this->isVerified(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verifier' => $this->verifier?->name,
            'verification_note' => $this->verification_note,
        ];
    }
}
