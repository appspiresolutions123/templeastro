<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Temple;
use App\Models\User;
use App\Services\Ecosystem\CrossLinks;
use App\Services\Pilgrimage\PilgrimageCatalog;
use App\Services\Public\RelatedContent;
use App\Services\Public\SearchAliases;
use App\Services\Public\Seo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Temple directory: T S01 directory, T S02 curated city landing, T S03 detail (REQ T01–T03).
 * Every listing is informational only; nothing here offers temple checkout.
 */
class TempleController extends Controller
{
    /**
     * Directory orderings: A–Z and most recently checked first.
     */
    public const SORTS = ['name', 'recently-checked'];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'deity' => ['nullable', 'string', 'max:80'],
            'tradition' => ['nullable', 'string', 'max:80'],
            'accessible' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', 'in:'.implode(',', self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = trim((string) ($filters['q'] ?? ''));
        $sort = $filters['sort'] ?? 'name';

        $temples = $this->filtered($filters, $query)
            ->with('city')
            ->when($sort === 'recently-checked', fn (Builder $q) => $q->orderByRaw('last_checked_at is null')->orderByDesc('last_checked_at'))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Temple $temple): array => $temple->toCard());

        $published = Temple::query()->published();
        $selectedCity = filled($filters['city'] ?? null) ? City::query()->where('slug', $filters['city'])->first() : null;
        $hasFilters = collect($filters)->except(['page', 'sort'])->filter()->isNotEmpty();

        return Inertia::render('public/temples/Index', [
            'seo' => Seo::make(__('Temple directory'), __('Find temples by name, deity, tradition and location, with visit notes, sources and last-checked dates.'), [
                'noindex' => $hasFilters,
                'keep_query' => ['page'],
            ]),
            'temples' => $temples,
            'filters' => [
                'q' => $query,
                'state' => $filters['state'] ?? null,
                'city' => $filters['city'] ?? null,
                'deity' => $filters['deity'] ?? null,
                'tradition' => $filters['tradition'] ?? null,
                'accessible' => (bool) ($filters['accessible'] ?? false),
                'sort' => $sort,
            ],
            'facets' => [
                'states' => City::query()->whereHas('temples', fn (Builder $q) => $q->published())
                    ->orderBy('state')->get(['state', 'state_slug', 'translations'])->unique('state_slug')
                    ->map(fn (City $city): array => ['value' => $city->state_slug, 'label' => $city->translated('state')])->values(),
                'cities' => City::query()->withCount(['temples' => fn (Builder $q) => $q->published()])
                    ->orderBy('sort')->get()
                    ->map(fn (City $city): array => [...$city->toSummary(), 'temple_count' => $city->temples_count])->values(),
                'deities' => (clone $published)->distinct()->orderBy('deity')->pluck('deity')->values(),
                'traditions' => (clone $published)->whereNotNull('tradition')->distinct()->orderBy('tradition')->pluck('tradition')->values(),
                'with_accessibility' => (clone $published)->whereNotNull('accessibility_info')->where('accessibility_info', '!=', '')->count(),
            ],
            'coverage' => [
                'total' => (clone $published)->count(),
                'selected_city_has_records' => $selectedCity ? $selectedCity->temples()->published()->exists() : null,
                'selected_city' => $selectedCity?->toSummary(),
            ],
        ]);
    }

    public function location(string $locale, string $state, string $city): Response
    {
        $cityModel = City::query()->where('slug', $city)->where('state_slug', $state)->firstOrFail();

        $temples = $cityModel->temples()->published()->with('city')->orderBy('name')->get();
        $cityName = (string) $cityModel->translated('name');

        return Inertia::render('public/temples/Location', [
            'seo' => Seo::make(__('Temples in :city', ['city' => $cityName]), __('Reviewed temple listings in :city, :state, with visit notes, sources and last-checked dates.', ['city' => $cityName, 'state' => $cityModel->state]), [
                'noindex' => $temples->isEmpty(),
                'json_ld' => [Seo::breadcrumbs([
                    ['label' => __('Temples'), 'href' => '/'.$locale.'/temples'],
                    ['label' => $cityName],
                ])],
            ]),
            'location' => $cityModel->toSummary(),
            'temples' => $temples->map->toCard()->values(),
            'nearby' => City::query()
                ->whereKeyNot($cityModel->id)
                ->whereHas('temples', fn (Builder $q) => $q->published())
                ->withCount(['temples' => fn (Builder $q) => $q->published()])
                ->orderByRaw('CASE WHEN state_slug = ? THEN 0 ELSE 1 END', [$cityModel->state_slug])
                ->orderBy('sort')
                ->limit(6)
                ->get()
                ->map(fn (City $item): array => [...$item->toSummary(), 'temple_count' => $item->temples_count])
                ->values(),
            'staleCount' => $temples->filter->isStale()->count(),
        ]);
    }

    public function show(string $locale, string $slug): Response
    {
        $temple = Temple::query()->published()->with('city')->where('slug', $slug)->firstOrFail();
        $related = app(CrossLinks::class)->forTemple($temple);
        $name = (string) $temple->visible('name');
        $city = $temple->city;
        $hasCoordinates = $temple->latitude !== null && $temple->longitude !== null;

        $mapUrl = $hasCoordinates
            ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($temple->latitude.','.$temple->longitude)
            : 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($name.', '.($city?->name ?? ''));

        $crumbs = [
            ['label' => __('Temples'), 'href' => '/'.$locale.'/temples'],
            ...($city ? [['label' => (string) $city->translated('name'), 'href' => '/'.$locale.'/temples/location/'.$city->state_slug.'/'.$city->slug]] : []),
            ['label' => $name],
        ];

        $place = array_filter([
            '@type' => 'PlaceOfWorship',
            'name' => $temple->name,
            'alternateName' => $temple->local_name,
            'address' => $city ? array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $temple->visible('address'),
                'addressLocality' => $city->name,
                'addressRegion' => $city->state,
                'addressCountry' => $city->country,
            ]) : null,
            'geo' => $hasCoordinates ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $temple->latitude, 'longitude' => (float) $temple->longitude] : null,
            'sameAs' => $temple->official_url_verified ? $temple->official_url : null,
        ]);

        return Inertia::render('public/temples/Show', [
            'seo' => Seo::make($name.($city ? ' · '.$city->translated('name') : ''), $temple->visible('introduction'), [
                'json_ld' => [$place, Seo::breadcrumbs($crumbs)],
            ]),
            'temple' => [
                ...$temple->toCard(),
                'name' => $name,
                'local_name' => $temple->visible('local_name'),
                'aliases' => $temple->aliases ?? [],
                'deity' => $temple->visible('deity'),
                'address' => $temple->visible('address'),
                'introduction' => $temple->visible('introduction'),
                'etiquette' => $temple->visible('etiquette'),
                'accessibility_info' => $temple->visible('accessibility_info'),
                'opening_notes' => $temple->visible('opening_notes'),
                'contact_phone' => $temple->visible('contact_phone'),
                'official_url' => $temple->visible('official_url'),
                'official_url_verified' => $temple->official_url_verified,
                'map_url' => $mapUrl,
                'has_coordinates' => $hasCoordinates,
                'sources' => collect($temple->sources ?? [])->map(fn ($source): array => is_array($source)
                    ? ['label' => (string) ($source['label'] ?? ''), 'url' => $source['url'] ?? null, 'kind' => $source['kind'] ?? null, 'checked_at' => $source['checked_at'] ?? null]
                    : ['label' => (string) $source, 'url' => null, 'kind' => null, 'checked_at' => null])->values(),
                'is_stale' => $temple->isStale(),
                'reviewer' => $temple->reviewed_by ? User::query()->whereKey($temple->reviewed_by)->value('name') : null,
                'hidden_fields' => $temple->hidden_fields ?? [],
                'is_fallback' => app()->getLocale() !== 'en' && ! ($temple->hasApprovedTranslation() && filled($temple->translations[app()->getLocale()]['introduction'] ?? null)),
            ],
            'nearbyTemples' => Temple::query()->published()->with('city')
                ->where('city_id', $temple->city_id)
                ->whereKeyNot($temple->id)
                ->orderBy('name')
                ->limit(3)
                ->get()
                ->map->toCard()
                ->values(),
            'independentServices' => $related['services_curated']
                ? $related['services']
                : ($city && $city->is_service_zone ? RelatedContent::services([$temple->deity, 'pooja', 'homam'], 3, $city->id) : []),
            'related' => $related,
            'pilgrimagePackages' => app(PilgrimageCatalog::class)->forTemple($temple),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Temple>
     */
    private function filtered(array $filters, string $query): Builder
    {
        $builder = Temple::query()->published();

        $isScript = (bool) preg_match('/[^\x00-\x7F]/', $query);

        foreach ($isScript ? [] : SearchAliases::expand($query) as $variants) {
            $builder->where(function (Builder $group) use ($variants): void {
                foreach (['name', 'local_name', 'aliases', 'deity', 'slug'] as $column) {
                    foreach ($variants as $variant) {
                        $group->orWhereRaw('LOWER(temples.'.$column.') LIKE ?', ['%'.$variant.'%']);
                    }
                }
            });
        }

        if ($isScript) {
            $builder->where(fn (Builder $q) => $q->where('local_name', 'like', '%'.$query.'%')->orWhere('name', 'like', '%'.$query.'%'));
        }

        return $builder
            ->when($filters['state'] ?? null, fn (Builder $q, string $state) => $q->whereHas('city', fn (Builder $c) => $c->where('state_slug', $state)))
            ->when($filters['city'] ?? null, fn (Builder $q, string $city) => $q->whereHas('city', fn (Builder $c) => $c->where('slug', $city)))
            ->when($filters['deity'] ?? null, fn (Builder $q, string $deity) => $q->where('deity', $deity))
            ->when($filters['tradition'] ?? null, fn (Builder $q, string $tradition) => $q->where('tradition', $tradition))
            ->when((bool) ($filters['accessible'] ?? false), fn (Builder $q) => $q->whereNotNull('accessibility_info')->where('accessibility_info', '!=', ''));
    }
}
