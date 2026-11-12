<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\PolicyVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
class PolicyVersion extends Model
{
    /** @use HasFactory<PolicyVersionFactory> */
    use HasFactory, HasTranslations;

    public const SLUGS = ['terms', 'privacy', 'cancellation-refunds', 'cookies'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'translations' => 'array',
            'effective_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * Boot the model.
     */
    protected static function booted(): void
    {
        static::saving(function (PolicyVersion $policy): void {
            $policy->hash = hash('sha256', $policy->body.json_encode($policy->rules));
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Currently published version for a slug.
     */
    public static function current(string $slug): ?self
    {
        return static::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('effective_at')->orWhere('effective_at', '<=', now()))
            ->orderByDesc('version')
            ->first();
    }

    /**
     * Cancellation rule tiers: [['hours_before' => 48, 'refund_percent' => 100], ...].
     *
     * @return list<array{hours_before: int, refund_percent: int, label?: string}>
     */
    public function cancellationTiers(): array
    {
        return collect($this->rules['tiers'] ?? [])->sortByDesc('hours_before')->values()->all();
    }
}
