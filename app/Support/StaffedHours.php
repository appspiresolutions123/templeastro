<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Staffed-hour arithmetic for service levels: operations works Mon–Sat, 8:00–20:00 IST.
 */
class StaffedHours
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const OPENS_AT = 8;

    public const CLOSES_AT = 20;

    /**
     * The moment `$hours` staffed hours after `$from` have elapsed (returned in UTC).
     */
    public static function addTo(CarbonInterface $from, int $hours): CarbonImmutable
    {
        $cursor = CarbonImmutable::instance($from)->setTimezone(self::TIMEZONE);
        $remaining = $hours * 60;

        while (true) {
            if ($cursor->isSunday() || $cursor->hour >= self::CLOSES_AT) {
                $cursor = $cursor->addDay()->setTime(self::OPENS_AT, 0);

                continue;
            }

            if ($cursor->hour < self::OPENS_AT) {
                $cursor = $cursor->setTime(self::OPENS_AT, 0);
            }

            $available = (int) $cursor->diffInMinutes($cursor->setTime(self::CLOSES_AT, 0));

            if ($remaining <= $available) {
                return $cursor->addMinutes($remaining)->utc();
            }

            $remaining -= $available;
            $cursor = $cursor->addDay()->setTime(self::OPENS_AT, 0);
        }
    }
}
