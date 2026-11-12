<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Services\Public\SearchAliases;
use App\Services\Public\Seo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H S05 help centre and H S06 help article.
 */
class HelpController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'in:'.implode(',', array_keys(HelpArticle::CATEGORIES))],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $terms = SearchAliases::expand($query);

        $articles = HelpArticle::query()
            ->published()
            ->when($validated['category'] ?? null, fn (Builder $q, string $category) => $q->where('category', $category))
            ->when($terms, function (Builder $q) use ($terms): void {
                foreach ($terms as $variants) {
                    $q->where(function (Builder $group) use ($variants): void {
                        foreach (['title', 'summary', 'body'] as $column) {
                            foreach ($variants as $variant) {
                                $group->orWhereRaw('LOWER('.$column.') LIKE ?', ['%'.$variant.'%']);
                            }
                        }
                    });
                }
            })
            ->orderBy('category')
            ->orderBy('sort')
            ->get();

        return Inertia::render('public/help/Index', [
            'seo' => Seo::make(__('Help centre'), __('Answers about booking, preparation, payments, cancellations, your account and content corrections.'), [
                'noindex' => $query !== '' || filled($validated['category'] ?? null),
            ]),
            'categories' => collect(HelpArticle::CATEGORIES)->map(fn (string $label, string $key): array => [
                'value' => $key,
                'label' => __($label),
                'count' => HelpArticle::query()->published()->where('category', $key)->count(),
            ])->values(),
            'articles' => $articles->map(fn (HelpArticle $article): array => $this->card($article))->values(),
            'filters' => ['q' => $query, 'category' => $validated['category'] ?? null],
        ]);
    }

    public function show(string $locale, string $slug): Response
    {
        $article = HelpArticle::query()->published()->where('slug', $slug)->firstOrFail();

        $related = HelpArticle::query()->published()
            ->where('category', $article->category)
            ->whereKeyNot($article->id)
            ->orderBy('sort')
            ->limit(4)
            ->get();

        $title = (string) $article->translated('title');

        return Inertia::render('public/help/Show', [
            'seo' => Seo::make($title, $article->translated('summary'), [
                'type' => 'article',
                'json_ld' => [Seo::breadcrumbs([
                    ['label' => __('Help centre'), 'href' => '/'.$locale.'/help'],
                    ['label' => $title],
                ])],
            ]),
            'article' => [
                ...$this->card($article),
                'html' => Str::markdown(str_replace('](/en/', '](/'.$locale.'/', (string) $article->translated('body')), ['html_input' => 'strip', 'allow_unsafe_links' => false]),
                'support_action' => $article->support_action,
                'reviewed_at' => $article->reviewed_at?->toDateString(),
                'is_fallback' => $locale !== 'en' && ! ($article->hasApprovedTranslation() && filled($article->translations[$locale]['body'] ?? null)),
            ],
            'related' => $related->map(fn (HelpArticle $item): array => $this->card($item))->values(),
        ]);
    }

    /**
     * @return array{title: string, slug: string, summary: string|null, category: string, category_label: string}
     */
    private function card(HelpArticle $article): array
    {
        return [
            'title' => (string) $article->translated('title'),
            'slug' => $article->slug,
            'summary' => $article->translated('summary'),
            'category' => $article->category,
            'category_label' => __(HelpArticle::CATEGORIES[$article->category] ?? $article->category),
        ];
    }
}
