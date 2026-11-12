<?php

namespace App\Http\Controllers\Admin\Governance;

use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Governance\CityRequest;
use App\Models\AuditEvent;
use App\Models\City;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cities, service zones and Panchangam coverage (AD S21 locations).
 */
class LocationController extends Controller
{
    use PaginatesLists;

    /**
     * City list.
     */
    public function index(Request $request): Response
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'zone' => ['nullable', Rule::in(['yes', 'no'])],
            'panchangam' => ['nullable', Rule::in(['yes', 'no'])],
        ]);
        $search = $data['search'] ?? null;
        $sort = $this->sortValue($request, ['name', 'state', 'temples']);

        $query = City::query()
            ->withCount(['temples'])
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('state', 'like', "%{$search}%")->orWhere('aliases', 'like', "%{$search}%")))
            ->when($data['zone'] ?? null, fn ($q, string $zone) => $q->where('is_service_zone', $zone === 'yes'))
            ->when($data['panchangam'] ?? null, fn ($q, string $supported) => $q->where('is_panchangam_supported', $supported === 'yes'));

        if (! $this->applySort($query, $sort, ['name' => 'name', 'state' => 'state', 'temples' => 'temples_count'])) {
            $query->orderBy('sort');
        }

        $cities = $query->orderBy('name')
            ->get()
            ->map(fn (City $city) => [
                'id' => $city->id,
                'name' => $city->name,
                'name_te' => $city->translations['te']['name'] ?? null,
                'slug' => $city->slug,
                'state' => $city->state,
                'aliases' => $city->aliases ?? [],
                'latitude' => $city->latitude,
                'longitude' => $city->longitude,
                'timezone' => $city->timezone,
                'postcode_prefixes' => $city->postcode_prefixes ?? [],
                'is_service_zone' => $city->is_service_zone,
                'is_panchangam_supported' => $city->is_panchangam_supported,
                'temples_count' => $city->temples_count,
            ]);

        return Inertia::render('admin/settings/Locations', [
            'cities' => $cities,
            'filters' => [
                'search' => $search,
                'zone' => $data['zone'] ?? null,
                'panchangam' => $data['panchangam'] ?? null,
                'sort' => $sort,
            ],
            'totalCities' => City::query()->count(),
        ]);
    }

    /**
     * Add a city.
     */
    public function store(CityRequest $request): RedirectResponse
    {
        $city = City::create($this->attributes($request));
        AuditEvent::record('location.created', $city, null, ['slug' => $city->slug]);
        Cache::flush();
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$city->name} added."]);

        return back();
    }

    /**
     * Update a city.
     */
    public function update(CityRequest $request, City $city): RedirectResponse
    {
        $before = $city->only(['is_service_zone', 'is_panchangam_supported', 'timezone']);
        $city->update($this->attributes($request, $city));
        AuditEvent::record('location.updated', $city, null, ['before' => $before, 'after' => $city->only(array_keys($before))]);
        Cache::flush();
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$city->name} updated."]);

        return back();
    }

    /**
     * Model attributes from the request.
     *
     * @return array<string, mixed>
     */
    private function attributes(CityRequest $request, ?City $city = null): array
    {
        $data = $request->validated();
        $translations = $city?->translations ?? [];

        if (filled($data['name_te'] ?? null)) {
            $translations['te'] = array_merge($translations['te'] ?? [], ['name' => $data['name_te'], 'approved' => true]);
        } else {
            unset($translations['te']['name']);
        }

        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'state' => $data['state'],
            'state_slug' => Str::slug($data['state']),
            'aliases' => $data['aliases'],
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'timezone' => $data['timezone'],
            'postcode_prefixes' => $data['postcode_prefixes'],
            'is_service_zone' => (bool) ($data['is_service_zone'] ?? false),
            'is_panchangam_supported' => (bool) ($data['is_panchangam_supported'] ?? false),
            'translations' => $translations ?: null,
        ];
    }
}
