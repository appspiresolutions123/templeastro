<?php

use App\Enums\ContentStatus;
use App\Models\City;
use App\Models\ContentVersion;
use App\Models\PanchangamDraft;
use App\Models\Temple;
use Database\Seeders\ContentTempleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedJourneyWorld([ContentTempleSeeder::class]);
});

/**
 * A checkable source, as a contributor adds it in the temple editor.
 *
 * @return list<array{label: string, url: string, checked_at: string}>
 */
function journeySources(): array
{
    return [['label' => 'Temple trust notice board', 'url' => 'https://example.org/temple-notice', 'checked_at' => now('Asia/Kolkata')->toDateString()]];
}

test('a temple contributor drafts and submits an edit that only a different reviewer can publish', function () {
    $contributor = demoUser('temples');
    $reviewer = demoUser('reviewer');
    $temple = Temple::query()->where('status', 'published')->orderBy('id')->firstOrFail();
    $before = $temple->introduction;
    $newIntro = 'Revised by the temple desk: '.$before;

    // 1. The contributor opens the temple and saves a draft of the English introduction. The seeded
    //    listing only has an unverified source, so a checkable source link is required with the edit.
    $values = pageProps($this->actingAs($contributor)->get("/admin/content/temple/{$temple->id}")->assertOk())['values'];
    $this->put("/admin/content/temple/{$temple->id}", ['locale' => 'en', 'data' => [...$values, 'introduction' => $newIntro]])
        ->assertSessionHasErrors('data.sources.0.url');
    $this->put("/admin/content/temple/{$temple->id}", ['locale' => 'en', 'data' => [...$values, 'introduction' => $newIntro, 'sources' => journeySources()]])
        ->assertSessionHasNoErrors();
    $this->post("/admin/content/temple/{$temple->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();

    $version = ContentVersion::query()->where('versionable_id', $temple->id)->where('status', ContentStatus::InReview)->latest('id')->firstOrFail();

    // The editor keeps showing what was sent for review, with nothing left to fix.
    $this->get("/admin/content/temple/{$temple->id}")
        ->assertInertia(fn (Assert $page) => $page->where('values.introduction', $newIntro)->where('readiness', [])->has('pending', 1));

    // The live page is unchanged and the contributor cannot publish.
    $this->get("/en/temples/{$temple->slug}")->assertInertia(fn (Assert $page) => $page->where('temple.introduction', $before));
    $this->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]])
        ->assertForbidden();

    // 2. The reviewer sees it in the queue and publishes it.
    $this->actingAs($reviewer)->get('/admin/reviews')->assertOk()->assertSee($temple->name);
    $this->get("/admin/reviews/{$version->id}")->assertOk();
    $this->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]])
        ->assertSessionHasNoErrors();

    expect($version->fresh()->status)->toBe(ContentStatus::Published)
        ->and($temple->fresh()->introduction)->toBe($newIntro);

    // 3. The public temple page shows the change.
    auth()->logout();
    $this->get("/en/temples/{$temple->slug}")->assertInertia(fn (Assert $page) => $page->where('temple.introduction', $newIntro));
});

test('a reviewer cannot publish their own temple edit', function () {
    $reviewer = demoUser('reviewer');
    $temple = Temple::query()->where('status', 'published')->orderBy('id')->firstOrFail();

    $values = pageProps($this->actingAs($reviewer)->get("/admin/content/temple/{$temple->id}"))['values'];
    $this->put("/admin/content/temple/{$temple->id}", ['locale' => 'en', 'data' => [...$values, 'opening_notes' => 'Closed during eclipses.', 'sources' => journeySources()]])
        ->assertSessionHasNoErrors();
    $this->post("/admin/content/temple/{$temple->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();
    $version = ContentVersion::query()->where('versionable_id', $temple->id)->where('status', ContentStatus::InReview)->latest('id')->firstOrFail();

    $this->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]])
        ->assertSessionHasErrors('domain');
    expect($version->fresh()->status)->toBe(ContentStatus::InReview);
});

test('a panchangam contributor enters a manual day that a reviewer publishes to the public panchangam', function () {
    $contributor = demoUser('panchangam');
    $reviewer = demoUser('reviewer');
    $city = City::query()->where('slug', 'hyderabad')->firstOrFail();
    $date = now('Asia/Kolkata')->addDays(3);
    $day = $date->toDateString();
    $next = $date->copy()->addDay()->toDateString();

    // 1. The contributor enters the day from the almanac and sends it for review.
    $this->actingAs($contributor)->get('/admin/panchangam/create')->assertOk();
    $this->post('/admin/panchangam', [
        'city_id' => $city->id,
        'date' => $day,
        'convention' => 'amanta',
        'timezone' => 'Asia/Kolkata',
        'weekday' => $date->format('l'),
        'sunrise' => '06:21',
        'sunset' => '17:42',
        'moonrise' => '',
        'samvatsara' => 'Vishvavasu',
        'ayana' => 'Dakshinayana',
        'ritu' => 'Hemanta',
        'masa' => 'Kartika',
        'paksha' => 'Shukla',
        'tithi' => ['name' => 'Panchami', 'ends_at' => "{$next}T02:14", 'next' => 'Shashthi'],
        'nakshatra' => ['name' => 'Anuradha', 'ends_at' => "{$day}T18:05", 'next' => 'Jyeshtha'],
        'yoga' => ['name' => 'Shobhana', 'ends_at' => '', 'next' => ''],
        'karana' => ['name' => 'Bava', 'ends_at' => "{$day}T13:30", 'next' => 'Balava'],
        'windows' => [['kind' => 'inauspicious', 'name' => 'Rahu kalam', 'starts' => '10:30', 'ends' => '11:55', 'note' => '']],
        'notes' => 'Entered from the temple almanac.',
        'source' => 'Sri Venkateswara Panchangam 2026-27',
        'source_rights' => 'Used with written permission',
        'submit_for_review' => true,
    ])->assertSessionHasNoErrors();

    $draft = PanchangamDraft::query()->where('city_id', $city->id)->latest('id')->firstOrFail();
    expect($draft->status)->toBe('in_review');

    // The contributor cannot publish it.
    $this->post("/admin/panchangam/drafts/{$draft->id}/publish")->assertForbidden();

    // 2. The reviewer publishes it.
    $this->actingAs($reviewer)->get('/admin/panchangam')->assertOk();
    $this->get("/admin/panchangam/drafts/{$draft->id}")->assertInertia(fn (Assert $page) => $page->where('can.review', true));
    $this->post("/admin/panchangam/drafts/{$draft->id}/publish")->assertSessionHasNoErrors();

    // 3. The public panchangam for Hyderabad shows the reviewed day.
    auth()->logout();
    $this->get("/en/panchangam/hyderabad/{$day}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.tithi.name', 'Panchami')
            ->where('day.nakshatra.name', 'Anuradha'));
});
