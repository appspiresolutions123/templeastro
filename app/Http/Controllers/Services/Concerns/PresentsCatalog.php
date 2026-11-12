<?php

namespace App\Http\Controllers\Services\Concerns;

use App\Enums\PricingType;
use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Booking\Support\BookingDraftStore;
use App\Models\City;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Services\Public\ProviderAvailability;
use App\Services\Public\SearchAliases;
use App\Services\Reviews\PublicReviews;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Shared read-model projections for the services catalog, provider profiles and the booking wizard.
 */
trait PresentsCatalog
{
    /**
     * The visitor's chosen city (cookie), falling back to the configured default.
     */
    protected function selectedCity(Request $request): ?City
    {
        $slug = $request->cookie('city') ?: config('temple.default_city');

        return City::query()->where('slug', $slug)->first();
    }

    /**
     * Whether a service can take new requests right now (status and domain feature flag).
     */
    protected function acceptsNewRequests(Service $service): bool
    {
        return $service->acceptsRequests()
            && (bool) Setting::get('feature.'.$service->domain->value.'_bookings', true);
    }

    /**
     * Honest coverage statement for a service in the selected city.
     *
     * @return array{status: string, label: string}
     */
    protected function coverage(Service $service, ?City $city): array
    {
        $modes = $service->delivery_modes ?? [];
        $physical = array_values(array_intersect($modes, ['home', 'on_site']));
        $remote = array_values(array_intersect($modes, ['online', 'phone']));
        $covered = $city !== null && $city->is_service_zone && in_array($city->id, $service->service_city_ids ?? [], true);

        if ($physical !== [] && $covered) {
            return [
                'status' => 'covered',
                'label' => in_array('home', $physical, true)
                    ? __('Home visits available in :city', ['city' => $city->translated('name')])
                    : __('On-site visits available in :city', ['city' => $city->translated('name')]),
            ];
        }

        if ($remote !== []) {
            return [
                'status' => 'online',
                'label' => $physical !== [] && $city !== null
                    ? __('No home visits in :city yet — online available', ['city' => $city->translated('name')])
                    : __('Online — available from anywhere'),
            ];
        }

        if ($city === null) {
            return ['status' => 'unknown', 'label' => __('Choose your city to check coverage')];
        }

        return ['status' => 'unavailable', 'label' => __('Not available in :city yet', ['city' => $city->translated('name')])];
    }

    /**
     * Card projection with coverage for listings.
     *
     * @return array<string, mixed>
     */
    protected function serviceListing(Service $service, ?City $city): array
    {
        return [
            ...$service->toCard(),
            'coverage' => $this->coverage($service, $city),
        ];
    }

    /**
     * Full public projection of a service offer.
     *
     * @return array<string, mixed>
     */
    protected function serviceDetail(Service $service, ?City $city): array
    {
        $cityNames = City::query()->whereIn('id', $service->service_city_ids ?? [])->orderBy('sort')->get()
            ->map(fn (City $c) => $c->translated('name'))->values()->all();

        return [
            ...$service->toCard(),
            'description' => $service->translated('description'),
            'steps' => $service->translated('steps') ?? [],
            'preparation' => $service->translated('preparation') ?? [],
            'inclusions' => $service->translated('inclusions') ?? [],
            'exclusions' => $service->translated('exclusions') ?? [],
            'materials' => $service->translated('materials') ?? [],
            'deliverables' => $service->translated('deliverables') ?? [],
            'limitations' => $service->translated('limitations'),
            'tradition' => $service->tradition ? __($service->tradition) : null,
            'property_type' => $service->property_type,
            'lead_time_hours' => $service->lead_time_hours,
            'capacity' => $service->capacity,
            'accepts_attachments' => $service->accepts_attachments,
            'requires_birth_details' => $service->requires_birth_details,
            'service_cities' => $cityNames,
            'policy' => $this->policySummary($service->policy ?? PolicyVersion::current('cancellation-refunds')),
            'accepting_requests' => $this->acceptsNewRequests($service),
            'coverage' => $this->coverage($service, $city),
        ];
    }

    /**
     * Cancellation policy summary with refund tiers.
     *
     * @return array<string, mixed>|null
     */
    protected function policySummary(?PolicyVersion $policy): ?array
    {
        if ($policy === null) {
            return null;
        }

        return [
            'id' => $policy->id,
            'slug' => $policy->slug,
            'title' => $policy->translated('title'),
            'version' => $policy->version,
            'effective_at' => $policy->effective_at?->toDateString(),
            'tiers' => collect($policy->cancellationTiers())->map(fn (array $tier) => [
                'hours_before' => (int) $tier['hours_before'],
                'refund_percent' => (int) $tier['refund_percent'],
            ])->values()->all(),
        ];
    }

    /**
     * Bookable providers who perform a service, with the session price they charge.
     *
     * @return list<array{provider: array<string, mixed>, price_label: string}>
     */
    protected function serviceProviders(Service $service): array
    {
        $providers = $service->providers()->bookable()->with('city')->orderBy('name')->get();
        $next = app(ProviderAvailability::class)->nextAvailable($providers->modelKeys(), defaultLeadHours: $service->lead_time_hours);

        return $providers
            ->map(fn (Provider $provider) => [
                'provider' => $provider->toCard(),
                'price_label' => $this->priceFor($service, $provider->pivot?->price_minor),
                'next_available' => $next[$provider->id] ?? null,
            ])->values()->all();
    }

    /**
     * The visitor's unfinished booking request for this service (kept in their own session), so the
     * page can offer "continue where you left off". Holds no personal details, only progress.
     *
     * @return array{step: string, resume_url: string, saved_at: string|null, expires_at: string|null}|null
     */
    protected function savedDraft(Service $service): ?array
    {
        $drafts = app(BookingDraftStore::class);
        $draft = $drafts->get($service);

        if ($draft['details'] === null) {
            return null;
        }

        $step = $draft['schedule'] !== null ? 'review' : 'schedule';

        return [
            'step' => $step,
            'resume_url' => route('booking.'.$step, ['serviceId' => $service->id]),
            'saved_at' => $draft['saved_at'],
            'expires_at' => $drafts->expiresAt($draft['saved_at']),
        ];
    }

    /**
     * Earliest real open slot for a service with any of its bookable providers (a hint, never a reservation).
     *
     * @return array{starts_at: string, date: string, window: string}|null
     */
    protected function serviceNextAvailable(Service $service): ?array
    {
        return app(ProviderAvailability::class)->earliest(
            $service->providers()->bookable()->pluck('providers.id')->map(fn ($id) => (int) $id)->all(),
            $service->lead_time_hours,
        );
    }

    /**
     * Next open slot and a two-week preview of open windows for a provider profile. Lead time is
     * the shortest notice any of the provider's published offers needs.
     *
     * @return array{next: array{starts_at: string, date: string, window: string}|null, days: list<array{date: string, windows: list<string>}>, lead_hours: int}
     */
    protected function providerAvailability(Provider $provider): array
    {
        $leadHours = (int) ($provider->services()->published()->min('lead_time_hours') ?? 0);
        $availability = app(ProviderAvailability::class);

        return [
            'next' => $availability->nextAvailable([$provider->id], defaultLeadHours: $leadHours)[$provider->id] ?? null,
            'days' => $availability->preview($provider->id, 14, $leadHours),
            'lead_hours' => $leadHours,
        ];
    }

    /**
     * Price label for a service, optionally overridden by a provider's own fixed price.
     */
    protected function priceFor(Service $service, ?int $providerPrice = null): string
    {
        if ($service->pricing_type === PricingType::Fixed && $providerPrice) {
            return Money::format($providerPrice, $service->currency);
        }

        return $service->priceLabel();
    }

    /**
     * A public offer by slug within a domain. Paused offers stay visible with an unavailable state.
     */
    protected function findPublicService(ServiceDomain $domain, string $slug): Service
    {
        return Service::query()
            ->with(['category', 'policy'])
            ->where('domain', $domain)
            ->where('slug', $slug)
            ->whereIn('status', ['published', 'paused'])
            ->firstOrFail();
    }

    /**
     * An approved, published provider profile by slug and type.
     */
    protected function findPublicProvider(ProviderType $type, string $slug): Provider
    {
        return Provider::query()->bookable()->with('city')->where('type', $type)->where('slug', $slug)->firstOrFail();
    }

    /**
     * Public provider profile projection with reviewed claims and verification metadata.
     *
     * @return array<string, mixed>
     */
    protected function providerDetail(Provider $provider): array
    {
        return [
            ...$provider->toCard(),
            'bio' => $provider->translated('bio'),
            'credentials' => collect($provider->translated('credentials') ?? [])->map(fn ($c) => [
                'label' => (string) ($c['label'] ?? ''),
                'detail' => $c['detail'] ?? null,
            ])->values()->all(),
            'verification_method' => $provider->translated('verification_method'),
            'verification_expires_at' => $provider->verification_expires_at?->toDateString(),
            'service_cities' => City::query()->whereIn('id', $provider->service_city_ids ?? [])->orderBy('sort')->get()
                ->map(fn (City $c) => $c->translated('name'))->values()->all(),
        ];
    }

    /**
     * Approved verified-booking reviews for a provider profile (average only with enough reviews).
     *
     * @return array{count: int, average: float|null, minimum_for_average: int, items: list<array<string, mixed>>}
     */
    protected function providerReviews(Provider $provider): array
    {
        return app(PublicReviews::class)->forProvider($provider);
    }

    /**
     * Approved verified-booking reviews for a service offer (average only with enough reviews).
     *
     * @return array{count: int, average: float|null, minimum_for_average: int, items: list<array<string, mixed>>}
     */
    protected function serviceReviews(Service $service): array
    {
        return app(PublicReviews::class)->forService($service);
    }

    /**
     * Published offers a provider performs, with the provider's price.
     *
     * @return list<array<string, mixed>>
     */
    protected function providerOffers(Provider $provider, ?City $city = null): array
    {
        return $provider->services()->published()->with('category')->orderByDesc('is_featured')->orderBy('title')->get()
            ->map(fn (Service $service) => [
                ...$this->serviceListing($service, $city),
                'price_label' => $this->priceFor($service, $service->pivot?->price_minor),
                'accepting_requests' => $this->acceptsNewRequests($service),
            ])->values()->all();
    }

    /**
     * Fixed session price ranges (minor units, inclusive) used by the expert directory price filter.
     *
     * @var array<string, array{0: int, 1: int|null}>
     */
    public const SESSION_PRICES = [
        'upto-1000' => [0, 100000],
        '1000-2000' => [100001, 200000],
        '2000-plus' => [200001, null],
    ];

    /**
     * Directory orderings: most experienced first, best rated (verified reviews only) and A–Z.
     *
     * @var list<string>
     */
    public const DIRECTORY_SORTS = ['experience', 'rating', 'name'];

    /**
     * Minimum average ratings a visitor can filter by. Only providers with enough approved,
     * verified-booking reviews to show an average can match.
     *
     * @var list<string>
     */
    public const DIRECTORY_RATINGS = ['4', '3'];

    /**
     * Read the allowed directory filters from the query string; values outside the facets are ignored.
     *
     * @param  array{languages: list<string>, specializations: list<string>, traditions: list<string>, cities: list<array{slug: string, name: string}>, services: list<array{slug: string, title: string}>, prices: list<string>, ratings?: list<string>}  $facets
     * @param  list<string>  $modes
     * @return array{q: string, language: string|null, specialization: string|null, tradition: string|null, service: string|null, price: string|null, city: string|null, mode: string|null, rating: string|null, sort: string}
     */
    protected function directoryFilters(Request $request, array $facets, array $modes): array
    {
        $search = $request->query('q');

        return [
            'q' => is_string($search) ? mb_substr(trim($search), 0, 80) : '',
            'language' => $this->allowedValue($request, 'language', $facets['languages']),
            'specialization' => $this->allowedValue($request, 'specialization', $facets['specializations']),
            'tradition' => $this->allowedValue($request, 'tradition', $facets['traditions']),
            'service' => $this->allowedValue($request, 'service', array_column($facets['services'], 'slug')),
            'price' => $this->allowedValue($request, 'price', $facets['prices']),
            'city' => $this->allowedValue($request, 'city', array_column($facets['cities'], 'slug')),
            'mode' => $this->allowedValue($request, 'mode', $modes),
            'rating' => $this->allowedValue($request, 'rating', $facets['ratings'] ?? []),
            'sort' => $this->allowedValue($request, 'sort', self::DIRECTORY_SORTS) ?? 'experience',
        ];
    }

    /**
     * Filterable, paginated provider directory for a type.
     *
     * `service` keeps providers who perform that published offer; `price` keeps providers with at
     * least one fixed-price published package (their own price, else the offer price) in the range;
     * `rating` keeps providers whose approved reviews are numerous enough to show an average and
     * whose average meets the minimum. `q` searches the provider name and headline.
     *
     * @param  array{q?: string, language?: string|null, specialization?: string|null, tradition?: string|null, service?: string|null, price?: string|null, city?: string|null, mode?: string|null, rating?: string|null, sort?: string}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    protected function providerDirectory(ProviderType $type, array $filters): LengthAwarePaginator
    {
        $cityId = filled($filters['city'] ?? null) ? City::query()->where('slug', $filters['city'])->value('id') : null;
        $priceRange = self::SESSION_PRICES[$filters['price'] ?? ''] ?? null;

        $minimumReviews = PublicReviews::MINIMUM_FOR_AVERAGE;
        $approvedReviews = fn () => Review::query()->approved()->whereColumn('reviews.provider_id', 'providers.id');

        $query = Provider::query()->bookable()->with(['city', 'services' => fn ($q) => $q->published()])
            ->select('providers.*')
            ->addSelect([
                'approved_reviews_count' => $approvedReviews()->selectRaw('count(*)'),
                'approved_rating_avg' => $approvedReviews()->selectRaw('avg(rating)'),
            ])
            ->where('type', $type)
            ->when(filled($filters['q'] ?? null), fn (Builder $q) => SearchAliases::constrain($q, (string) $filters['q'], ['providers.name', 'providers.headline', 'providers.slug']))
            ->when($filters['rating'] ?? null, fn (Builder $q, string $rating) => $q->whereIn('providers.id', Review::query()->approved()
                ->select('provider_id')
                ->groupBy('provider_id')
                ->havingRaw('count(*) >= ? and avg(rating) >= CAST(? AS REAL)', [$minimumReviews, $rating])))
            ->when($filters['language'] ?? null, fn (Builder $q, string $language) => $q->whereJsonContains('languages', $language))
            ->when($filters['specialization'] ?? null, fn (Builder $q, string $spec) => $q->whereJsonContains('specializations', $spec))
            ->when($filters['tradition'] ?? null, fn (Builder $q, string $tradition) => $q->whereJsonContains('traditions', $tradition))
            ->when($filters['mode'] ?? null, fn (Builder $q, string $mode) => $q->whereJsonContains('delivery_modes', $mode))
            ->when($filters['service'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('services', fn (Builder $s) => $s->published()->where('slug', $slug)))
            ->when($priceRange, fn (Builder $q, array $range) => $q->whereHas('services', fn (Builder $s) => $s->published()
                ->where('pricing_type', PricingType::Fixed)
                ->whereRaw('coalesce(provider_service.price_minor, services.price_minor) >= ?', [$range[0]])
                ->when($range[1] !== null, fn (Builder $s) => $s->whereRaw('coalesce(provider_service.price_minor, services.price_minor) <= ?', [$range[1]]))))
            ->when(filled($filters['city'] ?? null), fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereJsonContains('service_city_ids', (int) $cityId)
                ->orWhere('city_id', (int) $cityId)));

        match ($filters['sort'] ?? 'experience') {
            'rating' => $query->orderByRaw('CASE WHEN approved_reviews_count >= ? THEN approved_rating_avg END DESC', [$minimumReviews])->orderByDesc('experience_years'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('experience_years'),
        };

        $page = $query->orderBy('name')->paginate(12)->withQueryString();

        /** @var Collection<int, Provider> $onPage */
        $onPage = collect($page->items());
        $next = app(ProviderAvailability::class)->nextAvailable(
            $onPage->map(fn (Provider $provider) => $provider->id)->values()->all(),
            $onPage->mapWithKeys(fn (Provider $provider) => [$provider->id => (int) ($provider->services->min('lead_time_hours') ?? 0)])->all(),
        );

        return $page
            ->through(fn (Provider $provider) => [
                'next_available' => $next[$provider->id] ?? null,
                'provider' => $provider->toCard(),
                'rating' => (int) $provider->getAttribute('approved_reviews_count') >= $minimumReviews
                    ? ['average' => round((float) $provider->getAttribute('approved_rating_avg'), 1), 'count' => (int) $provider->getAttribute('approved_reviews_count')]
                    : null,
                'packages' => $provider->services->map(fn (Service $service) => [
                    'id' => $service->id,
                    'title' => $service->translated('title'),
                    'slug' => $service->slug,
                    'domain' => $service->domain->value,
                    'duration_minutes' => $service->duration_minutes,
                    'pricing_type' => $service->pricing_type->value,
                    'price_label' => $this->priceFor($service, $service->pivot?->price_minor),
                ])->values()->all(),
            ]);
    }

    /**
     * Filter facets available for a provider type: languages, specializations, traditions, cities,
     * the published offers its bookable providers perform and (optionally) session price ranges.
     *
     * Rating thresholds are only offered once at least one provider has enough approved reviews.
     *
     * @return array{languages: list<string>, specializations: list<string>, traditions: list<string>, cities: list<array{slug: string, name: string}>, services: list<array{slug: string, title: string}>, prices: list<string>, ratings: list<string>}
     */
    protected function providerFacets(ProviderType $type, bool $withPrices = false): array
    {
        /** @var Collection<int, Provider> $providers */
        $providers = Provider::query()->bookable()->where('type', $type)->with(['services' => fn ($q) => $q->published()])->get();
        $cityIds = $providers->flatMap(fn (Provider $p) => [...($p->service_city_ids ?? []), $p->city_id])->filter()->unique()->all();

        return [
            'languages' => $providers->flatMap(fn (Provider $p) => $p->languages ?? [])->unique()->sort()->values()->all(),
            'specializations' => $providers->flatMap(fn (Provider $p) => $p->specializations ?? [])->unique()->sort()->values()->all(),
            'traditions' => $providers->flatMap(fn (Provider $p) => $p->traditions ?? [])->filter()->unique()->sort()->values()->all(),
            'cities' => City::query()->whereIn('id', $cityIds)->orderBy('sort')->get()
                ->map(fn (City $c) => ['slug' => $c->slug, 'name' => $c->translated('name')])->values()->all(),
            'services' => $providers->flatMap(fn (Provider $p) => $p->services)->unique('id')
                ->sortBy(fn (Service $s) => $s->translated('title'))
                ->map(fn (Service $s) => ['slug' => $s->slug, 'title' => (string) $s->translated('title')])->values()->all(),
            'prices' => $withPrices ? array_keys(self::SESSION_PRICES) : [],
            'ratings' => Review::query()->approved()->whereIn('provider_id', $providers->modelKeys())
                ->select('provider_id')->groupBy('provider_id')->havingRaw('count(*) >= ?', [PublicReviews::MINIMUM_FOR_AVERAGE])->exists()
                ? self::DIRECTORY_RATINGS
                : [],
        ];
    }

    /**
     * Categories of a domain with their published offer counts.
     *
     * @return list<array<string, mixed>>
     */
    protected function domainCategories(ServiceDomain $domain): array
    {
        return ServiceCategory::query()->where('domain', $domain)->orderBy('sort')
            ->withCount(['services' => fn ($q) => $q->published()])
            ->get()
            ->map(fn (ServiceCategory $c) => [...$c->toSummary(), 'services_count' => $c->services_count])
            ->values()->all();
    }

    /**
     * Only accept a query value from an allowed list.
     *
     * @param  list<string>  $allowed
     */
    protected function allowedValue(Request $request, string $key, array $allowed): ?string
    {
        $value = $request->query($key);

        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
