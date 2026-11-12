<?php

namespace App\Models;

use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Models\Concerns\HasReference;
use Database\Factories\SupportCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded(['id'])]
class SupportCase extends Model
{
    /** @use HasFactory<SupportCaseFactory> */
    use HasFactory, HasReference, HasUlids;

    /**
     * Prefix used for the reference code.
     */
    public static function referencePrefix(): string
    {
        return 'SC';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => CaseCategory::class,
            'status' => CaseStatus::class,
            'due_at' => 'datetime',
            'resolved_at' => 'datetime',
            'contact_permission' => 'boolean',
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
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return HasMany<CaseMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(CaseMessage::class)->orderBy('id');
    }

    /**
     * @return HasMany<CaseMessage, $this>
     */
    public function publicMessages(): HasMany
    {
        return $this->messages()->where('is_internal', false);
    }
}
