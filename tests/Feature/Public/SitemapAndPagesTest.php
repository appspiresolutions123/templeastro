<?php

use App\Models\Article;
use App\Models\FestivalOccurrence;
use App\Models\HelpArticle;
use App\Models\PolicyVersion;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the sitemap lists published public URLs in both locales and nothing unpublished', function () {
    $temple = Temple::factory()->create();
    $draftTemple = Temple::factory()->draft()->create();
    $article = Article::factory()->create();
    $draftArticle = Article::factory()->draft()->create();
    $occurrence = FestivalOccurrence::factory()->on('2026-11-08')->create();
    PolicyVersion::factory()->create(['slug' => 'terms', 'status' => 'published']);

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = $response->getContent();

    expect($xml)
        ->toContain(url("/en/temples/{$temple->slug}"))
        ->toContain(url("/te/temples/{$temple->slug}"))
        ->toContain(url("/en/dharma/{$article->slug}"))
        ->toContain(url("/en/festivals/2026/{$occurrence->festival->slug}"))
        ->toContain(url('/en/policies/terms'))
        ->toContain('hreflang="te"')
        ->not->toContain($draftTemple->slug)
        ->not->toContain($draftArticle->slug)
        ->not->toContain('/account')
        ->not->toContain('/policies/cookies');
});

test('the policy page renders the current published version with cancellation tiers', function () {
    PolicyVersion::factory()->create(['slug' => 'cancellation-refunds', 'version' => 1, 'status' => 'published', 'title' => 'Old', 'body' => 'Old body', 'effective_at' => now()->subYear()]);
    PolicyVersion::factory()->create([
        'slug' => 'cancellation-refunds', 'version' => 2, 'status' => 'published', 'title' => 'Cancellation and refunds',
        'body' => "## Before you pay\n<script>alert(1)</script>Nothing is charged.",
        'rules' => ['tiers' => [['hours_before' => 24, 'refund_percent' => 50], ['hours_before' => 72, 'refund_percent' => 100], ['hours_before' => 0, 'refund_percent' => 0]]],
        'effective_at' => now()->subDay(),
    ]);
    PolicyVersion::factory()->create(['slug' => 'cancellation-refunds', 'version' => 3, 'status' => 'draft', 'title' => 'Future draft']);

    $this->get('/en/policies/cancellation-refunds')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/Policy')
        ->where('policy.version', 2)
        ->where('policy.title', 'Cancellation and refunds')
        ->where('policy.tiers.0.hours_before', 72)
        ->where('policy.html', fn (string $html) => str_contains($html, '<h2>Before you pay</h2>') && ! str_contains($html, '<script>')));

    $this->get('/en/policies/unknown')->assertNotFound();
});

test('help centre lists categories, filters by search and shows an article', function () {
    HelpArticle::create(['category' => 'payments', 'title' => 'Cancellation and refund tiers', 'slug' => 'tiers', 'summary' => 'Refunds', 'body' => 'Full refund **72 hours** before.', 'status' => 'published', 'reviewed_at' => now()]);
    HelpArticle::create(['category' => 'account', 'title' => 'Signing in', 'slug' => 'sign-in-help', 'body' => 'Use a one-time code.', 'status' => 'published']);
    HelpArticle::create(['category' => 'account', 'title' => 'Draft help', 'slug' => 'draft-help', 'body' => 'x', 'status' => 'draft']);

    $this->get('/en/help')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/help/Index')->has('articles', 2)->has('categories', count(HelpArticle::CATEGORIES)));
    $this->get('/en/help?q=refund')->assertInertia(fn (Assert $page) => $page->has('articles', 1)->where('articles.0.slug', 'tiers')->where('seo.noindex', true));
    $this->get('/en/help/tiers')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/help/Show')
        ->where('article.html', fn (string $html) => str_contains($html, '<strong>72 hours</strong>')));
    $this->get('/en/help/draft-help')->assertNotFound();
});

test('about and accessibility pages render with locale alternates', function () {
    $this->get('/te/about')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/About')
        ->where('seo.canonical', url('/te/about'))
        ->where('seo.alternates.0.href', url('/en/about')));

    $this->get('/en/accessibility')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/Accessibility'));
});
