<?php

namespace App\Http\Controllers\Partner\Pilgrimage;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Http\Requests\Pilgrimage\DepartureRequest;
use App\Models\City;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Services\Pilgrimage\PilgrimageDepartures;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Departures and seats for the operator's packages. Changes are immediate and audited.
 */
class DepartureController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PilgrimageDepartures $departures) {}

    /**
     * Upcoming (or past) departures across the operator's packages, filtered by package, month and status.
     */
    public function index(Request $request): Response
    {
        $provider = $this->partner($request);
        $filters = $this->listFilters($request, [
            'tab' => [Rule::in(['upcoming', 'past'])],
            'package' => ['integer', 'min:1'],
            'month' => ['date_format:Y-m'],
            'status' => [Rule::in(array_keys(PilgrimageDeparture::STATUSES))],
        ]);
        $tab = $filters['tab'] ?: 'upcoming';
        $today = now('Asia/Kolkata')->toDateString();

        $filtered = fn () => PilgrimageDeparture::query()
            ->whereIn('pilgrimage_package_id', $provider->packages()->select('id'))
            ->when($filters['package'] !== '', fn ($q) => $q->where('pilgrimage_package_id', (int) $filters['package']))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['month'] !== '', fn ($q) => $q->where('starts_on', '>=', $filters['month'].'-01')
                ->where('starts_on', '<', CarbonImmutable::createFromFormat('!Y-m', $filters['month'])->addMonth()->toDateString()));

        $departures = $filtered()
            ->when($tab === 'upcoming', fn ($q) => $q->where('starts_on', '>', $today)->orderBy('starts_on'), fn ($q) => $q->where('starts_on', '<=', $today)->orderByDesc('starts_on'))
            ->with(['package', 'departureCity'])
            ->withCount(['trips as requests_count'])
            ->limit(100)
            ->get();

        return Inertia::render('partner/pilgrimage/Departures', [
            'tab' => $tab,
            'filters' => Arr::except($filters, 'tab'),
            'counts' => [
                'upcoming' => $filtered()->where('starts_on', '>', $today)->count(),
                'past' => $filtered()->where('starts_on', '<=', $today)->count(),
            ],
            'departures' => $departures->map(fn (PilgrimageDeparture $d) => [
                ...$d->toSummary(),
                'package_id' => $d->pilgrimage_package_id,
                'package' => $d->package?->title,
                'taken' => $this->departures->committedSeats($d),
                'requests_count' => $d->requests_count,
            ])->values()->all(),
            'packages' => $provider->packages()->orderBy('title')->get(['id', 'title', 'departure_city_ids', 'status'])
                ->map(fn (PilgrimagePackage $p) => ['value' => $p->id, 'label' => $p->title, 'city_ids' => array_map('intval', $p->departure_city_ids ?? []), 'status' => $p->status])->values()->all(),
            'cities' => City::query()->orderBy('name')->get()->map(fn (City $c) => ['value' => $c->id, 'label' => (string) $c->translated('name')])->values()->all(),
            'statuses' => collect(PilgrimageDeparture::STATUSES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => __($label)])->values()->all(),
        ]);
    }

    /**
     * Add a departure to one of the operator's packages.
     */
    public function store(DepartureRequest $request): RedirectResponse
    {
        $package = $this->partner($request)->packages()->findOrFail((int) $request->validated('package_id'));
        $this->departures->create($package, $request->user(), $request->payload());

        return $this->backWithToast(__('Departure added. Devotees can request it once the package is live.'));
    }

    /**
     * Change seats, fares, timing or status of a departure.
     */
    public function update(DepartureRequest $request, PilgrimageDeparture $departure): RedirectResponse
    {
        abort_unless($this->partner($request)->packages()->whereKey($departure->pilgrimage_package_id)->exists(), 404);
        $this->departures->update($departure, $request->user(), $request->payload());

        return $this->backWithToast(__('Departure updated.'));
    }
}
