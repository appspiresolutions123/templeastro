<?php

namespace App\Http\Controllers\Public\Pilgrimage;

use App\Http\Controllers\Controller;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\PilgrimageTrip;
use App\Models\Temple;
use App\Services\Pilgrimage\PilgrimageCatalog;
use App\Services\Public\Seo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public pilgrimage packages: filtered listing and package detail with departures, the operator's
 * verification and the request form. Darshan and seva tickets are never sold here.
 */
class PilgrimageController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private PilgrimageCatalog $catalog) {}

    /**
     * Listing with filters in the query string.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'temple' => ['nullable', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:80'],
            'month' => ['nullable', 'date_format:Y-m'],
            'duration' => ['nullable', Rule::in(array_keys(PilgrimageCatalog::DURATIONS))],
            'budget' => ['nullable', Rule::in(array_keys(PilgrimageCatalog::BUDGETS))],
            'operator' => ['nullable', 'string', 'max:160'],
            'elderly' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['soonest', 'price', 'duration'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $active = collect($filters)->except(['page', 'sort'])->filter(fn ($value) => filled($value) && $value !== '0' && $value !== false);

        return Inertia::render('public/pilgrimages/Index', [
            'seo' => Seo::make(__('Pilgrimage packages'), __('Temple trips to Tirumala, Arunachalam, Srisailam, Kashi and more with verified tour operators. Add a pooja at the temple and book everything in one place.'), [
                'noindex' => $active->isNotEmpty(),
                'keep_query' => ['page'],
            ]),
            'packages' => $this->catalog->search([...$filters, 'elderly' => $request->boolean('elderly')]),
            'filters' => [
                'temple' => $filters['temple'] ?? '',
                'city' => $filters['city'] ?? '',
                'month' => $filters['month'] ?? '',
                'duration' => $filters['duration'] ?? '',
                'budget' => $filters['budget'] ?? '',
                'operator' => $filters['operator'] ?? '',
                'elderly' => $request->boolean('elderly'),
                'sort' => $filters['sort'] ?? 'soonest',
            ],
            'facets' => $this->catalog->facets(),
            'totals' => [
                'packages' => PilgrimagePackage::query()->visible()->count(),
                'departures' => PilgrimageDeparture::query()->open()->whereHas('package', fn (Builder $q) => $q->visible())->count(),
            ],
        ]);
    }

    /**
     * Package detail.
     */
    public function show(Request $request, string $locale, string $slug): Response
    {
        $package = PilgrimagePackage::query()->visible()
            ->with(['operator.operatorProfile', 'operator.city', 'temples.city', 'departures.departureCity'])
            ->where('slug', $slug)
            ->firstOrFail();

        $title = (string) $package->translated('title');
        $operator = $package->operator;
        $user = $request->user();
        $departures = $package->departures->filter(fn (PilgrimageDeparture $d) => $d->status !== 'cancelled' && $d->starts_on->isFuture())->values();
        $crumbs = [['label' => __('Pilgrimages'), 'href' => '/'.$locale.'/pilgrimages'], ['label' => $title]];

        $trip = array_filter([
            '@type' => 'TouristTrip',
            'name' => $package->title,
            'description' => $package->summary,
            'touristType' => 'Pilgrims',
            'itinerary' => [
                '@type' => 'ItemList',
                'itemListElement' => $package->temples->values()->map(fn (Temple $temple, int $i) => [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'item' => ['@type' => 'PlaceOfWorship', 'name' => $temple->name, 'url' => url('/'.$locale.'/temples/'.$temple->slug)],
                ])->all(),
            ],
            'provider' => $operator ? ['@type' => 'TravelAgency', 'name' => $operator->name] : null,
            'offers' => $departures->filter->isOpen()->map(fn (PilgrimageDeparture $d) => [
                '@type' => 'Offer',
                'price' => number_format($d->adultPrice() / 100, 2, '.', ''),
                'priceCurrency' => $package->currency,
                'availability' => 'https://schema.org/InStock',
                'validThrough' => $d->starts_on->toDateString(),
            ])->values()->all(),
        ]);

        return Inertia::render('public/pilgrimages/Show', [
            'seo' => Seo::make($title.' · '.__('Pilgrimage'), Str::limit((string) $package->translated('summary'), 155), [
                'image' => $package->cover_image_path ? asset($package->cover_image_path) : null,
                'json_ld' => [$trip, Seo::breadcrumbs($crumbs)],
            ]),
            'package' => [
                ...$package->toCard(),
                'description' => $package->translated('description'),
                'itinerary' => $package->localizedItinerary(),
                'inclusions' => array_values($package->translated('inclusions') ?? []),
                'exclusions' => array_values($package->translated('exclusions') ?? []),
                'accessibility_notes' => $package->translated('accessibility_notes'),
                'cancellation_terms' => $package->translated('cancellation_terms'),
                'group_size_min' => $package->group_size_min,
                'group_size_max' => $package->group_size_max,
                'currency' => $package->currency,
                'darshan_notice' => __('Book darshan, seva and accommodation tickets on the temple’s official channel. The tour operator only assists with travel, stay and queues; Temple Astro and the operator do not sell temple tickets.'),
                'is_fallback' => app()->getLocale() !== 'en' && ! ($package->hasApprovedTranslation() && filled($package->translations[app()->getLocale()]['title'] ?? null)),
            ],
            'temples' => $package->temples->map(fn (Temple $temple) => $temple->toCard())->values()->all(),
            'departures' => $departures->map(fn (PilgrimageDeparture $d) => $d->toSummary())->values()->all(),
            'operator' => $operator ? [
                'name' => (string) $operator->translated('name'),
                'headline' => $operator->translated('headline'),
                'bio' => $operator->translated('bio'),
                'city' => $operator->city?->translated('name'),
                'experience_years' => $operator->experience_years,
                'languages' => array_map(fn ($language) => __((string) $language), $operator->languages ?? []),
                'photo_url' => $operator->photo_path ? asset($operator->photo_path) : null,
                'verified' => $package->operatorReady(),
                'verified_at' => $operator->operatorProfile?->verified_at?->toDateString(),
                'verification_scope' => $operator->translated('verification_scope'),
            ] : null,
            'poojaOptions' => $this->catalog->poojaOptions($package),
            'needs' => collect(PilgrimageTrip::NEEDS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => __($label)])->values()->all(),
            'related' => PilgrimagePackage::query()->visible()->whereKeyNot($package->id)
                ->whereHas('temples', fn (Builder $q) => $q->whereIn('temples.id', $package->temples->pluck('id')))
                ->with(['operator.operatorProfile', 'temples', 'departures' => fn ($q) => $q->open()])
                ->limit(3)->get()->map->toCard()->values()->all(),
            'requester' => $user ? ['name' => $user->name, 'phone' => $user->phone] : null,
            'submissionKey' => (string) Str::ulid(),
        ]);
    }
}
