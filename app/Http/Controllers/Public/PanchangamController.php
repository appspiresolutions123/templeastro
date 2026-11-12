<?php

namespace App\Http\Controllers\Public;

use App\Enums\ReminderKind;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Services\Ecosystem\CrossLinks;
use App\Services\Ecosystem\PanchangamSuggestions;
use App\Services\Public\RelatedContent;
use App\Services\Public\Seo;
use App\Services\Reminders\ReminderSubscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C S01–S03 — Panchangam for an explicit city and civil date. "Today" comes from the selected
 * city's timezone; missing records render an unavailable state, never a fabricated value.
 */
class PanchangamController extends Controller
{
    public function index(Request $request): RedirectResponse|Response
    {
        $selected = RelatedContent::selectedCity($request);
        $city = $selected?->is_panchangam_supported
            ? $selected
            : City::query()->where('is_panchangam_supported', true)->orderBy('sort')->first();

        if (! $city) {
            return $this->render(null, now()->toDateString(), 'unsupported_city');
        }

        return to_route('panchangam.show', ['city' => $city->slug, 'date' => now($city->timezone)->toDateString()]);
    }

    public function show(string $locale, string $city, string $date): Response
    {
        $cityModel = City::query()->where('slug', $city)->firstOrFail();

        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)), 404);

        if (! $cityModel->is_panchangam_supported) {
            return $this->render($cityModel, $date, 'unsupported_city');
        }

        $day = PanchangamDay::query()
            ->with(['city', 'reviewer'])
            ->where('city_id', $cityModel->id)
            ->whereDate('date', $date)
            ->where('status', 'published')
            ->first();

        if ($day) {
            return $this->render($cityModel, $date, null, $day);
        }

        $range = $this->range($cityModel);
        $outside = $range['from'] === null || $date < $range['from'] || $date > $range['to'];

        return $this->render($cityModel, $date, $outside ? 'outside_range' : 'no_record');
    }

    private function render(?City $city, string $date, ?string $reason, ?PanchangamDay $day = null): Response
    {
        $range = $city ? $this->range($city) : ['from' => null, 'to' => null];
        $timezone = $city?->timezone ?? 'Asia/Kolkata';
        $civil = CarbonImmutable::parse($date, $timezone);
        $cityName = $city ? (string) $city->translated('name') : '';

        return Inertia::render('public/panchangam/Show', [
            'seo' => Seo::make(
                $city ? __('Panchangam for :city on :date', ['city' => $cityName, 'date' => $civil->translatedFormat('j F Y')]) : __('Panchangam'),
                $day
                    ? __('Tithi :tithi, nakshatra :nakshatra. Sunrise, sunset, transitions and daily windows for :city with timezone, convention and source.', ['tithi' => $day->tithi['name'] ?? '', 'nakshatra' => $day->nakshatra['name'] ?? '', 'city' => $cityName])
                    : __('Daily Panchangam is published only for reviewed city and date combinations.'),
                ['noindex' => $day === null],
            ),
            'panchangamCity' => $city?->toSummary(),
            'date' => $civil->toDateString(),
            'today' => now($timezone)->toDateString(),
            'prevDate' => $civil->subDay()->toDateString(),
            'nextDate' => $civil->addDay()->toDateString(),
            'day' => $day?->toDetail(),
            'reason' => $reason,
            'range' => $range,
            'supportedCities' => $this->supportedCities(),
            'allCities' => City::query()->orderBy('sort')->get()->map->toSummary()->values(),
            'festivals' => $this->festivalsOn($civil->toDateString()),
            'month' => $city?->is_panchangam_supported ? $this->monthCalendar($city, $civil) : null,
            'auspiciousFor' => $day ? app(PanchangamSuggestions::class)->for($day, $city?->is_service_zone ? $city->id : null) : [],
            'muhurthamServices' => app(CrossLinks::class)->muhurthamServices(),
            'reminder' => $city?->is_panchangam_supported ? app(ReminderSubscriptions::class)->statusFor(request()->user(), ReminderKind::Panchangam, null, $city) : null,
            'upcomingFestivals' => $reason ? FestivalOccurrence::query()->published()->where('is_primary', true)
                ->where('starts_on', '>=', now()->toDateString())->with('festival')->orderBy('starts_on')->limit(3)->get()->map->toCard()->values() : [],
        ]);
    }

    /**
     * Supported cities with their published date ranges.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function supportedCities(): Collection
    {
        return City::query()
            ->where('is_panchangam_supported', true)
            ->orderBy('sort')
            ->get()
            ->map(fn (City $city): array => [...$city->toSummary(), 'range' => $this->range($city), 'today' => now($city->timezone)->toDateString()])
            ->values();
    }

    /**
     * @return array{from: string|null, to: string|null}
     */
    private function range(City $city): array
    {
        $query = PanchangamDay::query()->where('city_id', $city->id)->where('status', 'published');
        $from = (clone $query)->min('date');
        $to = (clone $query)->max('date');

        return [
            'from' => $from ? substr((string) $from, 0, 10) : null,
            'to' => $to ? substr((string) $to, 0, 10) : null,
        ];
    }

    /**
     * Month overview for the calendar view: the tithi of every published day and the festivals
     * that fall on it. Days without a reviewed record are left empty, never estimated.
     *
     * @return array{month: string, days: list<array{date: string, tithi: string|null, paksha: string|null, nakshatra: string|null, festivals: list<array{name: string, slug: string, year: int, period: bool}>}>}
     */
    private function monthCalendar(City $city, CarbonImmutable $civil): array
    {
        $first = $civil->startOfMonth();
        $last = $civil->endOfMonth();

        $records = PanchangamDay::query()
            ->where('city_id', $city->id)
            ->where('status', 'published')
            ->whereDate('date', '>=', $first->toDateString())
            ->whereDate('date', '<=', $last->toDateString())
            ->get(['date', 'tithi', 'paksha', 'nakshatra'])
            ->keyBy(fn (PanchangamDay $day) => $day->date->toDateString());

        $occurrences = FestivalOccurrence::query()
            ->published()
            ->where('is_primary', true)
            ->whereHas('festival', fn (Builder $q) => $q->where('status', 'published'))
            ->whereDate('starts_on', '<=', $last->toDateString())
            ->where(fn (Builder $q) => $q->whereDate('ends_on', '>=', $first->toDateString())
                ->orWhere(fn (Builder $inner) => $inner->whereNull('ends_on')->whereDate('starts_on', '>=', $first->toDateString())))
            ->with('festival')
            ->orderBy('starts_on')
            ->get();

        $days = [];

        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $date = $day->toDateString();
            $record = $records->get($date);

            $days[] = [
                'date' => $date,
                'tithi' => $record && filled($record->tithi['name'] ?? null) ? __((string) $record->tithi['name']) : null,
                'paksha' => $record?->paksha ? __($record->paksha) : null,
                'nakshatra' => $record && filled($record->nakshatra['name'] ?? null) ? __((string) $record->nakshatra['name']) : null,
                'festivals' => $occurrences
                    ->filter(fn (FestivalOccurrence $o) => $o->starts_on->toDateString() <= $date && ($o->ends_on ?? $o->starts_on)->toDateString() >= $date)
                    ->map(fn (FestivalOccurrence $o) => [
                        'name' => (string) $o->festival?->translated('name'),
                        'slug' => (string) $o->festival?->slug,
                        'year' => (int) $o->year,
                        'period' => $o->ends_on !== null && $o->starts_on->diffInDays($o->ends_on) > 3,
                    ])->values()->all(),
            ];
        }

        return ['month' => $first->format('Y-m'), 'days' => $days];
    }

    /**
     * Published occurrences covering a civil date.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function festivalsOn(string $date): Collection
    {
        return FestivalOccurrence::query()
            ->published()
            ->whereHas('festival', fn (Builder $q) => $q->where('status', 'published'))
            ->whereDate('starts_on', '<=', $date)
            ->where(fn (Builder $q) => $q->whereDate('ends_on', '>=', $date)->orWhere(fn (Builder $inner) => $inner->whereNull('ends_on')->whereDate('starts_on', $date)))
            ->with('festival')
            ->orderByDesc('is_primary')
            ->get()
            ->map->toCard()
            ->values();
    }
}
