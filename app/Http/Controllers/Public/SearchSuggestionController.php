<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Public\PublicSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Instant search suggestions for the header and search page: the top matches from PUBLISHED
 * public content only (the same index as the full results page), rate limited per visitor.
 */
class SearchSuggestionController extends Controller
{
    public const LIMIT = 6;

    public function __invoke(Request $request, PublicSearch $search): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($query) < 2) {
            return $this->respond($query, [], 0, null);
        }

        $result = $search->search($query, null, 1, self::LIMIT);

        return $this->respond(
            $query,
            collect($result['results']->items())->map(fn (array $item): array => [
                'type' => $item['type'],
                'type_label' => $item['type_label'],
                'title' => $item['title'],
                'meta' => $item['meta'],
                'url' => $item['url'],
            ])->values()->all(),
            (int) $result['counts']['all'],
            $result['suggestion'],
        );
    }

    /**
     * @param  list<array{type: string, type_label: string, title: string, meta: string|null, url: string}>  $items
     */
    private function respond(string $query, array $items, int $total, ?string $suggestion): JsonResponse
    {
        return response()->json([
            'query' => $query,
            'items' => $items,
            'total' => $total,
            'suggestion' => $suggestion,
            'all_url' => '/'.app()->getLocale().'/search'.($query !== '' ? '?q='.rawurlencode($query) : ''),
        ])->header('X-Robots-Tag', 'noindex');
    }
}
