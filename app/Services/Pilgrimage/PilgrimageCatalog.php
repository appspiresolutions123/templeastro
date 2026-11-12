<?php

namespace App\Services\Pilgrimage;

use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Models\City;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Public pilgrimage catalog: filtered listing, facets, the packages that visit a temple and the
 * poojas a devotee can add at each destination temple.
 */
class PilgrimageCatalog
{
    /** Duration buckets (days). */
    public const DURATIONS = ['short' => [1, 2], 'medium' => [3, 4], 'long' => [5, 60]];

    /** Budget buckets per adult (rupees). */
    public const BUDGETS = ['upto-5000' => [0, 5000], '5000-10000' => [5000, 10000], '10000-20000' => [10000, 20000], 'above-20000' => [20000, null]];

    /**
     * Filtered, paginated package cards.
     *
     * @param  array{temple?: string|null, city?: string|null, month?: string|null, duration?: string|null, budget?: string|null, operator?: string|null, elderly?: bool|null, sort?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function search(array $filters): LengthAwarePaginator
    {
        $query = PilgrimagePackage::query()->visible()
            ->with(['operator.operatorProfile', 'temples', 'departures' => fn ($q) => $q->open()])
            ->addSelect(['next_departure_on' => $this->nextDeparture()])
            ->when($filters['temple'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('temples', fn (Builder $t) => $t->where('slug', $slug)))
            ->when($filters['city'] ?? null, function (Builder $q, string $slug): void {
                $city = City::query()->where('slug', $slug)->first();
                $q->whereJsonContains('departure_city_ids', $city?->id ?? 0);
            })
            ->when($filters['month'] ?? null, function (Builder $q, string $month): void {
                $start = Carbon::createFromFormat('Y-m-d', $month.'-01', 'Asia/Kolkata')->startOfMonth();
                $q->whereHas('departures', fn (Builder $d) => $d->where('status', 'open')->where('seats_left', '>', 0)
                    ->whereBetween('starts_on', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]));
            })
            ->when(self::DURATIONS[$filters['duration'] ?? ''] ?? null, fn (Builder $q, array $range) => $q->whereBetween('duration_days', $range))
            ->when(self::BUDGETS[$filters['budget'] ?? ''] ?? null, function (Builder $q, array $range): void {
                $q->where('price_adult_minor', '>=', $range[0] * 100);

                if ($range[1] !== null) {
                    $q->where('price_adult_minor', '<=', $range[1] * 100);
                }
            })
            ->when($filters['operator'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('operator', fn (Builder $o) => $o->where('slug', $slug)))
            ->when($filters['elderly'] ?? false, fn (Builder $q) => $q->where('elderly_friendly', true));

        match ($filters['sort'] ?? 'soonest') {
            'price' => $query->orderBy('price_adult_minor'),
            'duration' => $query->orderBy('duration_days')->orderBy('price_adult_minor'),
            default => $query->orderByRaw('next_departure_on is null')->orderBy('next_departure_on')->orderBy('title'),
        };

        return $query->paginate(12)->withQueryString()->through(fn (PilgrimagePackage $package) => $package->toCard());
    }

    /**
     * Visible packages for the homepage, soonest open departure first.
     *
     * @return list<array<string, mixed>>
     */
    public function featured(int $limit = 3): array
    {
        return PilgrimagePackage::query()->visible()
            ->with(['operator.operatorProfile', 'temples', 'departures' => fn ($q) => $q->open()])
            ->addSelect(['next_departure_on' => $this->nextDeparture()])
            ->orderByRaw('next_departure_on is null')->orderBy('next_departure_on')->orderBy('title')
            ->limit($limit)
            ->get()
            ->map->toCard()
            ->values()->all();
    }

    /**
     * Filter options built from visible packages only.
     *
     * @return array<string, mixed>
     */
    public function facets(): array
    {
        $packages = PilgrimagePackage::query()->visible()->with(['temples', 'operator'])->get();
        $cityIds = $packages->pluck('departure_city_ids')->flatten()->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $months = PilgrimageDeparture::query()->open()
            ->whereIn('pilgrimage_package_id', $packages->pluck('id'))
            ->pluck('starts_on')
            ->map(fn ($date) => Carbon::parse($date)->format('Y-m'))
            ->unique()->sort()->values();

        return [
            'temples' => $packages->flatMap->temples->unique('id')->sortBy('name')
                ->map(fn (Temple $temple) => ['value' => $temple->slug, 'label' => (string) $temple->translated('name')])->values()->all(),
            'cities' => City::query()->whereIn('id', $cityIds)->orderBy('name')->get()
                ->map(fn (City $city) => ['value' => $city->slug, 'label' => (string) $city->translated('name')])->values()->all(),
            'operators' => $packages->pluck('operator')->filter()->unique('id')->sortBy('name')
                ->map(fn (Provider $operator) => ['value' => $operator->slug, 'label' => (string) $operator->translated('name')])->values()->all(),
            'months' => $months->map(fn (string $month) => [
                'value' => $month,
                'label' => Carbon::createFromFormat('Y-m-d', $month.'-01')->locale(app()->getLocale())->translatedFormat('F Y'),
            ])->all(),
            'durations' => [
                ['value' => 'short', 'label' => __('1–2 days')],
                ['value' => 'medium', 'label' => __('3–4 days')],
                ['value' => 'long', 'label' => __('5 days or more')],
            ],
            'budgets' => [
                ['value' => 'upto-5000', 'label' => __('Up to ₹5,000')],
                ['value' => '5000-10000', 'label' => __('₹5,000 – ₹10,000')],
                ['value' => '10000-20000', 'label' => __('₹10,000 – ₹20,000')],
                ['value' => 'above-20000', 'label' => __('Above ₹20,000')],
            ],
        ];
    }

    /**
     * Visible packages that visit a temple (temple detail page).
     *
     * @return list<array<string, mixed>>
     */
    public function forTemple(Temple $temple, int $limit = 3): array
    {
        return PilgrimagePackage::query()->visible()
            ->whereHas('temples', fn (Builder $q) => $q->whereKey($temple->id))
            ->with(['operator.operatorProfile', 'temples', 'departures' => fn ($q) => $q->open()])
            ->orderBy('price_adult_minor')
            ->limit($limit)
            ->get()
            ->map->toCard()
            ->values()->all();
    }

    /**
     * Poojas a devotee can add at each temple the package visits: published pooja services
     * offered by approved priests who serve the temple's city (or listed for that city).
     *
     * @return list<array{temple_id: int, temple: string, city: string|null, services: list<array{id: int, title: string, price_label: string, priests: list<array{id: int, name: string}>}>}>
     */
    public function poojaOptions(PilgrimagePackage $package): array
    {
        $temples = $package->relationLoaded('temples') ? $package->temples : $package->temples()->with('city')->get();
        $temples->loadMissing('city');

        return $temples->map(function (Temple $temple): array {
            $cityId = (int) $temple->city_id;

            $priests = Provider::query()->bookable()
                ->where('type', ProviderType::Priest)
                ->where(fn (Builder $q) => $q->where('city_id', $cityId)->orWhereJsonContains('service_city_ids', $cityId))
                ->with(['services' => fn ($q) => $q->published()->where('domain', ServiceDomain::Pooja)])
                ->orderBy('name')
                ->get();

            $services = Service::query()->published()->where('domain', ServiceDomain::Pooja)
                ->where(fn (Builder $q) => $q->whereJsonContains('service_city_ids', $cityId)
                    ->orWhereHas('providers', fn (Builder $p) => $p->whereIn('providers.id', $priests->pluck('id'))))
                ->orderBy('title')
                ->limit(30)
                ->get();

            return [
                'temple_id' => $temple->id,
                'temple' => (string) $temple->translated('name'),
                'city' => $temple->city?->translated('name'),
                'services' => $services->map(fn (Service $service) => [
                    'id' => $service->id,
                    'title' => (string) $service->translated('title'),
                    'price_label' => $service->priceLabel(),
                    'priests' => $priests->filter(fn (Provider $priest) => $priest->services->contains('id', $service->id))
                        ->map(fn (Provider $priest) => ['id' => $priest->id, 'name' => (string) $priest->translated('name')])
                        ->values()->all(),
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Subquery: the package's next open departure date with seats left.
     *
     * @return Builder<PilgrimageDeparture>
     */
    private function nextDeparture(): Builder
    {
        return PilgrimageDeparture::query()->select('starts_on')
            ->whereColumn('pilgrimage_package_id', 'pilgrimage_packages.id')
            ->where('status', 'open')->where('seats_left', '>', 0)
            ->where('starts_on', '>', now('Asia/Kolkata')->toDateString())
            ->orderBy('starts_on')->limit(1);
    }
}
