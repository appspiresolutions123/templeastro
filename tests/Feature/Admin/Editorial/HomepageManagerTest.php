<?php

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\ContentPlacement;
use App\Models\ContentVersion;
use App\Models\Service;
use App\Models\User;
use App\Services\Content\ContentPublisher;
use App\Services\Content\HomepageSections;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    HomepageSections::ensure();
});

function homeSection(Assert $page, string $key): array
{
    return collect($page->toArray()['props']['sections'])->firstWhere('key', $key);
}

test('an editor drafts section text that goes live only after another reviewer approves it', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->put('/admin/homepage/poojas', [
        'locale' => 'en',
        'eyebrow' => 'Family rituals',
        'title' => 'Poojas for every milestone',
        'subtitle' => 'Verified priests at home or online.',
        'image' => 'images/stock/ganesha.webp',
        'items' => [],
        'send_for_review' => true,
    ])->assertRedirect('/admin/homepage');

    $version = ContentVersion::query()->latest('id')->first();
    expect($version->status)->toBe(ContentStatus::InReview);

    $this->get('/en')->assertInertia(fn (Assert $page) => expect(homeSection($page, 'poojas')['title'])->toBe('Rituals performed with care, priced with honesty'));

    app(ContentPublisher::class)->approve($version, User::factory()->staff(Role::ContentReviewer)->create());

    $this->get('/en')->assertInertia(function (Assert $page) {
        $section = homeSection($page, 'poojas');
        expect($section['title'])->toBe('Poojas for every milestone')
            ->and($section['eyebrow'])->toBe('Family rituals')
            ->and($section['image'])->toEndWith('images/stock/ganesha.webp');
    });
});

test('an approved telugu version is served on the telugu homepage only', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->put('/admin/homepage/cta', [
        'locale' => 'te',
        'title' => 'దీపంతో ప్రారంభించండి',
        'send_for_review' => true,
    ])->assertRedirect();

    app(ContentPublisher::class)->approve(ContentVersion::query()->latest('id')->first(), User::factory()->staff(Role::ContentReviewer)->create());

    $this->get('/te')->assertInertia(fn (Assert $page) => expect(homeSection($page, 'cta')['title'])->toBe('దీపంతో ప్రారంభించండి'));
    $this->get('/en')->assertInertia(fn (Assert $page) => expect(homeSection($page, 'cta')['title'])->toBe('Begin with a lamp, a prayer and a plan'));
});

test('only reviewers can hide or reorder sections and both are audited', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $order = array_reverse(array_keys(HomepageSections::definitions()));

    $this->actingAs($editor)->put('/admin/homepage/vastu/visibility', ['visible' => false, 'reason' => 'Seasonal pause'])->assertForbidden();
    $this->actingAs($editor)->put('/admin/homepage-order', ['order' => $order])->assertForbidden();

    $this->actingAs($reviewer)->put('/admin/homepage/vastu/visibility', ['visible' => false, 'reason' => 'Seasonal pause'])->assertRedirect();
    $this->actingAs($reviewer)->put('/admin/homepage-order', ['order' => $order])->assertRedirect();

    expect(AuditEvent::where('action', 'homepage.section_hidden')->exists())->toBeTrue()
        ->and(AuditEvent::where('action', 'homepage.reordered')->exists())->toBeTrue();

    $this->get('/en')->assertInertia(function (Assert $page) use ($order) {
        $sections = collect($page->toArray()['props']['sections']);
        expect($sections->pluck('key')->all())->toBe($order)
            ->and($sections->firstWhere('key', 'vastu')['visible'])->toBeFalse();
    });
});

test('featured items follow the chosen order and never include unpublished services', function () {
    $first = Service::factory()->create(['title' => 'Zeta Homam']);
    $second = Service::factory()->create(['title' => 'Alpha Vratham']);
    $paused = Service::factory()->paused()->create();

    ContentPlacement::where('section', 'home.poojas')->update(['items' => json_encode([$second->id, $paused->id, $first->id])]);

    $this->get('/en')->assertInertia(fn (Assert $page) => expect(collect($page->toArray()['props']['poojaServices'])->pluck('id')->all())->toBe([$second->id, $first->id]));
});

test('section drafts reject images outside the media library and forbidden fields', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->put('/admin/homepage/hero', ['locale' => 'en', 'title' => 'x', 'image' => 'https://evil.example/a.png'])
        ->assertSessionHasErrors('image');
    $this->actingAs($editor)->put('/admin/homepage/vastu', ['locale' => 'en', 'title' => 'x', 'items' => [1]])
        ->assertSessionHasErrors('items');
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->get('/admin/homepage')->assertForbidden();
});

test('the homepage manager lists every section with pending versions', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $this->actingAs($editor)->put('/admin/homepage/faq', ['locale' => 'en', 'title' => 'FAQs'])->assertRedirect();

    $this->actingAs($editor)->get('/admin/homepage')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/homepage/Index')
        ->has('sections', count(HomepageSections::definitions()))
        ->where('can.review', false));
});

test('a background video change goes live only after review, and none switches it off', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($editor)->put('/admin/homepage/daily', [
        'locale' => 'en',
        'title' => 'Today, and the days that matter ahead',
        'video' => 'videos/haridwar.mp4',
        'send_for_review' => true,
    ])->assertRedirect('/admin/homepage');

    $this->get('/en')->assertInertia(fn (Assert $page) => expect(homeSection($page, 'daily')['video'])->toEndWith('videos/ghats.mp4'));

    app(ContentPublisher::class)->approve(ContentVersion::query()->latest('id')->first(), $reviewer);

    $this->get('/en')->assertInertia(function (Assert $page) {
        $section = homeSection($page, 'daily');
        expect($section['video'])->toEndWith('videos/haridwar.mp4')
            ->and($section['poster'])->toEndWith('videos/haridwar.webp');
    });

    $this->actingAs($editor)->put('/admin/homepage/daily', [
        'locale' => 'en',
        'title' => 'Today, and the days that matter ahead',
        'video' => null,
        'send_for_review' => true,
    ])->assertRedirect();
    app(ContentPublisher::class)->approve(ContentVersion::query()->latest('id')->first(), $reviewer);

    $this->get('/en')->assertInertia(function (Assert $page) {
        $section = homeSection($page, 'daily');
        expect($section['video'])->toBeNull()->and($section['poster'])->toBeNull();
    });

    $this->actingAs($editor)->get('/admin/homepage')->assertInertia(fn (Assert $page) => $page
        ->where('videos', fn ($videos) => collect($videos)->pluck('value')->contains('videos/hero.mp4'))
        ->where('sections', fn ($sections) => collect($sections)->firstWhere('key', 'daily')['values']['en']['video'] === ''));
});

test('section drafts accept only bundled videos on sections that have a video slot', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->put('/admin/homepage/hero', ['locale' => 'en', 'title' => 'x', 'video' => 'https://evil.example/a.mp4'])
        ->assertSessionHasErrors('video');
    $this->actingAs($editor)->put('/admin/homepage/hero', ['locale' => 'en', 'title' => 'x', 'video' => 'videos/missing.mp4'])
        ->assertSessionHasErrors('video');
    $this->actingAs($editor)->put('/admin/homepage/vastu', ['locale' => 'en', 'title' => 'x', 'video' => 'videos/hero.mp4'])
        ->assertSessionHasErrors('video');
    $this->actingAs($editor)->put('/admin/homepage/hero', ['locale' => 'en', 'title' => 'x', 'video' => 'videos/stars.mp4'])
        ->assertSessionHasNoErrors();
});

test('sections added after install slot in after their predecessor and keep the existing order', function () {
    $newKeys = ['home.pilgrimage', 'home.moments', 'home.reviews', 'home.family', 'home.partners'];
    ContentPlacement::query()->whereIn('section', $newKeys)->delete();

    $existing = ContentPlacement::query()->where('section', 'like', 'home.%')->orderBy('sort')->pluck('section')->all();
    $customOrder = [...array_values(array_diff($existing, ['home.poojas'])), 'home.poojas'];
    foreach ($customOrder as $index => $section) {
        ContentPlacement::query()->where('section', $section)->update(['sort' => $index]);
    }

    HomepageSections::ensure();

    $order = ContentPlacement::query()->where('section', 'like', 'home.%')->orderBy('sort')->pluck('section')->all();

    expect(array_values(array_diff($order, $newKeys)))->toBe($customOrder)
        ->and(array_slice($order, -2))->toBe(['home.poojas', 'home.pilgrimage'])
        ->and($order[array_search('home.daily', $order, true) + 1])->toBe('home.moments')
        ->and($order[array_search('home.trust', $order, true) + 1])->toBe('home.family')
        ->and($order[array_search('home.family', $order, true) + 1])->toBe('home.partners')
        ->and(ContentPlacement::query()->where('section', 'like', 'home.%')->distinct()->count('sort'))->toBe(count($order));
});
