<?php

namespace App\Services\Panchangam;

use App\Models\City;
use Carbon\CarbonImmutable;

/**
 * Dummy (demo) Panchangam calculator from standard low-precision astronomical formulas:
 * Meeus, "Astronomical Algorithms" ch. 25 (Sun) and ch. 47 (Moon, principal terms), a linear
 * Lahiri ayanamsa, and the sunrise equation. Transition times are found with Newton steps on the
 * continuous angle, so a full day costs well under a millisecond. Accuracy is a few minutes.
 *
 * This is NOT a licensed or reviewed Panchangam source. Records it produces carry SOURCE and are
 * shown with the site-wide demo notice (setting data.demo_mode) until an approved source replaces
 * them (REQ C01, C03). The output shape is the one the public page, CSV importer and manual editor
 * use: limbs {number, name, ends_at (ISO-8601 with offset), next}; windows {kind, name, starts, ends}.
 */
class PanchangamCalculator
{
    public const SOURCE = 'Demo fixture (computed approximation) — replace with licensed source';

    public const SOURCE_RIGHTS = 'Generated in-house for demonstration only; not for religious observance.';

    public const CONVENTION = 'amanta';

    /** @var list<string> */
    public const TITHIS = ['Pratipada', 'Dwitiya', 'Tritiya', 'Chaturthi', 'Panchami', 'Shashthi', 'Saptami', 'Ashtami', 'Navami', 'Dashami', 'Ekadashi', 'Dwadashi', 'Trayodashi', 'Chaturdashi'];

    /** @var list<string> */
    public const NAKSHATRAS = ['Ashwini', 'Bharani', 'Krittika', 'Rohini', 'Mrigashira', 'Ardra', 'Punarvasu', 'Pushya', 'Ashlesha', 'Magha', 'Purva Phalguni', 'Uttara Phalguni', 'Hasta', 'Chitra', 'Swati', 'Vishakha', 'Anuradha', 'Jyeshtha', 'Mula', 'Purva Ashadha', 'Uttara Ashadha', 'Shravana', 'Dhanishta', 'Shatabhisha', 'Purva Bhadrapada', 'Uttara Bhadrapada', 'Revati'];

    /** @var list<string> */
    public const YOGAS = ['Vishkambha', 'Priti', 'Ayushman', 'Saubhagya', 'Shobhana', 'Atiganda', 'Sukarma', 'Dhriti', 'Shula', 'Ganda', 'Vriddhi', 'Dhruva', 'Vyaghata', 'Harshana', 'Vajra', 'Siddhi', 'Vyatipata', 'Variyan', 'Parigha', 'Shiva', 'Siddha', 'Sadhya', 'Shubha', 'Shukla', 'Brahma', 'Indra', 'Vaidhriti'];

    /** @var list<string> */
    public const MOVABLE_KARANAS = ['Bava', 'Balava', 'Kaulava', 'Taitila', 'Garaja', 'Vanija', 'Vishti'];

    /** @var list<string> */
    public const MASAS = ['Chaitra', 'Vaishakha', 'Jyeshtha', 'Ashadha', 'Shravana', 'Bhadrapada', 'Ashvayuja', 'Kartika', 'Margashira', 'Pushya', 'Magha', 'Phalguna'];

    /** @var list<string> */
    public const RITUS = ['Vasanta', 'Vasanta', 'Grishma', 'Grishma', 'Varsha', 'Varsha', 'Sharad', 'Sharad', 'Hemanta', 'Hemanta', 'Shishira', 'Shishira'];

    /** @var list<string> */
    public const SAMVATSARAS = ['Prabhava', 'Vibhava', 'Shukla', 'Pramoda', 'Prajapati', 'Angirasa', 'Shrimukha', 'Bhava', 'Yuva', 'Dhatu', 'Ishvara', 'Bahudhanya', 'Pramathi', 'Vikrama', 'Vrisha', 'Chitrabhanu', 'Svabhanu', 'Tarana', 'Parthiva', 'Vyaya', 'Sarvajit', 'Sarvadhari', 'Virodhi', 'Vikriti', 'Khara', 'Nandana', 'Vijaya', 'Jaya', 'Manmatha', 'Durmukhi', 'Hevilambi', 'Vilambi', 'Vikari', 'Sharvari', 'Plava', 'Shubhakrut', 'Shobhakrut', 'Krodhi', 'Vishvavasu', 'Parabhava', 'Plavanga', 'Kilaka', 'Saumya', 'Sadharana', 'Virodhikrut', 'Paridhavi', 'Pramadicha', 'Ananda', 'Rakshasa', 'Nala', 'Pingala', 'Kalayukti', 'Siddharthi', 'Raudri', 'Durmati', 'Dundubhi', 'Rudhirodgari', 'Raktakshi', 'Krodhana', 'Akshaya'];

    /**
     * Rahu kalam, Yamagandam and Gulika kalam as the 1-based eighth of daylight, indexed by
     * ISO weekday (1 = Monday … 7 = Sunday).
     *
     * @var array<string, array<int, int>>
     */
    public const DAY_EIGHTHS = [
        'rahu' => [1 => 2, 2 => 7, 3 => 5, 4 => 6, 5 => 4, 6 => 3, 7 => 8],
        'yamagandam' => [1 => 4, 2 => 3, 3 => 2, 4 => 1, 5 => 7, 6 => 6, 7 => 5],
        'gulika' => [1 => 6, 2 => 5, 3 => 4, 4 => 3, 5 => 2, 6 => 1, 7 => 7],
    ];

    /**
     * Mean synodic month in seconds.
     */
    private const SYNODIC = 29.530588853 * 86400;

    /**
     * A reference new moon (2000-01-06 18:14 UTC) used to number lunations.
     */
    private const NEW_MOON_EPOCH = 947182440.0;

    /**
     * Mean daily motions (degrees per day) used as Newton step rates.
     */
    private const RATE_ELONGATION = 12.1907;

    private const RATE_MOON = 13.1764;

    private const RATE_YOGA = 14.1620;

    /**
     * Refined new moons by lunation number, memoised for batch generation.
     *
     * @var array<int, float>
     */
    private array $newMoons = [];

    /**
     * Computed attributes for one civil date in a city.
     *
     * @return array<string, mixed>
     */
    public function forDay(City $city, string $date): array
    {
        return $this->compute((float) $city->latitude, (float) $city->longitude, $city->timezone ?: 'Asia/Kolkata', $date);
    }

    /**
     * Computed attributes for one civil date at a latitude/longitude in a timezone.
     * Elements are those prevailing at local sunrise (the civil-day convention).
     *
     * @return array<string, mixed>
     */
    public function compute(float $lat, float $lng, string $timezone, string $date): array
    {
        $civil = CarbonImmutable::parse($date, $timezone)->startOfDay();

        [$sunrise, $sunset] = $this->sunriseSunset($civil, $lat, $lng);
        [$nextSunrise] = $this->sunriseSunset($civil->addDay(), $lat, $lng);
        $moonrise = $this->moonrise($civil, $lat, $lng);

        $elongation = $this->elongation($sunrise);
        $siderealMoon = $this->siderealMoon($sunrise);
        $siderealSun = $this->siderealSun($sunrise);

        $tithiIndex = (int) floor($elongation / 12) % 30;
        $nakshatraIndex = (int) floor($siderealMoon / (360 / 27)) % 27;
        $yogaIndex = (int) floor($this->norm($siderealMoon + $siderealSun) / (360 / 27)) % 27;
        $karanaIndex = (int) floor($elongation / 6) % 60;

        $tithiEnds = $this->solve($sunrise, ($tithiIndex + 1) * 12.0, fn (float $t): float => $this->elongation($t), self::RATE_ELONGATION);
        $nakshatraEnds = $this->solve($sunrise, ($nakshatraIndex + 1) * (360 / 27), fn (float $t): float => $this->siderealMoon($t), self::RATE_MOON);
        $yogaEnds = $this->solve($sunrise, ($yogaIndex + 1) * (360 / 27), fn (float $t): float => $this->norm($this->siderealMoon($t) + $this->siderealSun($t)), self::RATE_YOGA);
        $karanaEnds = $this->solve($sunrise, ($karanaIndex + 1) * 6.0, fn (float $t): float => $this->elongation($t), self::RATE_ELONGATION);

        $masa = $this->masaAt($sunrise);
        $weekday = $civil->isoWeekday();
        $sunSign = (int) floor($siderealSun / 30);
        $paksha = $tithiIndex < 15 ? 'Shukla' : 'Krishna';

        return [
            'timezone' => $timezone,
            'weekday' => $civil->englishDayOfWeek,
            'sunrise' => $this->clock($sunrise, $timezone),
            'sunset' => $this->clock($sunset, $timezone),
            'moonrise' => $moonrise !== null ? $this->clock($moonrise, $timezone) : null,
            'samvatsara' => $this->samvatsara($masa['index'], $civil),
            'ayana' => in_array($sunSign, [9, 10, 11, 0, 1, 2], true) ? 'Uttarayana' : 'Dakshinayana',
            'ritu' => self::RITUS[$masa['index']],
            'masa' => ($masa['adhika'] ? 'Adhika ' : '').self::MASAS[$masa['index']],
            'paksha' => $paksha,
            'tithi' => [
                'number' => $tithiIndex + 1,
                'name' => self::tithiName($tithiIndex),
                'paksha' => $paksha,
                'ends_at' => $this->iso($tithiEnds, $timezone),
                'next' => self::tithiName(($tithiIndex + 1) % 30),
            ],
            'nakshatra' => [
                'number' => $nakshatraIndex + 1,
                'name' => self::NAKSHATRAS[$nakshatraIndex],
                'ends_at' => $this->iso($nakshatraEnds, $timezone),
                'next' => self::NAKSHATRAS[($nakshatraIndex + 1) % 27],
            ],
            'yoga' => [
                'number' => $yogaIndex + 1,
                'name' => self::YOGAS[$yogaIndex],
                'ends_at' => $this->iso($yogaEnds, $timezone),
                'next' => self::YOGAS[($yogaIndex + 1) % 27],
            ],
            'karana' => [
                'number' => $karanaIndex + 1,
                'name' => self::karanaName($karanaIndex),
                'ends_at' => $this->iso($karanaEnds, $timezone),
                'next' => self::karanaName(($karanaIndex + 1) % 60),
            ],
            'windows' => $this->windows($sunrise, $sunset, $nextSunrise, $weekday, $timezone),
            'notes' => 'Elements are those prevailing at local sunrise. Transition times are shown with their full civil date.',
            'source' => self::SOURCE,
            'source_rights' => self::SOURCE_RIGHTS,
        ];
    }

    /**
     * The next civil date (on or after $from) whose sunrise tithi is the given lunar date in the
     * given amanta month. Adhika (leap) months are skipped; a tithi that begins and ends between two
     * sunrises (kshaya) falls on the day it begins.
     *
     * @param  int  $masa  1 = Chaitra … 12 = Phalguna.
     * @param  string  $paksha  shukla or krishna.
     * @param  int  $tithi  1–15 (15 = Purnima in shukla, Amavasya in krishna).
     */
    public function nextLunarDate(int $masa, string $paksha, int $tithi, CarbonImmutable $from, float $lat, float $lng, string $timezone = 'Asia/Kolkata'): ?CarbonImmutable
    {
        $target = (strtolower($paksha) === 'krishna' ? 15 : 0) + $tithi - 1;
        $from = $from->setTimezone($timezone)->startOfDay();
        $lunation = $this->lunationAt((float) $from->getTimestamp() - 40 * 86400);

        for ($k = $lunation; $k <= $lunation + 16; $k++) {
            $opens = $this->newMoon($k);
            $closes = $this->newMoon($k + 1);
            $startSign = (int) floor($this->siderealSun($opens) / 30);
            $endSign = (int) floor($this->siderealSun($closes) / 30);

            if ($startSign === $endSign || ($startSign + 1) % 12 !== $masa - 1) {
                continue;
            }

            $begins = $target === 0 ? $opens : $this->solve($opens, $target * 12.0, fn (float $t): float => $this->elongation($t), self::RATE_ELONGATION);
            $ends = $target === 29 ? $closes : $this->solve($opens, ($target + 1) * 12.0, fn (float $t): float => $this->elongation($t), self::RATE_ELONGATION);
            $day = $this->civilDayFor($begins, $ends, $lat, $lng, $timezone);

            if ($day->gte($from)) {
                return $day;
            }
        }

        return null;
    }

    /**
     * 0-based tithi (0–29) at a UTC timestamp.
     */
    public function tithiIndex(float $timestamp): int
    {
        return (int) floor($this->elongation($timestamp) / 12) % 30;
    }

    /**
     * Amanta month at a UTC timestamp: named from the sidereal sign of the Sun at the new moon
     * that opens it; adhika when the Sun does not change sign during the month.
     *
     * @return array{index: int, adhika: bool}
     */
    public function masaAt(float $timestamp): array
    {
        $k = $this->lunationAt($timestamp);
        $startSign = (int) floor($this->siderealSun($this->newMoon($k)) / 30);
        $endSign = (int) floor($this->siderealSun($this->newMoon($k + 1)) / 30);

        return ['index' => ($startSign + 1) % 12, 'adhika' => $startSign === $endSign];
    }

    /**
     * Sunrise and sunset UTC timestamps for a civil date (sunrise equation, ~1 minute accuracy).
     *
     * @return array{0: float, 1: float}
     */
    public function sunriseSunset(CarbonImmutable $civilDate, float $lat, float $lng): array
    {
        $noonUtc = CarbonImmutable::create($civilDate->year, $civilDate->month, $civilDate->day, 12, 0, 0, 'UTC');
        $n = round($this->julianDay((float) $noonUtc->getTimestamp()) - 2451545.0) + 0.0008;
        $jStar = $n - $lng / 360;
        $m = $this->norm(357.5291 + 0.98560028 * $jStar);
        $c = 1.9148 * $this->sin($m) + 0.02 * $this->sin(2 * $m) + 0.0003 * $this->sin(3 * $m);
        $lambda = $this->norm($m + $c + 180 + 102.9372);
        $transit = 2451545.0 + $jStar + 0.0053 * $this->sin($m) - 0.0069 * $this->sin(2 * $lambda);
        $declination = rad2deg(asin($this->sin($lambda) * $this->sin(23.4397)));
        $cosHour = ($this->sin(-0.833) - $this->sin($lat) * $this->sin($declination)) / ($this->cos($lat) * $this->cos($declination));
        $hourAngle = rad2deg(acos(max(-1.0, min(1.0, $cosHour))));

        return [
            $this->timestampFromJd($transit - $hourAngle / 360),
            $this->timestampFromJd($transit + $hourAngle / 360),
        ];
    }

    /**
     * Display name of a 0-based tithi.
     */
    public static function tithiName(int $index): string
    {
        return match (true) {
            $index === 14 => 'Purnima',
            $index === 29 => 'Amavasya',
            default => self::TITHIS[$index % 15],
        };
    }

    /**
     * Display name of a 0-based karana (of 60 per lunar month).
     */
    public static function karanaName(int $index): string
    {
        return match (true) {
            $index === 0 => 'Kimstughna',
            $index === 57 => 'Shakuni',
            $index === 58 => 'Chatushpada',
            $index === 59 => 'Naga',
            default => self::MOVABLE_KARANAS[($index - 1) % 7],
        };
    }

    /**
     * The civil day a tithi spanning [begins, ends) belongs to: the day whose sunrise it covers,
     * or the day it begins on when it covers no sunrise.
     */
    private function civilDayFor(float $begins, float $ends, float $lat, float $lng, string $timezone): CarbonImmutable
    {
        $day = CarbonImmutable::createFromTimestamp((int) $begins, $timezone)->startOfDay();

        foreach ([$day, $day->addDay()] as $candidate) {
            [$sunrise] = $this->sunriseSunset($candidate, $lat, $lng);

            if ($sunrise >= $begins && $sunrise < $ends) {
                return $candidate;
            }
        }

        return $day;
    }

    /**
     * First moment after $from at which a steadily increasing angle reaches $target (mod 360),
     * by Newton steps with the mean daily rate (converges to well under a minute).
     *
     * @param  callable(float): float  $angle
     */
    private function solve(float $from, float $target, callable $angle, float $ratePerDay): float
    {
        $t = $from + $this->norm($target - $angle($from)) / $ratePerDay * 86400;

        for ($i = 0; $i < 8; $i++) {
            $delta = $this->norm($target - $angle($t) + 180) - 180;
            $t += $delta / $ratePerDay * 86400;

            if (abs($delta) < 0.0002) {
                break;
            }
        }

        return $t;
    }

    /**
     * Lunation number whose new moon most recently precedes a timestamp.
     */
    private function lunationAt(float $timestamp): int
    {
        $estimate = $timestamp - $this->elongation($timestamp) / self::RATE_ELONGATION * 86400;
        $k = (int) round(($estimate - self::NEW_MOON_EPOCH) / self::SYNODIC);

        if ($this->newMoon($k) > $timestamp) {
            $k--;
        } elseif ($this->newMoon($k + 1) <= $timestamp) {
            $k++;
        }

        return $k;
    }

    /**
     * Refined new moon of a lunation (Newton steps on the elongation), memoised.
     */
    private function newMoon(int $k): float
    {
        if (isset($this->newMoons[$k])) {
            return $this->newMoons[$k];
        }

        $t = self::NEW_MOON_EPOCH + $k * self::SYNODIC;

        for ($i = 0; $i < 8; $i++) {
            $delta = $this->norm($this->elongation($t) + 180) - 180;
            $t -= $delta / self::RATE_ELONGATION * 86400;

            if (abs($delta) < 0.0002) {
                break;
            }
        }

        return $this->newMoons[$k] = $t;
    }

    /**
     * Samvatsara of the 60-year cycle; the lunar year begins on Chaitra Shukla Pratipada.
     */
    private function samvatsara(int $masaIndex, CarbonImmutable $civil): string
    {
        $year = $civil->year;

        if ($masaIndex >= 9 && $civil->month <= 5) {
            $year--;
        }

        return self::SAMVATSARAS[(($year - 1987) % 60 + 60) % 60];
    }

    /**
     * Daily time windows from sunrise/sunset (eighth-of-day method; Abhijit is the 8th of 15 muhurtas).
     *
     * @return list<array{kind: string, name: string, starts: string, ends: string, note?: string}>
     */
    private function windows(float $sunrise, float $sunset, float $nextSunrise, int $weekday, string $timezone): array
    {
        $eighth = ($sunset - $sunrise) / 8;
        $muhurta = ($sunset - $sunrise) / 15;
        $nightMuhurta = ($nextSunrise - $sunset) / 15;
        $part = fn (string $key): array => [
            $sunrise + (self::DAY_EIGHTHS[$key][$weekday] - 1) * $eighth,
            $sunrise + self::DAY_EIGHTHS[$key][$weekday] * $eighth,
        ];

        $windows = [
            ['kind' => 'auspicious', 'name' => 'Brahma muhurtham', 'starts' => $this->clock($sunrise - 2 * $nightMuhurta, $timezone), 'ends' => $this->clock($sunrise - $nightMuhurta, $timezone)],
            [
                'kind' => 'auspicious',
                'name' => 'Abhijit muhurtham',
                'starts' => $this->clock($sunrise + 7 * $muhurta, $timezone),
                'ends' => $this->clock($sunrise + 8 * $muhurta, $timezone),
                ...($weekday === 3 ? ['note' => 'Traditionally not observed on Wednesdays.'] : []),
            ],
        ];

        foreach (['rahu' => 'Rahu kalam', 'yamagandam' => 'Yamagandam', 'gulika' => 'Gulika kalam'] as $key => $name) {
            [$start, $end] = $part($key);
            $windows[] = ['kind' => 'inauspicious', 'name' => $name, 'starts' => $this->clock($start, $timezone), 'ends' => $this->clock($end, $timezone)];
        }

        return $windows;
    }

    /**
     * Moonrise during the civil day, if any: hourly altitude scan, then bisection to ~30 seconds.
     */
    private function moonrise(CarbonImmutable $civil, float $lat, float $lng): ?float
    {
        $threshold = 0.125;
        $start = (float) $civil->getTimestamp();
        $previous = $this->moonAltitude($start, $lat, $lng);

        for ($t = $start + 3600; $t <= $start + 86400; $t += 3600) {
            $altitude = $this->moonAltitude($t, $lat, $lng);

            if ($previous < $threshold && $altitude >= $threshold) {
                $low = $t - 3600;
                $high = $t;

                while ($high - $low > 30) {
                    $mid = ($low + $high) / 2;

                    if ($this->moonAltitude($mid, $lat, $lng) < $threshold) {
                        $low = $mid;
                    } else {
                        $high = $mid;
                    }
                }

                return $high;
            }

            $previous = $altitude;
        }

        return null;
    }

    private function moonAltitude(float $timestamp, float $lat, float $lng): float
    {
        $jd = $this->julianDay($timestamp);
        $t = ($jd - 2451545.0) / 36525;
        $lambda = $this->moonLongitude($timestamp);
        $beta = $this->moonLatitude($t);
        $epsilon = 23.4393 - 0.013 * $t;

        $ra = rad2deg(atan2($this->sin($lambda) * $this->cos($epsilon) - tan(deg2rad($beta)) * $this->sin($epsilon), $this->cos($lambda)));
        $dec = rad2deg(asin($this->sin($beta) * $this->cos($epsilon) + $this->cos($beta) * $this->sin($epsilon) * $this->sin($lambda)));
        $gmst = $this->norm(280.46061837 + 360.98564736629 * ($jd - 2451545.0));
        $hourAngle = $this->norm($gmst + $lng - $ra);

        return rad2deg(asin($this->sin($lat) * $this->sin($dec) + $this->cos($lat) * $this->cos($dec) * $this->cos($hourAngle)));
    }

    /**
     * Moon–Sun elongation in degrees [0, 360).
     */
    private function elongation(float $timestamp): float
    {
        return $this->norm($this->moonLongitude($timestamp) - $this->sunLongitude($timestamp));
    }

    /**
     * Apparent geocentric ecliptic longitude of the Sun (Meeus ch. 25, low precision).
     */
    private function sunLongitude(float $timestamp): float
    {
        $t = ($this->julianDay($timestamp) - 2451545.0) / 36525;
        $l0 = 280.46646 + 36000.76983 * $t + 0.0003032 * $t * $t;
        $m = 357.52911 + 35999.05029 * $t - 0.0001537 * $t * $t;
        $c = (1.914602 - 0.004817 * $t - 0.000014 * $t * $t) * $this->sin($m)
            + (0.019993 - 0.000101 * $t) * $this->sin(2 * $m)
            + 0.000289 * $this->sin(3 * $m);
        $omega = 125.04 - 1934.136 * $t;

        return $this->norm($l0 + $c - 0.00569 - 0.00478 * $this->sin($omega));
    }

    /**
     * Geocentric ecliptic longitude of the Moon (Meeus ch. 47, principal periodic terms).
     */
    private function moonLongitude(float $timestamp): float
    {
        $t = ($this->julianDay($timestamp) - 2451545.0) / 36525;
        [$lp, $d, $m, $mp, $f, $e] = $this->lunarArguments($t);

        $terms = [
            [0, 0, 1, 0, 6288774], [2, 0, -1, 0, 1274027], [2, 0, 0, 0, 658314], [0, 0, 2, 0, 213618],
            [0, 1, 0, 0, -185116], [0, 0, 0, 2, -114332], [2, 0, -2, 0, 58793], [2, -1, -1, 0, 57066],
            [2, 0, 1, 0, 53322], [2, -1, 0, 0, 45758], [0, 1, -1, 0, -40923], [1, 0, 0, 0, -34720],
            [0, 1, 1, 0, -30383], [2, 0, 0, -2, 15327], [0, 0, 1, 2, -12528], [0, 0, 1, -2, 10980],
            [4, 0, -1, 0, 10675], [0, 0, 3, 0, 10034], [4, 0, -2, 0, 8548], [2, 1, -1, 0, -7888],
            [2, 1, 0, 0, -6766], [1, 0, -1, 0, -5163], [1, 1, 0, 0, 4987], [2, -1, 1, 0, 4036],
            [2, 0, 2, 0, 3994], [4, 0, 0, 0, 3861], [2, 0, -3, 0, 3665], [0, 1, -2, 0, -2689],
            [2, 0, -1, 2, -2602], [2, -1, -2, 0, 2390], [1, 0, 1, 0, -2348], [2, -2, 0, 0, 2236],
            [0, 1, 2, 0, -2120], [0, 2, 0, 0, -2069],
        ];

        $sum = 0.0;

        foreach ($terms as [$cd, $cm, $cmp, $cf, $coefficient]) {
            $factor = abs($cm) === 1 ? $e : (abs($cm) === 2 ? $e * $e : 1.0);
            $sum += $coefficient * $factor * $this->sin($cd * $d + $cm * $m + $cmp * $mp + $cf * $f);
        }

        $omega = 125.04 - 1934.136 * $t;

        return $this->norm($lp + $sum / 1_000_000 - 0.00478 * $this->sin($omega));
    }

    private function moonLatitude(float $t): float
    {
        [, $d, $m, $mp, $f] = $this->lunarArguments($t);

        $terms = [
            [0, 0, 0, 1, 5128122], [0, 0, 1, 1, 280602], [0, 0, 1, -1, 277693], [2, 0, 0, -1, 173237],
            [2, 0, -1, 1, 55413], [2, 0, -1, -1, 46271], [2, 0, 0, 1, 32573], [0, 0, 2, 1, 17198],
            [2, 0, 1, -1, 9266], [0, 0, 2, -1, 8822],
        ];

        $sum = 0.0;

        foreach ($terms as [$cd, $cm, $cmp, $cf, $coefficient]) {
            $sum += $coefficient * $this->sin($cd * $d + $cm * $m + $cmp * $mp + $cf * $f);
        }

        return $sum / 1_000_000;
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}
     */
    private function lunarArguments(float $t): array
    {
        return [
            $this->norm(218.3164477 + 481267.88123421 * $t),
            $this->norm(297.8501921 + 445267.1114034 * $t),
            $this->norm(357.5291092 + 35999.0502909 * $t),
            $this->norm(134.9633964 + 477198.8675055 * $t),
            $this->norm(93.2720950 + 483202.0175233 * $t),
            1 - 0.002516 * $t,
        ];
    }

    private function siderealSun(float $timestamp): float
    {
        return $this->norm($this->sunLongitude($timestamp) - $this->ayanamsa($timestamp));
    }

    private function siderealMoon(float $timestamp): float
    {
        return $this->norm($this->moonLongitude($timestamp) - $this->ayanamsa($timestamp));
    }

    /**
     * Lahiri (Chitrapaksha) ayanamsa, linear approximation around J2000.
     */
    private function ayanamsa(float $timestamp): float
    {
        return 23.85306 + ($this->julianDay($timestamp) - 2451545.0) / 365.25 * (50.2788 / 3600);
    }

    private function julianDay(float $timestamp): float
    {
        return $timestamp / 86400 + 2440587.5;
    }

    private function timestampFromJd(float $jd): float
    {
        return ($jd - 2440587.5) * 86400;
    }

    private function clock(float $timestamp, string $timezone): string
    {
        return CarbonImmutable::createFromTimestamp((int) round($timestamp / 60) * 60, $timezone)->format('H:i:s');
    }

    /**
     * Transition time rounded up to the minute, so an element never "ends" before it has.
     */
    private function iso(float $timestamp, string $timezone): string
    {
        return CarbonImmutable::createFromTimestamp((int) ceil($timestamp / 60) * 60, $timezone)->toIso8601String();
    }

    private function norm(float $degrees): float
    {
        $value = fmod($degrees, 360.0);

        return $value < 0 ? $value + 360.0 : $value;
    }

    private function sin(float $degrees): float
    {
        return sin(deg2rad($degrees));
    }

    private function cos(float $degrees): float
    {
        return cos(deg2rad($degrees));
    }
}
