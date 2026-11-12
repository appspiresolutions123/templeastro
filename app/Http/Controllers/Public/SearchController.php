<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Public\PublicSearch;
use App\Services\Public\Seo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H S02 — unified search over published content. Internal search results are never indexed (REQ N07).
 */
class SearchController extends Controller
{
    public function __invoke(Request $request, PublicSearch $search): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'string', 'in:all,'.implode(',', PublicSearch::TYPES)],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $type = ($validated['type'] ?? 'all') === 'all' ? null : $validated['type'];

        $result = $query === ''
            ? null
            : $search->search($query, $type, (int) ($validated['page'] ?? 1));

        return Inertia::render('public/Search', [
            'seo' => Seo::make($query === '' ? __('Search') : __('Search results for “:query”', ['query' => $query]), __('Search published poojas, providers, temples, festivals, library articles and help.'), ['noindex' => true]),
            'query' => $query,
            'type' => $type ?? 'all',
            'counts' => $result['counts'] ?? null,
            'results' => $result['results'] ?? null,
            'suggestion' => $result['suggestion'] ?? null,
            'types' => collect(PublicSearch::TYPES)->map(fn (string $key): array => ['value' => $key, 'label' => match ($key) {
                'services' => __('Services'),
                'providers' => __('Providers'),
                'temples' => __('Temples'),
                'festivals' => __('Festivals'),
                'articles' => __('Library'),
                'help' => __('Help'),
            }])->values(),
        ]);
    }
}
