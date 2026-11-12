<?php

namespace App\Http\Controllers\Services;

use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Services\Concerns\PresentsCatalog;
use App\Models\City;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Services\Ecosystem\CrossLinks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vastu appointments: landing, experts, profiles and packages (V S01–S04).
 */
class VastuController extends Controller
{
    use PresentsCatalog;

    /**
     * Appointment model, property categories, online vs on-site coverage.
     */
    public function landing(Request $request, string $locale): Response
    {
        $city = $this->selectedCity($request);
        $packages = Service::query()->published()->with('category')->where('domain', ServiceDomain::Vastu)
            ->orderByDesc('is_featured')->orderBy('title')->get();

        $uploadOffer = $packages->first(fn (Service $s) => $s->accepts_attachments && in_array('online', $s->delivery_modes ?? [], true));
        $onSiteCityIds = $packages->filter(fn (Service $s) => in_array('on_site', $s->delivery_modes ?? [], true))
            ->flatMap(fn (Service $s) => $s->service_city_ids ?? [])->unique()->all();

        return Inertia::render('services/vastu/Landing', [
            'categories' => $this->domainCategories(ServiceDomain::Vastu),
            'packages' => $packages->map(fn (Service $s) => $this->serviceListing($s, $city))->values(),
            'experts' => Provider::query()->bookable()->with('city')->where('type', ProviderType::VastuExpert)
                ->orderByDesc('experience_years')->limit(3)->get()->map->toCard()->values(),
            'uploadServiceId' => $uploadOffer?->id,
            'onSiteCities' => City::query()->whereIn('id', $onSiteCityIds)->orderBy('sort')->get()
                ->map(fn (City $c) => $c->translated('name'))->values(),
            'coverageCity' => $city?->toSummary(),
        ]);
    }

    /**
     * Approved Vastu experts filtered by language, package, mode (online/on-site) and supported city (V S02).
     */
    public function experts(Request $request, string $locale): Response
    {
        $modes = ['online', 'on_site'];
        $facets = [...$this->providerFacets(ProviderType::VastuExpert), 'traditions' => []];
        $filters = $this->directoryFilters($request, $facets, $modes);

        return Inertia::render('services/providers/Index', [
            'domain' => 'vastu',
            'providers' => $this->providerDirectory(ProviderType::VastuExpert, $filters),
            'filters' => $filters,
            'facets' => $facets,
            'modes' => $modes,
        ]);
    }

    /**
     * Vastu expert profile with reviewed claims and packages.
     */
    public function expert(Request $request, string $locale, string $providerSlug): Response
    {
        $provider = $this->findPublicProvider(ProviderType::VastuExpert, $providerSlug);

        return Inertia::render('services/providers/Show', [
            'domain' => 'vastu',
            'provider' => $this->providerDetail($provider),
            'offers' => $this->providerOffers($provider, $this->selectedCity($request)),
            'policy' => $this->policySummary(PolicyVersion::current('cancellation-refunds')),
            'reviews' => $this->providerReviews($provider),
            'availability' => $this->providerAvailability($provider),
        ]);
    }

    /**
     * Package detail with file guidance, deliverables, fees and policy.
     */
    public function service(Request $request, string $locale, string $serviceSlug): Response
    {
        $service = $this->findPublicService(ServiceDomain::Vastu, $serviceSlug);
        $city = $this->selectedCity($request);

        return Inertia::render('services/ServiceShow', [
            'service' => $this->serviceDetail($service, $city),
            'providers' => $this->serviceProviders($service),
            'related' => Service::query()->published()->with('category')->where('domain', ServiceDomain::Vastu)
                ->whereKeyNot($service->id)->limit(3)->get()
                ->map(fn (Service $s) => $this->serviceListing($s, $city))->values(),
            'coverageCity' => $city?->toSummary(),
            'reviews' => $this->serviceReviews($service),
            'nextAvailable' => $this->serviceNextAvailable($service),
            'savedDraft' => $this->savedDraft($service),
            'crossLinks' => app(CrossLinks::class)->forService($service),
        ]);
    }
}
