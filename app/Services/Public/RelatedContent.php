<?php

namespace App\Services\Public;

use App\Models\Article;
use App\Models\City;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Cross-links between public content that only ever resolve to published targets
 * (REQ L "Search and cross-links": withdrawn targets fail gracefully by being omitted).
 */
class RelatedContent
{
    /**
     * The visitor's explicitly chosen city, else the configured default (never inferred silently).
     */
    public static function selectedCity(Request $request): ?City
    {
        $slug = $request->cookie('city') ?: config('temple.default_city');

        return City::query()->where('slug', $slug)->first() ?? City::query()->orderBy('sort')->first();
    }

    /**
     * Published pooja services whose title or summary mentions any spelling of the keywords.
     *
     * @param  list<string|null>  $keywords
     * @return list<array<string, mixed>>
     */
    public static function services(array $keywords, int $limit = 3, ?int $cityId = null): array
    {
        $variants = collect($keywords)
            ->filter()
            ->flatMap(fn (string $keyword): array => collect(SearchAliases::expand($keyword))->flatten()->all())
            ->filter(fn (string $variant): bool => mb_strlen($variant) >= 4)
            ->unique()
            ->values();

        if ($variants->isEmpty()) {
            return [];
        }

        return Service::query()
            ->published()
            ->with('category')
            ->where(function (Builder $query) use ($variants): void {
                foreach ($variants as $variant) {
                    $query->orWhereRaw('LOWER(title) LIKE ?', ['%'.$variant.'%'])
                        ->orWhereRaw('LOWER(summary) LIKE ?', ['%'.$variant.'%']);
                }
            })
            ->orderByDesc('is_featured')
            ->orderBy('title')
            ->get()
            ->filter(fn (Service $service): bool => $cityId === null || $service->coversCity($cityId))
            ->take($limit)
            ->map->toCard()
            ->values()
            ->all();
    }

    /**
     * Published library articles sharing at least one tag.
     *
     * @param  list<string|null>  $tags
     * @return list<array<string, mixed>>
     */
    public static function articles(array $tags, int $limit = 3, ?int $exceptId = null): array
    {
        $wanted = collect($tags)->filter()->map(fn (string $tag): string => SearchAliases::normalize($tag))->all();

        if ($wanted === []) {
            return [];
        }

        return Article::query()
            ->published()
            ->with('category')
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->latest('published_at')
            ->get()
            ->filter(fn (Article $article): bool => collect($article->tags ?? [])->map(fn (string $tag): string => SearchAliases::normalize($tag))->intersect($wanted)->isNotEmpty())
            ->take($limit)
            ->map->toCard()
            ->values()
            ->all();
    }
}
