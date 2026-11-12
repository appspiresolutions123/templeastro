<?php

namespace App\Http\Controllers\Services;

use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Services\Concerns\PresentsCatalog;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Services\Ecosystem\CrossLinks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Astrology appointments: landing, experts, profiles and packages (A S01–S04).
 */
class AstrologyController extends Controller
{
    use PresentsCatalog;

    /**
     * Appointment model, categories, packages and exclusions.
     */
    public function landing(Request $request, string $locale): Response
    {
        $city = $this->selectedCity($request);

        return Inertia::render('services/astrology/Landing', [
            'categories' => $this->domainCategories(ServiceDomain::Astrology),
            'packages' => Service::query()->published()->with('category')->where('domain', ServiceDomain::Astrology)
                ->orderByDesc('is_featured')->orderBy('price_minor')->get()
                ->map(fn (Service $service) => $this->serviceListing($service, $city))->values(),
            'experts' => Provider::query()->bookable()->with('city')->where('type', ProviderType::Astrologer)
                ->orderByDesc('experience_years')->limit(3)->get()->map->toCard()->values(),
        ]);
    }

    /**
     * Approved astrologers filtered by language, specialisation, session mode (video/phone) and fixed session price (REQ A01).
     */
    public function experts(Request $request, string $locale): Response
    {
        $modes = ['online', 'phone'];
        $facets = [...$this->providerFacets(ProviderType::Astrologer, withPrices: true), 'cities' => [], 'traditions' => [], 'services' => []];
        $filters = $this->directoryFilters($request, $facets, $modes);

        return Inertia::render('services/providers/Index', [
            'domain' => 'astrology',
            'providers' => $this->providerDirectory(ProviderType::Astrologer, $filters),
            'filters' => $filters,
            'facets' => $facets,
            'modes' => $modes,
        ]);
    }

    /**
     * Astrologer profile with packages and a sticky booking panel.
     */
    public function expert(Request $request, string $locale, string $providerSlug): Response
    {
        $provider = $this->findPublicProvider(ProviderType::Astrologer, $providerSlug);

        return Inertia::render('services/providers/Show', [
            'domain' => 'astrology',
            'provider' => $this->providerDetail($provider),
            'offers' => $this->providerOffers($provider, $this->selectedCity($request)),
            'policy' => $this->policySummary(PolicyVersion::current('cancellation-refunds')),
            'reviews' => $this->providerReviews($provider),
            'availability' => $this->providerAvailability($provider),
        ]);
    }

    /**
     * Package detail: duration, deliverables, limitations and provider selection.
     */
    public function service(Request $request, string $locale, string $serviceSlug): Response
    {
        $service = $this->findPublicService(ServiceDomain::Astrology, $serviceSlug);
        $city = $this->selectedCity($request);

        return Inertia::render('services/ServiceShow', [
            'service' => $this->serviceDetail($service, $city),
            'providers' => $this->serviceProviders($service),
            'related' => Service::query()->published()->with('category')->where('domain', ServiceDomain::Astrology)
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
