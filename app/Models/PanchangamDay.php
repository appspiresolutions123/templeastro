<?php

namespace App\Models;

use Database\Factories\PanchangamDayFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['id'])]
class PanchangamDay extends Model
{
    /** @use HasFactory<PanchangamDayFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'tithi' => 'array',
            'nakshatra' => 'array',
            'yoga' => 'array',
            'karana' => 'array',
            'windows' => 'array',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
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
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Full public projection.
     *
     * @return array<string, mixed>
     */
    public function toDetail(): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'convention' => $this->convention,
            'timezone' => $this->timezone,
            'weekday' => $this->weekday,
            'sunrise' => $this->sunrise,
            'sunset' => $this->sunset,
            'moonrise' => $this->moonrise,
            'samvatsara' => $this->samvatsara,
            'ayana' => $this->ayana,
            'ritu' => $this->ritu,
            'masa' => $this->masa,
            'paksha' => $this->paksha,
            'tithi' => $this->tithi,
            'nakshatra' => $this->nakshatra,
            'yoga' => $this->yoga,
            'karana' => $this->karana,
            'windows' => $this->windows ?? [],
            'notes' => $this->notes,
            'source' => $this->source,
            'version' => $this->version,
            'reviewed_at' => $this->reviewed_at?->toDateString(),
            'reviewer' => $this->reviewer?->name,
            'city' => $this->city?->toSummary(),
        ];
    }
}
