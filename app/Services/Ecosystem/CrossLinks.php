<?php

namespace App\Services\Ecosystem;

use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Models\Article;
use App\Models\City;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use App\Services\Public\RelatedContent;
use App\Services\Public\SearchAliases;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Ecosystem cross-links between temples, festivals, poojas/services and library articles.
 *
 * Curated links are JSON id arrays on each record (edited through content review) and are read in
 * BOTH directions, so a festival listing a temple also appears on that temple. When nothing is
 * curated a section falls back to transparent automatic suggestions (same deity, tag or city) and
 * is flagged `suggested`. Every target is published/bookable; withdrawn targets are simply omitted.
 */
class CrossLinks
{
    /**
     * Alias groups (see SearchAliases) that name deities; the first member is the canonical key.
     *
     * @var list<string>
     */
    public const DEITY_KEYS = ['hanuman', 'shiva', 'vishnu', 'venkateswara', 'ganesha', 'lakshmi', 'durga', 'murugan', 'narasimha', 'rama', 'krishna', 'saraswati'];

    /**
     * Words in deity fields that never identify a deity on their own.
     *
     * @var list<string>
     */
    private const STOPWORDS = ['temple', 'swamy', 'swami', 'sri', 'shri', 'and', 'devi', 'ammavaru', 'ammavari', 'thalli', 'deva', 'maha'];

    /**
     * Related sections for a temple page.
     *
     * @return array{festivals: list<array<string, mixed>>, festivals_suggested: bool, services: list<array<string, mixed>>, services_curated: bool, priests: list<array<string, mixed>>, articles: list<array<string, mixed>>, articles_suggested: bool}
     */
    public function forTemple(Temple $temple): array
    {
        $festivalIds = $this->linkedIds($temple, 'related_festival_ids', Festival::class, 'related_temple_ids');
        $festivals = $this->festivalCards($this->publishedFestivals()->whereKey($festivalIds)->get()->sortBy(fn (Festival $f) => array_search($f->id, $festivalIds, true)));
        $festivalsSuggested = false;

        if ($festivals === []) {
            $keys = self::deityKeys($temple->deity, true);
            $festivals = $this->festivalCards($this->publishedFestivals()->get()->filter(fn (Festival $f) => array_intersect($keys, self::deityKeys($f->deity, true)) !== [])->take(4));
            $festivalsSuggested = $festivals !== [];
        }

        $serviceIds = $this->linkedIds($temple, 'related_service_ids', Service::class, 'related_temple_ids');
        $articleIds = $this->linkedIds($temple, 'related_article_ids', Article::class, 'related_temple_ids');
        $articles = $this->articleCards($articleIds);
        $articlesSuggested = false;

        if ($articles === []) {
            $articles = RelatedContent::articles([...self::deityKeys($temple->deity, true), $temple->deity], 3);
            $articlesSuggested = $articles !== [];
        }

        return [
            'festivals' => array_slice($festivals, 0, 4),
            'festivals_suggested' => $festivalsSuggested,
            'services' => $this->serviceCards($serviceIds),
            'services_curated' => $serviceIds !== [],
            'priests' => $temple->city_id ? $this->priestsServing($temple->city_id) : [],
            'articles' => $articles,
            'articles_suggested' => $articlesSuggested,
        ];
    }

    /**
     * Related sections for a festival page.
     *
     * @return array{services: list<array<string, mixed>>, services_curated: bool, temples: list<array<string, mixed>>, temples_suggested: bool, articles: list<array<string, mixed>>, articles_curated: bool}
     */
    public function forFestival(Festival $festival): array
    {
        $serviceIds = $this->linkedIds($festival, 'related_service_ids', Service::class, 'related_festival_ids');
        $templeIds = $this->linkedIds($festival, 'related_temple_ids', Temple::class, 'related_festival_ids');
        $articleIds = $this->linkedIds($festival, 'related_article_ids', Article::class, 'related_festival_ids');

        $temples = $this->templeCards($templeIds);
        $templesSuggested = false;

        if ($temples === []) {
            $keys = self::deityKeys($festival->deity, true);
            $temples = $keys === [] ? [] : $this->templesMatching($keys);
            $templesSuggested = $temples !== [];
        }

        return [
            'services' => $this->serviceCards($serviceIds),
            'services_curated' => $serviceIds !== [],
            'temples' => $temples,
            'temples_suggested' => $templesSuggested,
            'articles' => $this->articleCards($articleIds),
            'articles_curated' => $articleIds !== [],
        ];
    }

    /**
     * Related sections for a service (pooja, astrology or Vastu) page.
     *
     * @return array{festivals: list<array<string, mixed>>, temples: list<array<string, mixed>>, articles: list<array<string, mixed>>, suggested: array{festivals: bool, temples: bool, articles: bool}}
     */
    public function forService(Service $service): array
    {
        $festivalIds = $this->linkedIds($service, 'related_festival_ids', Festival::class, 'related_service_ids');
        $templeIds = $this->linkedIds($service, 'related_temple_ids', Temple::class, 'related_service_ids');
        $articleIds = $this->linkedIds($service, 'related_article_ids', Article::class, 'related_service_ids');
        $keys = self::deityKeys($service->title.' '.$service->summary, false);
        $suggested = ['festivals' => false, 'temples' => false, 'articles' => false];

        $festivals = $this->festivalCards($this->publishedFestivals()->whereKey($festivalIds)->get()->sortBy(fn (Festival $f) => array_search($f->id, $festivalIds, true)));

        if ($festivals === [] && $keys !== []) {
            $festivals = $this->festivalCards($this->publishedFestivals()->get()->filter(fn (Festival $f) => array_intersect($keys, self::deityKeys($f->deity, true)) !== [])->take(3));
            $suggested['festivals'] = $festivals !== [];
        }

        $temples = $this->templeCards($templeIds);

        if ($temples === [] && $keys !== [] && $service->domain === ServiceDomain::Pooja) {
            $temples = $this->templesMatching($keys);
            $suggested['temples'] = $temples !== [];
        }

        $articles = $this->articleCards($articleIds);

        if ($articles === []) {
            $words = collect(explode(' ', SearchAliases::normalize((string) $service->title)))->filter(fn (string $w) => mb_strlen($w) >= 5)->all();
            $articles = RelatedContent::articles([...$keys, ...$words], 3);
            $suggested['articles'] = $articles !== [];
        }

        return [
            'festivals' => array_slice($festivals, 0, 3),
            'temples' => $temples,
            'articles' => $articles,
            'suggested' => $suggested,
        ];
    }

    /**
     * Related sections for a library article.
     *
     * @return array{services: list<array<string, mixed>>, temples: list<array<string, mixed>>, festivals: list<array<string, mixed>>, suggested: array{services: bool, temples: bool, festivals: bool}}
     */
    public function forArticle(Article $article): array
    {
        $serviceIds = $this->linkedIds($article, 'related_service_ids', Service::class, 'related_article_ids');
        $templeIds = $this->linkedIds($article, 'related_temple_ids', Temple::class, 'related_article_ids');
        $festivalIds = $this->linkedIds($article, 'related_festival_ids', Festival::class, 'related_article_ids');
        $tags = $article->tags ?? [];
        $keys = self::deityKeys(implode(' ', $tags).' '.$article->title, false);
        $suggested = ['services' => false, 'temples' => false, 'festivals' => false];

        $services = $this->serviceCards($serviceIds);

        if ($services === [] && $tags !== []) {
            $services = RelatedContent::services([...$tags, ...$keys], 3);
            $suggested['services'] = $services !== [];
        }

        $temples = $this->templeCards($templeIds);

        if ($temples === [] && $keys !== []) {
            $temples = $this->templesMatching($keys);
            $suggested['temples'] = $temples !== [];
        }

        $festivals = $this->festivalCards($this->publishedFestivals()->whereKey($festivalIds)->get()->sortBy(fn (Festival $f) => array_search($f->id, $festivalIds, true)));

        if ($festivals === [] && $tags !== []) {
            $normalizedTags = collect($tags)->map(fn (string $tag) => SearchAliases::normalize($tag))->filter(fn (string $tag) => mb_strlen($tag) >= 4)->all();
            $festivals = $this->festivalCards($this->publishedFestivals()->get()->filter(function (Festival $festival) use ($normalizedTags, $keys): bool {
                $haystack = str_replace('-', ' ', $festival->slug).' '.SearchAliases::normalize((string) $festival->name);

                return collect($normalizedTags)->contains(fn (string $tag) => str_contains($haystack, $tag))
                    || array_intersect($keys, self::deityKeys($festival->deity, true)) !== [];
            })->take(3));
            $suggested['festivals'] = $festivals !== [];
        }

        return [
            'services' => $services,
            'temples' => $temples,
            'festivals' => array_slice($festivals, 0, 3),
            'suggested' => $suggested,
        ];
    }

    /**
     * Canonical deity keys mentioned in free text ("Rudreshwara (Shiva)" → shiva, "Kanaka Mahalakshmi" → lakshmi).
     * With leftovers, unknown words (e.g. "Mahakali") are kept too so exact deity names still match.
     *
     * @return list<string>
     */
    public static function deityKeys(?string $text, bool $withLeftovers = false): array
    {
        $groups = collect(SearchAliases::GROUPS)->filter(fn (array $group) => in_array($group[0], self::DEITY_KEYS, true));
        $keys = [];

        foreach (explode(' ', SearchAliases::normalize((string) $text)) as $token) {
            if (mb_strlen($token) < 4) {
                continue;
            }

            $matched = false;

            foreach ($groups as $group) {
                foreach ($group as $alias) {
                    if (! str_contains($alias, ' ') && ($token === $alias || (mb_strlen($alias) >= 5 && str_contains($token, $alias)))) {
                        $keys[] = $group[0];
                        $matched = true;
                        break;
                    }
                }
            }

            if (! $matched && $withLeftovers && ! in_array($token, self::STOPWORDS, true)) {
                $keys[] = $token;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Next published date card for each festival (upcoming primary first, else the latest published).
     *
     * @param  iterable<Festival>  $festivals
     * @return list<array<string, mixed>>
     */
    public function festivalCards(iterable $festivals): array
    {
        $today = now('Asia/Kolkata')->toDateString();
        $cards = [];

        foreach ($festivals as $festival) {
            $occurrence = $this->nextOccurrence($festival, $today);

            if ($occurrence !== null) {
                $occurrence->setRelation('festival', $festival);
                $cards[] = $occurrence->toCard();
            }
        }

        return $cards;
    }

    /**
     * The festival's next published occurrence (primary preferred), else its most recent one.
     */
    public function nextOccurrence(Festival $festival, ?string $from = null): ?FestivalOccurrence
    {
        $from ??= now('Asia/Kolkata')->toDateString();

        return $festival->occurrences()->published()->whereDate('starts_on', '>=', $from)
            ->orderByDesc('is_primary')->orderBy('starts_on')->first()
            ?? $festival->occurrences()->published()->orderByDesc('starts_on')->first();
    }

    /**
     * Published festivals with at least one published date.
     *
     * @return Builder<Festival>
     */
    public function publishedFestivals(): Builder
    {
        return Festival::query()->where('status', 'published')->whereHas('occurrences', fn (Builder $q) => $q->published());
    }

    /**
     * Bookable priests who serve a city (home visits there or based there).
     *
     * @return list<array<string, mixed>>
     */
    public function priestsServing(int $cityId, int $limit = 4): array
    {
        return Provider::query()->bookable()->with('city')
            ->where('type', ProviderType::Priest)
            ->where(fn (Builder $q) => $q->where('city_id', $cityId)->orWhereJsonContains('service_city_ids', $cityId))
            ->orderByDesc('experience_years')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map->toCard()
            ->values()
            ->all();
    }

    /**
     * Published astrology services that help choose a muhurtham, most specific first.
     *
     * @return list<array<string, mixed>>
     */
    public function muhurthamServices(int $limit = 2): array
    {
        return Service::query()->published()->with('category')
            ->where('domain', ServiceDomain::Astrology)
            ->orderByRaw("CASE WHEN LOWER(title) LIKE '%muhurt%' OR slug LIKE '%muhurt%' THEN 0 ELSE 1 END")
            ->orderByDesc('is_featured')
            ->orderBy('title')
            ->limit($limit)
            ->get()
            ->map->toCard()
            ->values()
            ->all();
    }

    /**
     * Selected city for "near you" links, preferring one with Panchangam coverage.
     */
    public function panchangamCity(?City $preferred): ?City
    {
        return $preferred?->is_panchangam_supported
            ? $preferred
            : City::query()->where('is_panchangam_supported', true)->orderBy('sort')->first();
    }

    /**
     * Curated ids on a record plus records of another type that curated a link back to it.
     *
     * @param  class-string<Model>  $reverseModel
     * @return list<int>
     */
    public function linkedIds(Model $model, string $column, string $reverseModel, string $reverseColumn): array
    {
        $own = collect($model->getAttribute($column) ?? [])->map(fn ($id) => (int) $id);
        $reverse = $reverseModel::query()->whereJsonContains($reverseColumn, (int) $model->getKey())->orderBy('id')->pluck('id');

        return $own->merge($reverse)->unique()->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function serviceCards(array $ids, int $limit = 3): array
    {
        return $this->ordered(Service::query()->published()->with('category')->whereKey($ids)->get(), $ids)->take($limit)->map->toCard()->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function templeCards(array $ids, int $limit = 3): array
    {
        return $this->ordered(Temple::query()->published()->with('city')->whereKey($ids)->get(), $ids)->take($limit)->map->toCard()->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function articleCards(array $ids, int $limit = 3): array
    {
        return $this->ordered(Article::query()->published()->with('category')->whereKey($ids)->get(), $ids)->take($limit)->map->toCard()->values()->all();
    }

    /**
     * Published temples whose deity matches any of the keys.
     *
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private function templesMatching(array $keys, int $limit = 3): array
    {
        return Temple::query()->published()->with('city')->orderBy('name')->get()
            ->filter(fn (Temple $temple) => array_intersect($keys, self::deityKeys($temple->deity, true)) !== [])
            ->take($limit)
            ->map->toCard()
            ->values()
            ->all();
    }

    /**
     * Keep the curated order of ids.
     *
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $models
     * @param  list<int>  $ids
     * @return Collection<int, TModel>
     */
    private function ordered(Collection $models, array $ids): Collection
    {
        return $models->sortBy(fn (Model $model) => array_search((int) $model->getKey(), $ids, true))->values();
    }
}
