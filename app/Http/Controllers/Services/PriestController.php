<?php

namespace App\Http\Controllers\Services;

use App\Enums\ProviderType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Services\Concerns\PresentsCatalog;
use App\Models\PolicyVersion;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Priest discovery and profiles (P S04–S05).
 */
class PriestController extends Controller
{
    use PresentsCatalog;

    /**
     * Approved priests filtered by language, pooja performed, city, tradition, specialization and mode.
     */
    public function index(Request $request, string $locale): Response
    {
        $modes = ['home', 'online'];
        $facets = $this->providerFacets(ProviderType::Priest);
        $filters = $this->directoryFilters($request, $facets, $modes);

        return Inertia::render('services/providers/Index', [
            'domain' => 'pooja',
            'providers' => $this->providerDirectory(ProviderType::Priest, $filters),
            'filters' => $filters,
            'facets' => $facets,
            'modes' => $modes,
        ]);
    }

    /**
     * Priest profile with verification scope and the offers they perform.
     */
    public function show(Request $request, string $locale, string $providerSlug): Response
    {
        $provider = $this->findPublicProvider(ProviderType::Priest, $providerSlug);

        return Inertia::render('services/providers/Show', [
            'domain' => 'pooja',
            'provider' => $this->providerDetail($provider),
            'offers' => $this->providerOffers($provider, $this->selectedCity($request)),
            'policy' => $this->policySummary(PolicyVersion::current('cancellation-refunds')),
            'reviews' => $this->providerReviews($provider),
            'availability' => $this->providerAvailability($provider),
        ]);
    }
}
