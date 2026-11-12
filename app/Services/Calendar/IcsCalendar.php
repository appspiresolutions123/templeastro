<?php

namespace App\Services\Calendar;

use Carbon\CarbonInterface;

/**
 * Minimal RFC 5545 writer: CRLF line endings, content lines folded at 75 octets without
 * splitting UTF-8 characters, TEXT escaping, UTC date-times (Z) and VALUE=DATE all-day
 * events with an exclusive end date.
 */
class IcsCalendar
{
    /**
     * Maximum octets per physical line, excluding the CRLF.
     */
    private const LINE_OCTETS = 75;

    /**
     * Events added to the calendar.
     *
     * @var list<list<string>>
     */
    private array $events = [];

    /**
     * Create a new calendar.
     */
    public function __construct(private string $name) {}

    /**
     * Add a timed event. Times are converted to UTC.
     */
    public function addTimedEvent(string $uid, string $summary, CarbonInterface $start, CarbonInterface $end, ?string $description = null, ?string $location = null, ?string $url = null): self
    {
        $this->events[] = $this->event($uid, $summary, [
            'DTSTART:'.$this->utc($start),
            'DTEND:'.$this->utc($end),
        ], $description, $location, $url);

        return $this;
    }

    /**
     * Add an all-day event spanning the inclusive civil dates given.
     */
    public function addAllDayEvent(string $uid, string $summary, CarbonInterface $firstDay, ?CarbonInterface $lastDay = null, ?string $description = null, ?string $location = null, ?string $url = null): self
    {
        $exclusiveEnd = ($lastDay ?? $firstDay)->copy()->startOfDay()->addDay();

        $this->events[] = $this->event($uid, $summary, [
            'DTSTART;VALUE=DATE:'.$firstDay->format('Ymd'),
            'DTEND;VALUE=DATE:'.$exclusiveEnd->format('Ymd'),
        ], $description, $location, $url);

        return $this;
    }

    /**
     * Render the calendar as an iCalendar string.
     */
    public function render(): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Temple Astro//Calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($this->name),
            'X-WR-TIMEZONE:Asia/Kolkata',
        ];

        foreach ($this->events as $event) {
            array_push($lines, ...$event);
        }

        $lines[] = 'END:VCALENDAR';

        return implode('', array_map(fn (string $line): string => self::fold($line)."\r\n", $lines));
    }

    /**
     * Escape a TEXT value: backslash, semicolon, comma and newlines (RFC 5545 §3.3.11).
     */
    public static function escape(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return strtr($value, ['\\' => '\\\\', ';' => '\\;', ',' => '\\,', "\n" => '\\n']);
    }

    /**
     * Fold a content line so no physical line exceeds 75 octets; continuation lines start
     * with a single space, which counts towards their length.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= self::LINE_OCTETS) {
            return $line;
        }

        $parts = [];
        $current = '';
        $limit = self::LINE_OCTETS;

        foreach (mb_str_split($line) as $character) {
            if (strlen($current) + strlen($character) > $limit) {
                $parts[] = $current;
                $current = '';
                $limit = self::LINE_OCTETS - 1;
            }

            $current .= $character;
        }

        $parts[] = $current;

        return implode("\r\n ", $parts);
    }

    /**
     * Build one VEVENT block.
     *
     * @param  list<string>  $timing
     * @return list<string>
     */
    private function event(string $uid, string $summary, array $timing, ?string $description, ?string $location, ?string $url): array
    {
        $lines = [
            'BEGIN:VEVENT',
            'UID:'.self::escape($uid),
            'DTSTAMP:'.$this->utc(now()),
            ...$timing,
            'SUMMARY:'.self::escape($summary),
        ];

        if (filled($description)) {
            $lines[] = 'DESCRIPTION:'.self::escape((string) $description);
        }

        if (filled($location)) {
            $lines[] = 'LOCATION:'.self::escape((string) $location);
        }

        if (filled($url)) {
            $lines[] = 'URL:'.$url;
        }

        $lines[] = 'TRANSP:'.(str_contains($timing[0], 'VALUE=DATE') ? 'TRANSPARENT' : 'OPAQUE');
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    /**
     * Format a moment as a UTC date-time.
     */
    private function utc(CarbonInterface $moment): string
    {
        return $moment->copy()->utc()->format('Ymd\THis\Z');
    }
}
