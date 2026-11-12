<?php

namespace App\Http\Controllers\Services;

use App\Enums\ServiceDomain;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Services\Concerns\PresentsCatalog;
use App\Models\City;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Ecosystem\CrossLinks;
use App\Services\Public\SearchAliases;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pooja catalog, category landing and offer detail (P S01–S03, REQ P01).
 */
class PoojaController extends Controller
{
    use PresentsCatalog;

    public const BUDGETS = ['upto-2500', '2500-5000', '5000-plus', 'quote'];

    public const SORTS = ['featured', 'price-asc', 'price-desc', 'duration'];

    public const DURATIONS = ['under-1h', '1-2h', 'over-2h'];

    /**
     * Query value that lists offers regardless of city coverage.
     */
    public const ALL_CITIES = 'all';

    /**
     * Filterable pooja catalog with city coverage awareness.
     */
    public function index(Request $request, string $locale): Response
    {
        $categories = $this->domainCategories(ServiceDomain::Pooja);
        [$filters, $city, $restrictTo] = $this->catalogFilters($request, array_column($categories, 'slug'));

        $services = $this->catalogQuery($filters, $restrictTo)
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Service $service) => $this->serviceListing($service, $city));

        return Inertia::render('services/poojas/Index', [
            'services' => $services,
            'filters' => $filters,
            'facets' => $this->catalogFacets($categories),
            'coverageCity' => $city?->toSummary(),
            'defaultCity' => $this->selectedCity($request)?->slug,
            'matchesElsewhere' => $services->total() === 0 && $restrictTo !== null
                ? $this->catalogQuery($filters, null)->count()
                : null,
            'publishedCount' => Service::query()->published()->where('domain', ServiceDomain::Pooja)->count(),
        ]);
    }

    /**
     * Curated category introduction and matching offers, with the same filters as the catalog.
     */
    public function category(Request $request, string $locale, string $categorySlug): Response
    {
        $category = ServiceCategory::query()->where('domain', ServiceDomain::Pooja)->where('slug', $categorySlug)->firstOrFail();
        $categories = $this->domainCategories(ServiceDomain::Pooja);
        [$filters, $city, $restrictTo] = $this->catalogFilters($request, []);
        $filters['category'] = $category->slug;

        $services = $this->catalogQuery($filters, $restrictTo)
            ->get()
            ->map(fn (Service $service) => $this->serviceListing($service, $city))
            ->values();

        $priests = $category->services()->published()->with(['providers' => fn ($q) => $q->bookable()->with('city')])->get()
            ->flatMap(fn (Service $service) => $service->providers)
            ->unique('id')
            ->take(4)
            ->map->toCard()
            ->values();

        return Inertia::render('services/poojas/Category', [
            'category' => $category->toSummary(),
            'services' => $services,
            'filters' => $filters,
            'facets' => $this->catalogFacets($categories),
            'defaultCity' => $this->selectedCity($request)?->slug,
            'matchesElsewhere' => $services->isEmpty() && $restrictTo !== null
                ? $this->catalogQuery($filters, null)->count()
                : null,
            'categoryCount' => Service::query()->published()->where('service_category_id', $category->id)->count(),
            'priests' => $priests,
            'categories' => $categories,
            'coverageCity' => $city?->toSummary(),
        ]);
    }

    /**
     * Pooja offer detail with steps, inclusions, preparation, priests, policy and FAQ.
     */
    public function show(Request $request, string $locale, string $serviceSlug): Response
    {
        $service = $this->findPublicService(ServiceDomain::Pooja, $serviceSlug);
        $city = $this->selectedCity($request);

        return Inertia::render('services/ServiceShow', [
            'service' => $this->serviceDetail($service, $city),
            'providers' => $this->serviceProviders($service),
            'related' => Service::query()->published()->with('category')
                ->where('domain', ServiceDomain::Pooja)
                ->where('service_category_id', $service->service_category_id)
                ->whereKeyNot($service->id)
                ->limit(3)->get()
                ->map(fn (Service $s) => $this->serviceListing($s, $city))->values(),
            'coverageCity' => $city?->toSummary(),
            'reviews' => $this->serviceReviews($service),
            'nextAvailable' => $this->serviceNextAvailable($service),
            'savedDraft' => $this->savedDraft($service),
            'crossLinks' => app(CrossLinks::class)->forService($service),
        ]);
    }

    /**
     * Read the allowed catalog filters from the query string. Unknown values are ignored and
     * `q` is a free-text search over the offer title and summary (aliases such as puja/pooja match).
     *
     * The coverage city comes from `?city=` when it names a known city, otherwise from the
     * visitor's selected-city cookie; `?city=all` keeps the cookie city for labels but lists
     * offers regardless of coverage.
     *
     * @param  list<string>  $categorySlugs
     * @return array{0: array{q: string, category: string|null, mode: string|null, language: string|null, tradition: string|null, duration: string|null, budget: string|null, city: string|null, sort: string}, 1: City|null, 2: City|null}
     */
    private function catalogFilters(Request $request, array $categorySlugs): array
    {
        $requestedCity = $request->query('city');
        $urlCity = is_string($requestedCity) && $requestedCity !== self::ALL_CITIES
            ? City::query()->where('slug', $requestedCity)->first()
            : null;
        $showAllCities = $requestedCity === self::ALL_CITIES;
        $city = $urlCity ?? $this->selectedCity($request);

        $search = $request->query('q');

        $filters = [
            'q' => is_string($search) ? mb_substr(trim($search), 0, 80) : '',
            'category' => $this->allowedValue($request, 'category', $categorySlugs),
            'mode' => $this->allowedValue($request, 'mode', ['home', 'online']),
            'language' => $this->allowedValue($request, 'language', $this->catalogLanguages()),
            'tradition' => $this->allowedValue($request, 'tradition', $this->catalogTraditions()),
            'duration' => $this->allowedValue($request, 'duration', self::DURATIONS),
            'budget' => $this->allowedValue($request, 'budget', self::BUDGETS),
            'city' => $showAllCities ? self::ALL_CITIES : $city?->slug,
            'sort' => $this->allowedValue($request, 'sort', self::SORTS) ?? 'featured',
        ];

        return [$filters, $city, $showAllCities ? null : $city];
    }

    /**
     * Facets offered by the catalog filters.
     *
     * @param  list<array<string, mixed>>  $categories
     * @return array{categories: list<array<string, mixed>>, languages: list<string>, traditions: list<string>, cities: list<array{slug: string, name: string, is_service_zone: bool}>}
     */
    private function catalogFacets(array $categories): array
    {
        return [
            'categories' => $categories,
            'languages' => $this->catalogLanguages(),
            'traditions' => $this->catalogTraditions(),
            'cities' => City::query()->serviceZones()->orderBy('sort')->orderBy('name')->get()
                ->map(fn (City $c) => ['slug' => $c->slug, 'name' => $c->translated('name'), 'is_service_zone' => $c->is_service_zone])
                ->values()->all(),
        ];
    }

    /**
     * Languages offered across published poojas.
     *
     * @return list<string>
     */
    private function catalogLanguages(): array
    {
        return once(fn () => Service::query()->published()->where('domain', ServiceDomain::Pooja)->pluck('languages')
            ->flatten()->filter()->unique()->sort()->values()->all());
    }

    /**
     * Traditions recorded on published poojas.
     *
     * @return list<string>
     */
    private function catalogTraditions(): array
    {
        return once(fn () => Service::query()->published()->where('domain', ServiceDomain::Pooja)->whereNotNull('tradition')
            ->distinct()->orderBy('tradition')->pluck('tradition')->filter()->values()->all());
    }

    /**
     * Apply catalog filters and sort. With a coverage city, only offers bookable there remain:
     * home poojas whose service zone includes the city, or online poojas.
     *
     * @param  array{q: string, category: string|null, mode: string|null, language: string|null, tradition: string|null, duration: string|null, budget: string|null, city: string|null, sort: string}  $filters
     * @return Builder<Service>
     */
    private function catalogQuery(array $filters, ?City $restrictTo): Builder
    {
        $query = Service::query()->published()->with('category')->where('domain', ServiceDomain::Pooja)
            ->when($filters['q'] !== '', fn (Builder $q) => SearchAliases::constrain($q, $filters['q'], ['services.title', 'services.summary', 'services.slug']))
            ->when($filters['category'], fn (Builder $q, string $slug) => $q->whereHas('category', fn (Builder $c) => $c->where('slug', $slug)))
            ->when($filters['mode'], fn (Builder $q, string $mode) => $q->whereJsonContains('delivery_modes', $mode))
            ->when($filters['language'], fn (Builder $q, string $language) => $q->whereJsonContains('languages', $language))
            ->when($filters['tradition'], fn (Builder $q, string $tradition) => $q->where('tradition', $tradition))
            ->when($restrictTo, fn (Builder $q, City $city) => $q->where(fn (Builder $q) => $q
                ->whereJsonContains('delivery_modes', 'online')
                ->when($city->is_service_zone, fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q
                    ->whereJsonContains('delivery_modes', 'home')
                    ->whereJsonContains('service_city_ids', $city->id)))));

        match ($filters['duration']) {
            'under-1h' => $query->where('duration_minutes', '<', 60),
            '1-2h' => $query->whereBetween('duration_minutes', [60, 120]),
            'over-2h' => $query->where('duration_minutes', '>', 120),
            default => null,
        };

        match ($filters['budget']) {
            'upto-2500' => $query->where('pricing_type', 'fixed')->where('price_minor', '<=', 250000),
            '2500-5000' => $query->where('pricing_type', 'fixed')->whereBetween('price_minor', [250001, 500000]),
            '5000-plus' => $query->where('pricing_type', 'fixed')->where('price_minor', '>', 500000),
            'quote' => $query->where('pricing_type', 'quote'),
            default => null,
        };

        match ($filters['sort']) {
            'price-asc' => $query->orderByRaw('price_minor is null')->orderBy('price_minor'),
            'price-desc' => $query->orderByRaw('price_minor is null')->orderByDesc('price_minor'),
            'duration' => $query->orderBy('duration_minutes'),
            default => $query->orderByDesc('is_featured')->orderBy('title'),
        };

        return $query;
    }
}
