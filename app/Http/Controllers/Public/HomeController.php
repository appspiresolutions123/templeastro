<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\City;
use App\Models\FestivalOccurrence;
use App\Models\HelpArticle;
use App\Models\PanchangamDay;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use App\Services\Content\HomepageSections;
use App\Services\Pilgrimage\PilgrimageCatalog;
use App\Services\Public\RelatedContent;
use App\Services\Public\Seo;
use App\Services\Reviews\PublicReviews;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H S01 — home. CMS placements drive hero copy, background videos and featured items; empty
 * modules are hidden by sending empty lists (reviews stay empty until three are approved), and
 * daily data shows an explicit unavailable state (REQ H02).
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, PilgrimageCatalog $pilgrimages, PublicReviews $reviews): Response
    {
        $city = RelatedContent::selectedCity($request);
        $sections = collect(HomepageSections::present())->keyBy('key');
        $picked = fn (string $key): array => array_map('intval', $sections->get($key)['items'] ?? []);

        return Inertia::render('public/Home', [
            'seo' => Seo::make(__('Poojas, astrology, Vastu, temples and Panchangam'), __('Book poojas, astrology and Vastu appointments with verified providers, and read reviewed temple, Panchangam and festival information.'), [
                'json_ld' => [[
                    '@type' => 'WebSite',
                    'name' => config('app.name'),
                    'url' => url('/'.app()->getLocale()),
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => url('/'.app()->getLocale().'/search').'?q={query}',
                        'query-input' => 'required name=query',
                    ],
                ]],
            ]),
            'sections' => $sections->values(),
            'hero' => [
                'eyebrow' => $sections->get('hero')['eyebrow'] ?? null,
                'title' => $sections->get('hero')['title'] ?? null,
                'subtitle' => $sections->get('hero')['subtitle'] ?? null,
            ],
            'selectedCity' => $city?->toSummary(),
            'serviceZones' => City::query()->serviceZones()->orderBy('sort')->get()->map->toSummary(),
            'panchangam' => $this->panchangam($city),
            'festivals' => FestivalOccurrence::query()
                ->published()
                ->where('is_primary', true)
                ->where(fn (Builder $q) => $q->where('starts_on', '>=', now()->toDateString())->orWhere('ends_on', '>=', now()->toDateString()))
                ->whereHas('festival', fn (Builder $q) => $q->where('status', 'published'))
                ->with('festival')
                ->orderBy('starts_on')
                ->limit(4)
                ->get()
                ->map->toCard(),
            'services' => $this->featured([], Service::query()->published()->with('category'), 'is_featured', 6),
            'temples' => $this->featured($picked('temples'), Temple::query()->published()->with('city'), null, 4),
            'articles' => $picked('library')
                ? $this->featured($picked('library'), Article::query()->published()->with('category'), null, 3)
                : Article::query()->published()->with('category')->latest('published_at')->limit(3)->get()->map->toCard(),
            'astrologers' => $this->astrologers($picked('consult')),
            'astrologyServices' => Service::query()->published()->where('domain', ServiceDomain::Astrology)->with('category')->orderBy('price_minor')->get()->map->toCard(),
            'poojaServices' => $picked('poojas')
                ? $this->featured($picked('poojas'), Service::query()->published()->where('domain', ServiceDomain::Pooja)->with('category'), null, 6)
                : Service::query()->published()->where('domain', ServiceDomain::Pooja)->with('category')->orderByDesc('is_featured')->orderBy('id')->limit(6)->get()->map->toCard(),
            'vastuServices' => Service::query()->published()->where('domain', ServiceDomain::Vastu)->with('category')->orderBy('id')->get()->map->toCard(),
            'marquee' => Service::query()->published()->orderBy('title')->get()->toBase()->map(fn (Service $service) => (string) $service->translated('title'))
                ->merge(FestivalOccurrence::query()->published()->with('festival')->where('year', now()->year)->get()->map(fn (FestivalOccurrence $occurrence) => (string) $occurrence->festival?->translated('name')))
                ->filter()->unique()->values(),
            'stats' => [
                'providers' => Provider::query()->bookable()->where('type', '!=', ProviderType::TourOperator)->count(),
                'services' => Service::query()->published()->count(),
                'temples' => Temple::query()->published()->count(),
                'cities' => City::query()->serviceZones()->count(),
                'articles' => Article::query()->published()->count(),
            ],
            'pilgrimagePackages' => ($sections->get('pilgrimage')['visible'] ?? false) ? $pilgrimages->featured(3) : [],
            'reviews' => ($sections->get('reviews')['visible'] ?? false) ? $reviews->forHomepage(6) : [],
            'help' => HelpArticle::query()->published()->orderBy('sort')->limit(4)->get()
                ->map(fn (HelpArticle $article): array => ['title' => $article->translated('title'), 'slug' => $article->slug, 'summary' => $article->translated('summary')]),
        ]);
    }

    /**
     * Bookable astrologers with the fixed session packages they offer (no per-minute pricing),
     * optionally limited to and ordered by the homepage selection.
     *
     * @param  list<int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    private function astrologers(array $ids = []): Collection
    {
        $astrologers = Provider::query()
            ->bookable()
            ->where('type', ProviderType::Astrologer)
            ->with(['city', 'services' => fn ($q) => $q->published()->orderBy('price_minor')])
            ->orderByDesc('experience_years')
            ->get()
            ->map(function (Provider $provider): array {
                $from = $provider->services->whereNotNull('price_minor')->min('price_minor');

                return [
                    ...$provider->toCard(),
                    'packages' => $provider->services->map(fn (Service $service): array => [
                        'id' => $service->id,
                        'title' => $service->translated('title'),
                        'slug' => $service->slug,
                        'duration_minutes' => $service->duration_minutes,
                        'price_label' => $service->priceLabel(),
                    ])->values(),
                    'from_price' => $from ? Money::format((int) $from) : null,
                ];
            });

        if ($ids === []) {
            return $astrologers->values();
        }

        return $astrologers->filter(fn (array $a): bool => in_array($a['id'], $ids, true))
            ->sortBy(fn (array $a): int|false => array_search($a['id'], $ids, true))
            ->values();
    }

    /**
     * Selection-ordered published items; featuring never overrides a paused or draft status.
     *
     * @param  list<int>  $selected
     * @param  Builder<Service>|Builder<Temple>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private function featured(array $selected, Builder $query, ?string $flag, int $limit): Collection
    {
        $ids = collect($selected)->map(fn ($item): int => (int) $item)->filter()->values();

        if ($ids->isNotEmpty()) {
            return (clone $query)->whereKey($ids)->get()
                ->sortBy(fn ($model): int|false => $ids->search($model->getKey()))
                ->take($limit)
                ->map->toCard()
                ->values();
        }

        return $query
            ->when($flag, fn (Builder $q) => $q->where($flag, true))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map->toCard();
    }

    /**
     * Today's reviewed record for the selected city, or an explicit reason it is unavailable.
     *
     * @return array<string, mixed>
     */
    private function panchangam(?City $city): array
    {
        if (! $city) {
            return ['status' => 'unavailable', 'reason' => 'no_city', 'city' => null, 'date' => now()->toDateString(), 'day' => null];
        }

        $today = now($city->timezone)->toDateString();

        if (! $city->is_panchangam_supported) {
            return ['status' => 'unavailable', 'reason' => 'unsupported_city', 'city' => $city->toSummary(), 'date' => $today, 'day' => null];
        }

        $day = PanchangamDay::query()
            ->with(['city', 'reviewer'])
            ->where('city_id', $city->id)
            ->whereDate('date', $today)
            ->where('status', 'published')
            ->first();

        return $day
            ? ['status' => 'available', 'reason' => null, 'city' => $city->toSummary(), 'date' => $today, 'day' => $day->toDetail()]
            : ['status' => 'unavailable', 'reason' => 'no_record', 'city' => $city->toSummary(), 'date' => $today, 'day' => null];
    }
}
