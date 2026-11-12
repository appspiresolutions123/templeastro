<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\LibraryCategory;
use App\Models\User;
use App\Services\Ecosystem\CrossLinks;
use App\Services\Public\SearchAliases;
use App\Services\Public\Seo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * L S01–S03 — Dharma library home, category list and the article/verse reading template.
 */
class LibraryController extends Controller
{
    /**
     * Library entry types a category list can be narrowed to.
     */
    public const TYPES = ['article', 'verse'];

    /**
     * Category list orderings: newest first, A–Z and shortest read.
     */
    public const SORTS = ['newest', 'title', 'shortest'];

    /**
     * Reading-time buckets in minutes (inclusive bounds; null means open-ended).
     *
     * @var array<string, array{0: int, 1: int|null}>
     */
    public const LENGTHS = [
        'quick' => [0, 5],
        'medium' => [6, 10],
        'long' => [11, null],
    ];

    public function index(): Response
    {
        $categories = LibraryCategory::query()
            ->withCount(['articles' => fn (Builder $q) => $q->published()])
            ->orderBy('sort')
            ->get();

        return Inertia::render('public/dharma/Index', [
            'seo' => Seo::make(__('Dharma library'), __('Curated, reviewed introductions to Dharma, deities, rituals, scriptures, slokas and family observances — with sources.')),
            'categories' => $categories->map(fn (LibraryCategory $category): array => [...$category->toSummary(), 'article_count' => $category->articles_count])->values(),
            'recent' => Article::query()->published()->with('category')->latest('published_at')->limit(6)->get()->map->toCard()->values(),
            'verses' => Article::query()->published()->where('type', 'verse')->with('category')->orderBy('title')->limit(4)->get()->map->toCard()->values(),
        ]);
    }

    /**
     * Category list filtered by search, type, tradition and reading time with a chosen sort (L S02).
     * Unknown values are ignored.
     */
    public function category(Request $request, string $locale, string $slug): Response
    {
        $category = LibraryCategory::query()->where('slug', $slug)->firstOrFail();
        $traditions = $category->articles()->published()->whereNotNull('tradition')
            ->distinct()->orderBy('tradition')->pluck('tradition')->filter()->values()->all();

        $search = $request->query('q');
        $filters = [
            'q' => is_string($search) ? mb_substr(trim($search), 0, 80) : '',
            'type' => $this->allowedQuery($request, 'type', self::TYPES),
            'tradition' => $this->allowedQuery($request, 'tradition', $traditions),
            'length' => $this->allowedQuery($request, 'length', array_keys(self::LENGTHS)),
            'sort' => $this->allowedQuery($request, 'sort', self::SORTS) ?? 'newest',
        ];
        $length = $filters['length'] !== null ? self::LENGTHS[$filters['length']] : null;

        $query = $category->articles()
            ->published()
            ->with('category')
            ->when($filters['type'], fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['tradition'], fn (Builder $q, string $tradition) => $q->where('tradition', $tradition))
            ->when($length, fn (Builder $q, array $range) => $q->where('reading_minutes', '>=', $range[0])
                ->when($range[1] !== null, fn (Builder $q) => $q->where('reading_minutes', '<=', $range[1])))
            ->when($filters['q'] !== '', fn (Builder $q) => SearchAliases::constrain($q, $filters['q'], ['articles.title', 'articles.summary', 'articles.slug']));

        match ($filters['sort']) {
            'title' => $query->orderBy('title'),
            'shortest' => $query->orderBy('reading_minutes')->orderBy('title'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        $articles = $query
            ->paginate(9)
            ->withQueryString()
            ->through(fn (Article $article): array => $article->toCard());

        $name = (string) $category->translated('name');
        $isFiltered = $filters['type'] !== null || $filters['tradition'] !== null || $filters['length'] !== null || $filters['q'] !== '';

        return Inertia::render('public/dharma/Category', [
            'seo' => Seo::make($name, $category->translated('description'), [
                'noindex' => $articles->total() === 0 || $isFiltered,
                'keep_query' => ['page'],
                'json_ld' => [Seo::breadcrumbs([
                    ['label' => __('Dharma library'), 'href' => '/'.$locale.'/dharma'],
                    ['label' => $name],
                ])],
            ]),
            'category' => $category->toSummary(),
            'articles' => $articles,
            'filters' => $filters,
            'facets' => [
                'types' => $category->articles()->published()->distinct()->orderBy('type')->pluck('type')->values()->all(),
                'traditions' => $traditions,
            ],
            'publishedCount' => $category->articles()->published()->count(),
            'categories' => LibraryCategory::query()->orderBy('sort')->get()->map->toSummary()->values(),
        ]);
    }

    /**
     * Only accept a query value from an allowed list.
     *
     * @param  list<string>  $allowed
     */
    private function allowedQuery(Request $request, string $key, array $allowed): ?string
    {
        $value = $request->query($key);

        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    public function show(string $locale, string $slug): Response|\Symfony\Component\HttpFoundation\Response
    {
        $article = Article::query()->with('category')->where('slug', $slug)->firstOrFail();

        if ($article->status !== 'published') {
            abort_unless(in_array($article->status, ['archived', 'unpublished', 'withdrawn'], true), 404);

            return Inertia::render('public/dharma/Withdrawn', [
                'seo' => Seo::make(__('This article is no longer available'), null, ['noindex' => true]),
                'category' => $article->category?->toSummary(),
            ])->toResponse(request())->setStatusCode(410);
        }

        $title = (string) $article->translated('title');
        $locale = app()->getLocale();
        $hasTranslation = $locale === 'en' || ($article->hasApprovedTranslation() && filled($article->translations[$locale]['body'] ?? null));
        $blocks = collect($article->translated('body') ?? [])->values();
        $usedIds = [];

        $blocks = $blocks->map(function (array $block) use (&$usedIds): array {
            if (($block['type'] ?? null) === 'heading') {
                $id = Str::slug((string) ($block['text'] ?? '')) ?: 'section';
                $base = $id;
                $i = 2;

                while (in_array($id, $usedIds, true)) {
                    $id = $base.'-'.$i++;
                }

                $usedIds[] = $id;
                $block['id'] = $id;
            }

            return $block;
        });

        $toc = $blocks->where('type', 'heading')->map(fn (array $block): array => ['id' => $block['id'], 'text' => $block['text']])->values();
        $reviewer = $article->reviewed_by ? User::query()->whereKey($article->reviewed_by)->value('name') : null;
        $categoryName = $article->category ? (string) $article->category->translated('name') : null;

        $crumbs = [
            ['label' => __('Dharma library'), 'href' => '/'.$locale.'/dharma'],
            ...($article->category ? [['label' => (string) $categoryName, 'href' => '/'.$locale.'/dharma/category/'.$article->category->slug]] : []),
            ['label' => $title],
        ];

        return Inertia::render('public/dharma/Show', [
            'seo' => Seo::make($title, $article->translated('summary'), [
                'type' => 'article',
                'json_ld' => [
                    array_filter([
                        '@type' => 'Article',
                        'headline' => $title,
                        'description' => $article->translated('summary'),
                        'inLanguage' => $hasTranslation ? $locale : 'en',
                        'author' => ['@type' => 'Organization', 'name' => $article->author_name ?: config('app.name')],
                        'datePublished' => $article->published_at?->toIso8601String(),
                        'dateModified' => ($article->reviewed_at ?? $article->updated_at)?->toIso8601String(),
                        'publisher' => ['@type' => 'Organization', 'name' => config('app.name')],
                        'mainEntityOfPage' => url('/'.$locale.'/dharma/'.$article->slug),
                    ]),
                    Seo::breadcrumbs($crumbs),
                ],
            ]),
            'article' => [
                ...$article->toCard(),
                'body' => $blocks->all(),
                'toc' => $toc->count() >= 3 ? $toc->all() : [],
                'content_nature' => $article->content_nature,
                'author_name' => $article->author_name,
                'references' => $article->references ?? [],
                'rights' => $article->rights,
                'reviewer' => $reviewer,
                'review_due_at' => $article->review_due_at?->toDateString(),
                'published_at' => $article->published_at?->toDateString(),
                'language' => [
                    'requested' => $locale,
                    'shown' => $hasTranslation ? $locale : 'en',
                    'is_fallback' => ! $hasTranslation,
                ],
            ],
            'crossLinks' => app(CrossLinks::class)->forArticle($article),
            'related' => Article::query()->published()->with('category')
                ->where('library_category_id', $article->library_category_id)
                ->whereKeyNot($article->id)
                ->latest('published_at')
                ->limit(3)
                ->get()
                ->map->toCard()
                ->values(),
        ]);
    }
}
