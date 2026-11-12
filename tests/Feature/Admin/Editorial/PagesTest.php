<?php

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Http\Controllers\Public\SitemapController;
use App\Models\Article;
use App\Models\City;
use App\Models\ContentPlacement;
use App\Models\ContentVersion;
use App\Models\LibraryCategory;
use App\Models\Page;
use App\Models\Temple;
use App\Models\User;
use App\Services\Content\ContentPublisher;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * @return array<string, int>
 */
function pageChecklist(): array
{
    return ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1];
}

test('a page goes from draft to review to a published public page approved by another reviewer', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($editor)->post('/admin/content/page', ['title' => 'Community guidelines', 'slug' => 'community-guidelines'])
        ->assertSessionHasNoErrors();
    $page = Page::query()->where('slug', 'community-guidelines')->firstOrFail();
    expect($page->status)->toBe('draft');

    $this->actingAs($editor)->get("/admin/content/page/{$page->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->component('admin/content/Edit')
            ->where('record.public_path', '/en/pages/community-guidelines'));

    $this->actingAs($editor)->put("/admin/content/page/{$page->id}", ['locale' => 'en', 'data' => [
        'title' => 'Community guidelines',
        'summary' => 'How we keep reviews and messages respectful.',
        'body' => "## Be kind\n\nTreat providers with respect.<script>alert(1)</script>",
        'seo_description' => 'Respectful conduct on Temple Astro.',
        'image_path' => 'storage/media/guidelines.webp',
    ]])->assertSessionHasNoErrors();
    $this->actingAs($editor)->post("/admin/content/page/{$page->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();

    $version = ContentVersion::query()->where('versionable_id', $page->id)->where('versionable_type', $page->getMorphClass())->firstOrFail();
    expect($version->status)->toBe(ContentStatus::InReview);

    $this->get('/en/pages/community-guidelines')->assertNotFound();

    $this->actingAs($reviewer)->get("/admin/reviews/{$version->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->component('admin/reviews/Show')
            ->where('record.type', 'page')
            ->where('diff', fn ($diff) => collect($diff)->firstWhere('field', 'body')['changed'] === true
                && collect($diff)->firstWhere('field', 'image_path')['after'] === 'storage/media/guidelines.webp'));

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => pageChecklist()])
        ->assertRedirect('/admin/reviews');

    expect($page->refresh()->status)->toBe('published')
        ->and($page->reviewed_by)->toBe($reviewer->id)
        ->and($page->published_at)->not->toBeNull();

    $this->get('/en/pages/community-guidelines')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->component('public/Page')
        ->where('page.title', 'Community guidelines')
        ->where('page.image_url', asset('storage/media/guidelines.webp'))
        ->where('page.reviewed_at', now()->toDateString())
        ->where('page.html', fn (string $html) => str_contains($html, '<h2>Be kind</h2>') && ! str_contains($html, '<script>'))
        ->where('seo.description', 'Respectful conduct on Temple Astro.')
        ->where('seo.noindex', false));

    Cache::forget(SitemapController::CACHE_KEY);
    expect($this->get('/sitemap.xml')->getContent())->toContain(url('/en/pages/community-guidelines'));
});

test('a page slug must be unique and well formed', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    Page::factory()->create(['slug' => 'taken']);

    $this->actingAs($editor)->post('/admin/content/page', ['title' => 'Taken', 'slug' => 'taken'])->assertSessionHasErrors('slug');
    $this->actingAs($editor)->post('/admin/content/page', ['title' => 'Bad', 'slug' => 'Bad Slug!'])->assertSessionHasErrors('slug');
});

test('the author of a page version cannot approve it', function () {
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $page = Page::factory()->draft()->create();
    $publisher = app(ContentPublisher::class);
    $version = $publisher->submit($publisher->saveDraft($page, ['title' => 'Own work', 'summary' => 'Summary', 'body' => 'Body'], $reviewer), $reviewer);

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => pageChecklist()])
        ->assertSessionHasErrors('domain');

    expect($page->refresh()->status)->toBe('draft')->and($version->refresh()->status)->toBe(ContentStatus::InReview);
});

test('draft pages are not found and archived pages are gone', function () {
    $draft = Page::factory()->draft()->create();
    $archived = Page::factory()->archived()->create();

    $this->get("/en/pages/{$draft->slug}")->assertNotFound();
    $this->get("/en/pages/{$archived->slug}")->assertStatus(410)->assertInertia(fn (Assert $inertia) => $inertia
        ->component('public/Page')
        ->where('page', null)
        ->where('seo.noindex', true));
    $this->get('/en/pages/missing')->assertNotFound();
});

test('an approved Telugu translation renders on the Telugu page', function () {
    $page = Page::factory()->translated('te', ['title' => 'సంఘ మార్గదర్శకాలు', 'body' => '## గౌరవం'])->create(['slug' => 'guidelines', 'title' => 'Guidelines']);

    $this->get('/te/pages/guidelines')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->where('page.title', 'సంఘ మార్గదర్శకాలు')
        ->where('page.is_fallback', false)
        ->where('page.html', fn (string $html) => str_contains($html, 'గౌరవం')));

    $this->get('/en/pages/guidelines')->assertInertia(fn (Assert $inertia) => $inertia->where('page.title', 'Guidelines'));

    $page->update(['translations' => ['te' => ['title' => 'Unapproved', 'approved' => false]]]);
    $this->get('/te/pages/guidelines')->assertInertia(fn (Assert $inertia) => $inertia
        ->where('page.title', 'Guidelines')
        ->where('page.is_fallback', true));
});

test('the about and accessibility routes use their published page when one exists', function () {
    $this->get('/en/about')->assertInertia(fn (Assert $inertia) => $inertia->component('public/About'));

    Page::factory()->create(['slug' => 'about', 'title' => 'About us, edited', 'body' => 'Edited mission.', 'image_path' => 'images/stock/aarti.webp']);
    Page::factory()->draft()->create(['slug' => 'accessibility', 'title' => 'Draft statement']);

    $this->get('/en/about')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->component('public/Page')
        ->where('page.title', 'About us, edited')
        ->where('page.image_url', asset('images/stock/aarti.webp'))
        ->where('seo.canonical', url('/en/about')));
    $this->get('/en/accessibility')->assertInertia(fn (Assert $inertia) => $inertia->component('public/Accessibility'));
    $this->get('/en/pages/about')->assertRedirect('/en/about');
});

test('an image chosen for a temple is saved in the draft and published to its card', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $temple = Temple::factory()->create(['city_id' => City::factory()->create()->id, 'image_path' => null]);

    $this->actingAs($editor)->put("/admin/content/temple/{$temple->id}", ['locale' => 'en', 'data' => [
        'name' => $temple->name,
        'deity' => $temple->deity,
        'city_id' => $temple->city_id,
        'introduction' => 'A neighbourhood shrine.',
        'official_url_verified' => false,
        'sources' => [['label' => 'Trust notice', 'url' => 'https://example.org/notice']],
        'image_path' => 'storage/media/temple.webp',
    ]])->assertSessionHasNoErrors();
    $this->actingAs($editor)->post("/admin/content/temple/{$temple->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();

    $version = ContentVersion::query()->where('versionable_type', $temple->getMorphClass())->where('versionable_id', $temple->id)->firstOrFail();
    expect($version->data['image_path'])->toBe('storage/media/temple.webp')
        ->and($temple->refresh()->toCard()['image_url'])->toBeNull();

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => pageChecklist()])->assertSessionHasNoErrors();

    expect($temple->refresh()->toCard()['image_url'])->toBe(asset('storage/media/temple.webp'));
});

test('an article draft keeps its image and invalid image paths are rejected', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $article = Article::factory()->create(['library_category_id' => LibraryCategory::factory()->create()->id]);
    $data = [
        'title' => $article->title,
        'library_category_id' => $article->library_category_id,
        'type' => 'article',
        'content_nature' => 'editorial',
        'reading_minutes' => 4,
    ];

    $this->actingAs($editor)->put("/admin/content/article/{$article->id}", ['locale' => 'en', 'data' => $data + ['image_path' => 'images/stock/aarti.webp']])
        ->assertSessionHasNoErrors();
    expect(ContentVersion::query()->latest('id')->first()->data['image_path'])->toBe('images/stock/aarti.webp');

    foreach (['https://evil.example/x.png', '/etc/passwd', 'storage/../.env'] as $path) {
        $this->actingAs($editor)->put("/admin/content/article/{$article->id}", ['locale' => 'en', 'data' => $data + ['image_path' => $path]])
            ->assertSessionHasErrors('data.image_path');
    }
});

test('a homepage section version renders in the review queue and can be approved by a reviewer', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $placement = ContentPlacement::create(['section' => 'hero', 'title' => 'Old hero', 'subtitle' => 'Old subtitle', 'settings' => ['eyebrow' => 'Welcome'], 'items' => [], 'status' => 'published']);
    $publisher = app(ContentPublisher::class);
    $version = $publisher->submit($publisher->saveDraft($placement, [
        'title' => 'New hero',
        'subtitle' => null,
        'settings' => ['eyebrow' => 'Namaste', 'image' => 'storage/media/hero.webp', 'words' => ['poojas', 'astrology']],
        'items' => [3, 1, 2],
    ], $editor), $editor);

    $this->actingAs($reviewer)->get("/admin/reviews/{$version->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->component('admin/reviews/Show')
            ->where('record.type', 'placement')
            ->where('readiness', [])
            ->where('diff', fn ($diff) => collect($diff)->firstWhere('field', 'title')['after'] === 'New hero'
                && collect($diff)->firstWhere('field', 'settings')['changed'] === true
                && collect($diff)->firstWhere('field', 'items')['after'] === [3, 1, 2]));

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => pageChecklist()])->assertSessionHasNoErrors();

    expect($placement->refresh()->title)->toBe('New hero')
        ->and($placement->items)->toBe([3, 1, 2])
        ->and($version->refresh()->status)->toBe(ContentStatus::Published);
});
