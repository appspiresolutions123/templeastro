<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Page;
use App\Services\Public\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Static company pages: About (H S03), the accessibility statement (H S08) and editorial pages managed in admin.
 */
class PageController extends Controller
{
    /**
     * Page slugs served at their own top-level route instead of /pages/{slug}.
     */
    public const BUILT_IN = ['about', 'accessibility'];

    public function about(): Response
    {
        $organization = [
            '@type' => 'Organization',
            'name' => config('app.name'),
            'url' => url('/'),
            'email' => config('temple.support.email'),
        ];

        if ($page = $this->published('about')) {
            return $this->render($page, [$organization]);
        }

        return Inertia::render('public/About', [
            'seo' => Seo::make(__('About Temple Astro'), __('Our mission, how we work with independent providers and reviewers, and the relationships we do and do not have.'), [
                'json_ld' => [$organization],
            ]),
            'serviceZones' => City::query()->serviceZones()->orderBy('sort')->pluck('name'),
            'supportEmail' => config('temple.support.email'),
        ]);
    }

    public function accessibility(): Response
    {
        if ($page = $this->published('accessibility')) {
            return $this->render($page);
        }

        return Inertia::render('public/Accessibility', [
            'seo' => Seo::make(__('Accessibility statement'), __('Our accessibility target, how we test, known limitations and how to report a barrier.')),
            'reviewedAt' => '2026-10-24',
        ]);
    }

    /**
     * Any other published editorial page.
     */
    public function show(string $locale, string $slug): Response|RedirectResponse|HttpResponse
    {
        if (in_array($slug, self::BUILT_IN, true)) {
            return redirect()->to(url('/'.$locale.'/'.$slug), 301);
        }

        $page = Page::query()->where('slug', $slug)->firstOrFail();

        if ($page->status !== 'published') {
            abort_unless($page->status === 'archived', 404);

            return Inertia::render('public/Page', [
                'seo' => Seo::make(__('This page is no longer available'), null, ['noindex' => true]),
                'page' => null,
            ])->toResponse(request())->setStatusCode(410);
        }

        return $this->render($page);
    }

    /**
     * Published page for a slug, if one exists.
     */
    private function published(string $slug): ?Page
    {
        return Page::query()->published()->where('slug', $slug)->first();
    }

    /**
     * Render a published page.
     *
     * @param  list<array<string, mixed>>  $jsonLd
     */
    private function render(Page $page, array $jsonLd = []): Response
    {
        $locale = app()->getLocale();
        $title = (string) $page->translated('title');
        $card = $page->toCard();

        return Inertia::render('public/Page', [
            'seo' => Seo::make($title, $page->translated('seo_description') ?: $page->translated('summary'), [
                'image' => $card['image_url'],
                'json_ld' => [...$jsonLd, Seo::breadcrumbs([
                    ['label' => __('Home'), 'href' => '/'.$locale],
                    ['label' => $title],
                ])],
            ]),
            'page' => [
                ...$card,
                'html' => Str::markdown(str_replace('](/en/', '](/'.$locale.'/', (string) $page->translated('body')), ['html_input' => 'strip', 'allow_unsafe_links' => false]),
                'is_fallback' => $locale !== 'en' && ! ($page->hasApprovedTranslation() && filled($page->translations[$locale]['body'] ?? null)),
            ],
        ]);
    }
}
