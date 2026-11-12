<?php

namespace App\Models;

use App\Enums\FamilyDateKind;
use App\Services\Ecosystem\LunarDates;
use App\Services\Panchangam\PanchangamCalculator;
use Carbon\CarbonImmutable;
use Database\Factories\FamilyDateFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A recurring family date (birthday, anniversary, shraddham) owned by a devotee.
 * Either a civil month and day, or a lunar rule (amanta masa, paksha, tithi) whose next civil
 * date is calculated. The label and tithi note are encrypted.
 */
#[Guarded(['id', 'user_id'])]
class FamilyDate extends Model
{
    /** @use HasFactory<FamilyDateFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => FamilyDateKind::class,
            'label' => 'encrypted',
            'tithi_note' => 'encrypted',
            'month' => 'integer',
            'day' => 'integer',
            'year' => 'integer',
            'lunar_masa' => 'integer',
            'lunar_tithi' => 'integer',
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
     * @return BelongsTo<Participant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /**
     * Whether the date follows a lunar rule (masa, paksha and tithi).
     */
    public function isLunar(): bool
    {
        return $this->lunar_masa !== null && $this->lunar_paksha !== null && $this->lunar_tithi !== null;
    }

    /**
     * English lunar rule, e.g. "Bhadrapada Krishna Ashtami", or null for a civil date.
     */
    public function lunarLabel(): ?string
    {
        if (! $this->isLunar()) {
            return null;
        }

        return PanchangamCalculator::MASAS[$this->lunar_masa - 1].' '.ucfirst((string) $this->lunar_paksha).' '.self::tithiName((string) $this->lunar_paksha, (int) $this->lunar_tithi);
    }

    /**
     * Tithi name for a paksha and 1-based tithi (15 is Purnima or Amavasya).
     */
    public static function tithiName(string $paksha, int $tithi): string
    {
        return PanchangamCalculator::tithiName(($paksha === 'krishna' ? 15 : 0) + $tithi - 1);
    }

    /**
     * The next civil date this observance falls on, today included (29 Feb falls back to 28 Feb).
     * A lunar date is calculated; if that ever fails, the civil date (or a year ahead) is used.
     */
    public function nextOccurrence(?CarbonImmutable $from = null): CarbonImmutable
    {
        $from = ($from ?? CarbonImmutable::now('Asia/Kolkata'))->startOfDay();

        if ($this->isLunar() && ($lunar = app(LunarDates::class)->next($this, $from)) !== null) {
            return $lunar;
        }

        if ($this->month === null || $this->day === null) {
            return $from->addYear();
        }

        return self::nextFor($this->month, $this->day, $from);
    }

    /**
     * The next civil date for a month and day, today included.
     */
    public static function nextFor(int $month, int $day, ?CarbonImmutable $from = null): CarbonImmutable
    {
        $from = ($from ?? CarbonImmutable::now('Asia/Kolkata'))->startOfDay();

        $candidate = self::safeDate($from->year, $month, $day);

        return $candidate->lt($from) ? self::safeDate($from->year + 1, $month, $day) : $candidate;
    }

    /**
     * A date in a year, clamping the day to the month length.
     */
    private static function safeDate(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Kolkata');

        return $first->setDay(min($day, $first->daysInMonth));
    }
}
