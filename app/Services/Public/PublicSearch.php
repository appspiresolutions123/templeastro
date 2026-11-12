<?php

namespace App\Services\Public;

use App\Enums\ProviderType;
use App\Models\Article;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\HelpArticle;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Unified search over PUBLISHED public content only (REQ H03): services, bookable providers,
 * temples, festivals, library articles and help answers. Never touches bookings, cases or other private data.
 *
 * Relevance is deterministic: title matches outrank body matches, then a fixed type order, then title.
 */
class PublicSearch
{
    public const TYPES = ['services', 'providers', 'temples', 'festivals', 'articles', 'help'];

    private const PER_TYPE_LIMIT = 60;

    private const TYPE_WEIGHT = ['services' => 6, 'providers' => 5, 'temples' => 4, 'festivals' => 3, 'articles' => 2, 'help' => 1];

    /**
     * @return array{counts: array<string, int>, results: LengthAwarePaginator<int, array<string, mixed>>, suggestion: string|null}
     */
    public function search(string $query, ?string $type, int $page = 1, int $perPage = 12): array
    {
        $isScript = (bool) preg_match('/[^\x00-\x7F]/', $query);
        [$terms, $suggestion] = $isScript ? [[], null] : $this->withTypoTolerance(SearchAliases::expand($query));

        $byType = collect(self::TYPES)->mapWithKeys(fn (string $key): array => [
            $key => ($terms === [] && ! $isScript) ? collect() : $this->{'search'.ucfirst($key)}($terms, trim($query), $isScript),
        ]);

        $counts = $byType->map->count()->all();
        $counts['all'] = array_sum($counts);

        $pool = $type && in_array($type, self::TYPES, true) ? $byType[$type] : $byType->flatten(1);

        $sorted = $pool
            ->sortBy([
                fn (array $a, array $b): int => $b['score'] <=> $a['score'],
                fn (array $a, array $b): int => self::TYPE_WEIGHT[$b['type']] <=> self::TYPE_WEIGHT[$a['type']],
                fn (array $a, array $b): int => strcmp($a['title'], $b['title']),
            ])
            ->values();

        $results = new LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->map(fn (array $item): array => collect($item)->except('score')->all())->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );

        return ['counts' => $counts, 'results' => $results, 'suggestion' => $counts['all'] > 0 ? $suggestion : null];
    }

    /**
     * @param  list<list<string>>  $terms
     * @return Collection<int, array<string, mixed>>
     */
    private function searchServices(array $terms, string $raw, bool $isScript): Collection
    {
        $models = $this->find(Service::query()->published()->with('category'), ['title', 'summary', 'slug', 'tradition'], $terms, $raw, $isScript, ['title', 'summary']);

        return $models->map(fn (Service $service): array => $this->item('services', __('Service'), $service->translated('title'), $service->translated('summary'), $this->servicePath($service), $service->priceLabel(), $terms, $raw));
    }

    /**
     * @param  list<list<string>>  $terms
     * @return Collection<int, array<string, mixed>>
     */
    private function searchProviders(array $terms, string $raw, bool $isScript): Collection
    {
        $models = $this->find(Provider::query()->bookable()->whereIn('type', ProviderType::serviceTypes())->with('city'), ['name', 'headline', 'slug', 'specializations', 'traditions'], $terms, $raw, $isScript, ['name', 'headline']);

        return $models->map(fn (Provider $provider): array => $this->item('providers', __($provider->type->label()), $provider->translated('name'), $provider->translated('headline'), $this->providerPath($provider), $provider->city?->translated('name'), $terms, $raw));
    }

    /**
     * @param  list<list<string>>  $terms
     * @return Collection<int, array<string, mixed>>
     */
    private function searchTemples(array $terms, string $raw, bool $isScript): Collection
    {
        $models = $this->find(Temple::query()->published()->with('city'), ['name', 'local_name', 'aliases', 'deity', 'tradition', 'slug'], $terms, $raw, $isScript, ['name'], ['city' => ['name', 'aliases']]);

        return $models->map(fn (Temple $temple): array => $this->item('temples', __('Temple'), $temple->translated('name'), $temple->deity, '/temples/'.$temple->slug, $temple->city?->translated('name'), $terms, $raw));
    }

    /**
     * @param  list<list<string>>  $terms
     * @return Collection<int, array<string, mixed>>
     */
    private function searchFestivals(array $terms, string $raw, bool $isScript): Collection
    {
        $query = Festival::query()
            ->where('status', 'published')
            ->whereHas('occurrences', fn (Builder $q) => $q->published())
            ->with(['occurrences' => fn ($q) => $q->published()->orderBy('starts_on')]);

        $models = $this->find($query, ['name', 'slug', 'deity', 'summary'], $terms, $raw, $isScript, ['name', 'summary']);
        $today = now()->toDateString();

        return $models->map(function (Festival $festival) use ($terms, $raw, $today): array {
            /** @var FestivalOccurrence $occurrence */
            $occurrence = $festival->occurrences->first(fn (FestivalOccurrence $o): bool => ($o->ends_on ?? $o->starts_on)->toDateString() >= $today)
                ?? $festival->occurrences->last();

            return $this->item('festivals', __('Festival'), $festival->translated('name'), $festival->translated('summary'), '/festivals/'.$occurrence->year.'/'.$festival->slug, $occurrence->starts_on->toDateString(), $terms, $raw);
        });
    }

    /**
     * @param  list<list<string>>  $terms
     * @return Collection<int, array<string, mixed>>
     */
    private function searchArticles(array $terms, string $raw, bool $isScript): Collection
    {
        $models = $this->find(Article::query()->published()->with('category'), ['title', 'summary', 'slug', 'tags', 'tradition'], $terms, $raw, $isScript, ['title', 'summary']);

        return $models->map(fn (Article $article): array => $this->item('articles', $article->type === 'verse' ? __('Verse') : __('Library article'), $article->translated('title'), $article->translated('summary'), '/dharma/'.$article->slug, $article->category?->translated('name'), $terms, $raw));
    }

    /**
     * Published help-centre answers (booking, payments, privacy questions).
     *
     * @param  list<list<string>>  $terms
     * @return Collection<int, array<string, mixed>>
     */
    private function searchHelp(array $terms, string $raw, bool $isScript): Collection
    {
        $models = $this->find(HelpArticle::query()->published(), ['title', 'summary', 'slug'], $terms, $raw, $isScript, ['title', 'summary']);

        return $models->map(fn (HelpArticle $article): array => $this->item('help', __('Help'), $article->translated('title'), $article->translated('summary'), '/help/'.$article->slug, isset(HelpArticle::CATEGORIES[$article->category]) ? __(HelpArticle::CATEGORIES[$article->category]) : null, $terms, $raw));
    }

    /**
     * Every term must match at least one column (or related column) through any of its variants.
     * Indic-script queries also match approved translations, which are stored JSON-escaped.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @param  list<list<string>>  $terms
     * @param  list<string>  $translatable
     * @param  array<string, list<string>>  $relations
     * @return Collection<int, TModel>
     */
    private function find(Builder $query, array $columns, array $terms, string $raw, bool $isScript, array $translatable, array $relations = []): Collection
    {
        if ($isScript) {
            $needle = mb_strtolower($raw);

            return (clone $query)->limit(500)->get()
                ->filter(function (Model $model) use ($needle, $columns, $translatable): bool {
                    foreach ([...$columns, ...$translatable] as $column) {
                        $value = in_array($column, $translatable, true) && method_exists($model, 'translated')
                            ? $model->translated($column, 'te')
                            : $model->getAttribute($column);

                        if (is_string($value) && str_contains(mb_strtolower($value), $needle)) {
                            return true;
                        }
                    }

                    return false;
                })
                ->take(self::PER_TYPE_LIMIT)
                ->values();
        }

        foreach ($terms as $variants) {
            $query->where(function (Builder $group) use ($columns, $variants, $relations): void {
                foreach ($columns as $column) {
                    foreach ($variants as $variant) {
                        $group->orWhereRaw('LOWER('.$group->getModel()->qualifyColumn($column).') LIKE ?', ['%'.$variant.'%']);
                    }
                }

                foreach ($relations as $relation => $relationColumns) {
                    $group->orWhereHas($relation, function (Builder $related) use ($relationColumns, $variants): void {
                        $related->where(function (Builder $inner) use ($relationColumns, $variants): void {
                            foreach ($relationColumns as $column) {
                                foreach ($variants as $variant) {
                                    $inner->orWhereRaw('LOWER('.$inner->getModel()->qualifyColumn($column).') LIKE ?', ['%'.$variant.'%']);
                                }
                            }
                        });
                    });
                }
            });
        }

        return $query->limit(self::PER_TYPE_LIMIT)->get();
    }

    /**
     * @param  list<list<string>>  $terms
     * @return array<string, mixed>
     */
    private function item(string $type, string $label, ?string $title, ?string $summary, string $path, ?string $meta, array $terms, string $raw): array
    {
        $title = (string) $title;
        $normalizedTitle = SearchAliases::normalize($title);
        $normalizedQuery = SearchAliases::normalize($raw);

        $score = match (true) {
            $normalizedQuery !== '' && $normalizedTitle === $normalizedQuery => 100,
            $normalizedQuery !== '' && str_starts_with($normalizedTitle, $normalizedQuery) => 70,
            collect($terms)->every(fn (array $variants): bool => collect($variants)->contains(fn (string $v): bool => str_contains($normalizedTitle, $v))) => 50,
            collect($terms)->flatten()->contains(fn (string $v): bool => str_contains($normalizedTitle, $v)) => 30,
            default => 10,
        };

        return [
            'type' => $type,
            'type_label' => $label,
            'title' => $title,
            'summary' => $summary,
            'url' => '/'.app()->getLocale().$path,
            'meta' => $meta,
            'score' => $score,
        ];
    }

    /**
     * Adds near-miss vocabulary words (Levenshtein ≤ 1, or ≤ 2 for long words) to unknown tokens.
     *
     * @param  list<list<string>>  $terms
     * @return array{0: list<list<string>>, 1: string|null}
     */
    private function withTypoTolerance(array $terms): array
    {
        if ($terms === []) {
            return [[], null];
        }

        $vocabulary = $this->vocabulary();
        $corrections = [];

        foreach ($terms as $index => $variants) {
            $token = $variants[0];

            if (mb_strlen($token) < 4 || collect($variants)->contains(fn (string $v): bool => isset($vocabulary[$v]))) {
                continue;
            }

            $limit = mb_strlen($token) >= 7 ? 2 : 1;
            $best = null;
            $bestDistance = PHP_INT_MAX;

            foreach (array_keys($vocabulary) as $word) {
                if (abs(strlen($word) - strlen($token)) > $limit) {
                    continue;
                }

                $distance = levenshtein($token, (string) $word);

                if ($distance <= $limit && $distance < $bestDistance) {
                    [$best, $bestDistance] = [(string) $word, $distance];
                }
            }

            if ($best !== null) {
                $terms[$index][] = $best;
                $corrections[$token] = $best;
            }
        }

        $suggestion = $corrections ? strtr(SearchAliases::normalize(collect($terms)->map(fn (array $v): string => $v[0])->implode(' ')), $corrections) : null;

        return [$terms, $suggestion];
    }

    /**
     * Words from published titles and names, cached briefly.
     *
     * @return array<string, true>
     */
    private function vocabulary(): array
    {
        return Cache::remember('public-search.vocabulary', 600, function (): array {
            $texts = collect()
                ->merge(Service::query()->published()->pluck('title'))
                ->merge(Provider::query()->bookable()->whereIn('type', ProviderType::serviceTypes())->pluck('name'))
                ->merge(Temple::query()->published()->get(['name', 'deity', 'aliases'])->flatMap(fn (Temple $t): array => [$t->name, $t->deity, ...($t->aliases ?? [])]))
                ->merge(Festival::query()->where('status', 'published')->pluck('name'))
                ->merge(Article::query()->published()->pluck('title'))
                ->merge(collect(SearchAliases::GROUPS)->flatten());

            return $texts
                ->flatMap(fn (?string $text): array => explode(' ', SearchAliases::normalize((string) $text)))
                ->filter(fn (string $word): bool => strlen($word) >= 4)
                ->unique()
                ->mapWithKeys(fn (string $word): array => [$word => true])
                ->all();
        });
    }

    private function servicePath(Service $service): string
    {
        return $service->domain->value === 'pooja'
            ? '/poojas/'.$service->slug
            : '/'.$service->domain->value.'/services/'.$service->slug;
    }

    private function providerPath(Provider $provider): string
    {
        return match ($provider->type->value) {
            'priest' => '/priests/'.$provider->slug,
            'astrologer' => '/astrology/experts/'.$provider->slug,
            default => '/vastu/experts/'.$provider->slug,
        };
    }
}
