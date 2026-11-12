<?php

namespace App\Http\Controllers\Public;

use App\Enums\ReminderKind;
use App\Http\Controllers\Controller;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Models\User;
use App\Services\Ecosystem\CrossLinks;
use App\Services\Public\RelatedContent;
use App\Services\Public\SearchAliases;
use App\Services\Public\Seo;
use App\Services\Reminders\ReminderSubscriptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F S01–S03 — festival calendar/list by year with search, region, tradition and deity filters, and occurrence
 * detail with every published regional variant labelled. Past years stay as historical records.
 */
class FestivalController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->year($request, app()->getLocale(), (string) now()->year, true);
    }

    public function year(Request $request, string $locale, string $year, bool $isRoot = false): Response
    {
        abort_unless(preg_match('/^\d{4}$/', $year), 404);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'region' => ['nullable', 'string', 'max:48'],
            'tradition' => ['nullable', 'string', 'max:48'],
            'deity' => ['nullable', 'string', 'max:80'],
            'view' => ['nullable', 'in:list,grid'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $yearNumber = (int) $year;
        $search = trim((string) ($filters['q'] ?? ''));
        $base = FestivalOccurrence::query()
            ->published()
            ->whereHas('festival', fn (Builder $q) => $q->where('status', 'published'));

        $years = (clone $base)->distinct()->orderBy('year')->pluck('year')->map(fn ($value): int => (int) $value)->values();

        $occurrences = (clone $base)
            ->where('year', $yearNumber)
            ->when($filters['region'] ?? null, fn (Builder $q, string $region) => $q->where('region', $region))
            ->when($filters['tradition'] ?? null, fn (Builder $q, string $tradition) => $q->where('convention', $tradition))
            ->when($filters['deity'] ?? null, fn (Builder $q, string $deity) => $q->whereHas('festival', fn (Builder $f) => $f->where('deity', $deity)))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('festival', fn (Builder $f) => SearchAliases::constrain($f, $search, ['festivals.name', 'festivals.slug', 'festivals.deity', 'festivals.summary'])))
            ->with('festival')
            ->orderBy('starts_on')
            ->orderByDesc('is_primary')
            ->get();

        $inYear = (clone $base)->where('year', $yearNumber);
        $hasFilters = filled($filters['region'] ?? null) || filled($filters['tradition'] ?? null) || filled($filters['deity'] ?? null) || $search !== '';

        return Inertia::render('public/festivals/Index', [
            'seo' => Seo::make(
                $isRoot ? __('Festival calendar') : __('Festivals in :year', ['year' => $yearNumber]),
                __('Reviewed festival and observance dates for :year with regional variants, conventions and sources.', ['year' => $yearNumber]),
                ['noindex' => $hasFilters || $occurrences->isEmpty(), 'path' => $isRoot ? null : $request->path()],
            ),
            'year' => $yearNumber,
            'currentYear' => now()->year,
            'isRoot' => $isRoot,
            'years' => $years,
            'occurrences' => $occurrences->map->toCard()->values(),
            'filters' => [
                'q' => $search,
                'region' => $filters['region'] ?? null,
                'deity' => $filters['deity'] ?? null,
                'tradition' => $filters['tradition'] ?? null,
                'view' => $filters['view'] ?? 'list',
                'month' => isset($filters['month']) ? (int) $filters['month'] : null,
            ],
            'regions' => (clone $inYear)->distinct()->orderBy('region')->pluck('region')->values(),
            'traditions' => (clone $inYear)->whereNotNull('convention')->distinct()->orderBy('convention')->pluck('convention')->values(),
            'deities' => Festival::query()->where('status', 'published')->whereNotNull('deity')
                ->whereHas('occurrences', fn (Builder $q) => $q->published()->where('year', $yearNumber))
                ->distinct()->orderBy('deity')->pluck('deity')->values(),
            'coverage' => [
                'from' => $years->first(),
                'to' => $years->last(),
                'supported' => $years->contains($yearNumber),
            ],
            'today' => now()->toDateString(),
        ]);
    }

    public function show(Request $request, string $locale, string $year, string $slug, ReminderSubscriptions $reminders): Response
    {
        abort_unless(preg_match('/^\d{4}$/', $year), 404);

        $festival = Festival::query()->where('status', 'published')->where('slug', $slug)->firstOrFail();

        $occurrences = $festival->occurrences()
            ->published()
            ->where('year', (int) $year)
            ->orderByDesc('is_primary')
            ->orderBy('starts_on')
            ->get();

        abort_if($occurrences->isEmpty(), 404);

        $otherYears = $festival->occurrences()->published()->where('is_primary', true)->orderBy('year')->get(['year', 'starts_on'])
            ->unique('year')
            ->map(fn (FestivalOccurrence $occurrence): array => ['year' => (int) $occurrence->year, 'starts_on' => $occurrence->starts_on->toDateString()])
            ->values();

        $reviewers = User::query()->whereKey($occurrences->pluck('reviewed_by')->filter()->unique())->pluck('name', 'id');
        $related = app(CrossLinks::class)->forFestival($festival);
        $relatedServices = $related['services_curated'] ? $related['services'] : RelatedContent::services([$festival->deity], 3);
        $name = (string) $festival->translated('name');
        $hasPassed = $occurrences->every(fn (FestivalOccurrence $o): bool => ($o->ends_on ?? $o->starts_on)->isBefore(now()->startOfDay()));

        return Inertia::render('public/festivals/Show', [
            'seo' => Seo::make($name.' '.$year, $festival->translated('summary'), [
                'type' => 'article',
                'json_ld' => [Seo::breadcrumbs([
                    ['label' => __('Festivals'), 'href' => '/'.$locale.'/festivals'],
                    ['label' => (string) $year, 'href' => '/'.$locale.'/festivals/'.$year],
                    ['label' => $name],
                ])],
            ]),
            'festival' => [
                'id' => $festival->id,
                'name' => $name,
                'slug' => $festival->slug,
                'deity' => $festival->translated('deity'),
                'summary' => $festival->translated('summary'),
                'significance' => $festival->translated('significance'),
                'observances' => $festival->translated('observances') ?? [],
                'accent' => $festival->accent,
                'image_url' => $festival->image_path ? asset($festival->image_path) : null,
                'is_fallback' => $locale !== 'en' && ! ($festival->hasApprovedTranslation() && filled($festival->translations[$locale]['significance'] ?? null)),
            ],
            'year' => (int) $year,
            'currentYear' => now()->year,
            'isHistoricalYear' => (int) $year < now()->year,
            'hasPassed' => $hasPassed,
            'occurrences' => $occurrences->map(fn (FestivalOccurrence $occurrence): array => [
                ...$occurrence->toCard(),
                'sources' => collect($occurrence->sources ?? [])->map(fn ($source): array => is_array($source)
                    ? ['label' => (string) ($source['label'] ?? ''), 'url' => $source['url'] ?? null, 'checked_at' => $source['checked_at'] ?? null]
                    : ['label' => (string) $source, 'url' => null, 'checked_at' => null])->values(),
                'reviewer' => $reviewers[$occurrence->reviewed_by] ?? null,
                'reviewed_at' => $occurrence->reviewed_at?->toDateString(),
            ])->values(),
            'otherYears' => $otherYears,
            'relatedArticles' => $related['articles_curated'] ? $related['articles'] : RelatedContent::articles([$festival->slug, $festival->deity], 3),
            'relatedServices' => $relatedServices,
            'relatedTemples' => $related['temples'],
            'templesSuggested' => $related['temples_suggested'],
            'servicesCurated' => $related['services_curated'],
            'panchangamLink' => $this->panchangamLink($request, $locale, $occurrences->first()),
            'reminder' => $reminders->statusFor($request->user(), ReminderKind::Festival, $festival),
            'hasUpcomingDate' => $festival->occurrences()->published()->whereDate('starts_on', '>=', now('Asia/Kolkata')->toDateString())->exists(),
        ]);
    }

    /**
     * Link to the Panchangam for the festival day in the visitor's city (or the first supported city).
     *
     * @return array{href: string, date: string, city: string, available: bool}|null
     */
    private function panchangamLink(Request $request, string $locale, FestivalOccurrence $occurrence): ?array
    {
        $city = app(CrossLinks::class)->panchangamCity(RelatedContent::selectedCity($request));

        if ($city === null) {
            return null;
        }

        $date = $occurrence->starts_on->toDateString();

        return [
            'href' => '/'.$locale.'/panchangam/'.$city->slug.'/'.$date,
            'date' => $date,
            'city' => (string) $city->translated('name'),
            'available' => PanchangamDay::query()->where('city_id', $city->id)->whereDate('date', $date)->where('status', 'published')->exists(),
        ];
    }
}
