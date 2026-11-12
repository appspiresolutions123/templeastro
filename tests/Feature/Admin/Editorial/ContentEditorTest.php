<?php

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\ContentVersion;
use App\Models\Festival;
use App\Models\HelpArticle;
use App\Models\PolicyVersion;
use App\Models\Temple;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function editorialTemple(array $attributes = []): Temple
{
    return Temple::create($attributes + [
        'name' => 'Sri Venkateswara Temple',
        'slug' => 'sri-venkateswara-temple-'.uniqid(),
        'deity' => 'Venkateswara',
        'city_id' => City::factory()->create()->id,
        'status' => 'draft',
    ])->refresh();
}

/**
 * @return array<string, mixed>
 */
function templeDraft(Temple $temple, array $overrides = []): array
{
    return array_replace([
        'name' => 'Sri Venkateswara Swamy Temple',
        'local_name' => null,
        'aliases' => ['Balaji temple'],
        'deity' => 'Venkateswara',
        'tradition' => 'Vaishnava',
        'category' => 'Temple',
        'city_id' => $temple->city_id,
        'address' => 'Road No. 1',
        'introduction' => 'A hill temple dedicated to Venkateswara.',
        'etiquette' => 'Traditional dress is appreciated.',
        'accessibility_info' => 'Steps at the entrance.',
        'opening_notes' => 'Timings vary on festival days.',
        'contact_phone' => null,
        'official_url' => null,
        'official_url_verified' => false,
        'sources' => [['label' => 'Temple trust notice', 'url' => 'https://example.org/notice', 'checked_at' => now()->toDateString()]],
    ], $overrides);
}

test('editors see the unified content list with filters', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    editorialTemple(['name' => 'Birla Mandir', 'status' => 'published']);
    HelpArticle::create(['category' => 'booking', 'title' => 'How booking works', 'slug' => 'how-booking-works', 'body' => 'x', 'status' => 'draft']);

    $this->actingAs($editor)->get('/admin/content?type=temple&search=Birla')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/content/Index')
            ->has('items.data', 1)
            ->where('items.data.0.title', 'Birla Mandir')
            ->where('filters.type', 'temple'));

    $this->actingAs($editor)->get('/admin/content')
        ->assertInertia(fn (Assert $page) => $page->where('items.total', 2));
});

test('creating content makes a draft base record and opens the editor', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $city = City::factory()->create();

    $response = $this->actingAs($editor)->post('/admin/content/temple', ['title' => 'Chilkur Balaji', 'deity' => 'Venkateswara', 'city_id' => $city->id]);

    $temple = Temple::query()->where('name', 'Chilkur Balaji')->firstOrFail();
    $response->assertRedirect("/admin/content/temple/{$temple->id}");
    expect($temple->status)->toBe('draft')
        ->and(AuditEvent::query()->where('action', 'content.created')->exists())->toBeTrue();
});

test('an editor saves a draft and submits it, but cannot publish their own change', function () {
    $editor = User::factory()->staff(Role::ContentEditor, Role::ContentReviewer)->create();
    $temple = editorialTemple();

    $this->actingAs($editor)->put("/admin/content/temple/{$temple->id}", ['locale' => 'en', 'data' => templeDraft($temple)])
        ->assertRedirect()->assertSessionHasNoErrors();

    $version = ContentVersion::query()->sole();
    expect($version->status)->toBe(ContentStatus::Draft)
        ->and($temple->refresh()->name)->toBe('Sri Venkateswara Temple');

    $this->actingAs($editor)->post("/admin/content/temple/{$temple->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();
    expect($version->refresh()->status)->toBe(ContentStatus::InReview);

    $this->actingAs($editor)->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]])
        ->assertSessionHasErrors('domain');

    expect($version->refresh()->status)->toBe(ContentStatus::InReview)
        ->and($temple->refresh()->status)->toBe('draft');
});

test('submitting is blocked until the publication checklist is met', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $temple = editorialTemple();

    $this->actingAs($editor)->put("/admin/content/temple/{$temple->id}", ['locale' => 'en', 'data' => templeDraft($temple, ['sources' => []])]);
    $this->actingAs($editor)->post("/admin/content/temple/{$temple->id}/submit", ['locale' => 'en'])
        ->assertSessionHasErrors('domain');

    expect(ContentVersion::query()->sole()->status)->toBe(ContentStatus::Draft);
});

test('draft validation rejects malformed structured fields', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $temple = editorialTemple();

    $this->actingAs($editor)->put("/admin/content/temple/{$temple->id}", ['locale' => 'en', 'data' => templeDraft($temple, [
        'sources' => [['label' => '', 'url' => 'not-a-url']],
    ])])->assertSessionHasErrors(['data.sources.0.label', 'data.sources.0.url']);

    expect(ContentVersion::count())->toBe(0);
});

test('a telugu draft only stores translatable fields and publishing leaves english untouched', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $temple = editorialTemple(['status' => 'published']);
    $cityId = $temple->city_id;

    $this->actingAs($editor)->put("/admin/content/temple/{$temple->id}", ['locale' => 'te', 'data' => [
        'name' => 'శ్రీ వేంకటేశ్వర ఆలయం',
        'introduction' => 'పరిచయం',
        'city_id' => 999,
        'deity' => 'changed',
    ]])->assertSessionHasNoErrors();

    $version = ContentVersion::query()->sole();
    expect($version->locale)->toBe('te')->and($version->data)->not->toHaveKeys(['city_id', 'deity']);

    $this->actingAs($editor)->post("/admin/content/temple/{$temple->id}/submit", ['locale' => 'te'])->assertSessionHasNoErrors();
    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]])
        ->assertSessionHasNoErrors();

    $temple->refresh();
    expect($temple->name)->toBe('Sri Venkateswara Temple')
        ->and($temple->deity)->toBe('Venkateswara')
        ->and($temple->city_id)->toBe($cityId)
        ->and($temple->translations['te']['name'])->toBe('శ్రీ వేంకటేశ్వర ఆలయం')
        ->and($temple->translations['te']['approved'])->toBeTrue();
});

test('publishing a policy creates a new version and keeps the accepted one intact', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $current = PolicyVersion::factory()->create(['version' => 1, 'body' => 'Original cancellation terms.']);

    $this->actingAs($editor)->put("/admin/content/policy/{$current->id}", ['locale' => 'en', 'data' => [
        'title' => 'Cancellation and refunds',
        'summary' => 'Updated tiers.',
        'body' => 'New cancellation terms.',
        'rules' => ['tiers' => [['hours_before' => 24, 'refund_percent' => 50], ['hours_before' => 96, 'refund_percent' => 100]]],
    ]])->assertSessionHasNoErrors();

    $version = ContentVersion::query()->sole();
    $this->actingAs($editor)->post("/admin/content/policy/{$current->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();
    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]])
        ->assertSessionHasNoErrors();

    $next = PolicyVersion::current('cancellation-refunds');

    expect($next->id)->not->toBe($current->id)
        ->and($next->version)->toBe(2)
        ->and($next->body)->toBe('New cancellation terms.')
        ->and($next->cancellationTiers()[0])->toBe(['hours_before' => 96, 'refund_percent' => 100])
        ->and($next->approved_by)->toBe($reviewer->id)
        ->and($current->refresh()->status)->toBe('superseded')
        ->and($current->body)->toBe('Original cancellation terms.')
        ->and($version->refresh()->versionable_id)->toBe($next->id);
});

test('festival occurrences need a source, cannot roll over and are published by a different reviewer', function () {
    $editor = User::factory()->staff(Role::ContentEditor, Role::ContentReviewer)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $festival = Festival::create(['name' => 'Ugadi', 'slug' => 'ugadi', 'status' => 'published']);

    $this->actingAs($editor)->post("/admin/festivals/{$festival->id}/occurrences", [
        'year' => 2027, 'region' => 'Telangana', 'starts_on' => '2026-03-19', 'sources' => [],
    ])->assertSessionHasErrors(['starts_on', 'sources']);

    $this->actingAs($editor)->post("/admin/festivals/{$festival->id}/occurrences", [
        'year' => 2027, 'region' => 'Telangana', 'convention' => 'chandramana', 'starts_on' => '2027-04-07', 'is_primary' => true,
        'sources' => [['label' => 'Approved almanac', 'url' => 'https://example.org/almanac']],
    ])->assertSessionHasNoErrors();

    $occurrence = $festival->occurrences()->sole();
    expect($occurrence->status)->toBe('draft');

    $this->actingAs($editor)->post("/admin/occurrences/{$occurrence->id}/publish", ['confirm_source' => 1])->assertSessionHasErrors('domain');
    expect($occurrence->refresh()->status)->toBe('draft');

    $this->actingAs($reviewer)->post("/admin/occurrences/{$occurrence->id}/publish", ['confirm_source' => 1])->assertSessionHasNoErrors();
    expect($occurrence->refresh()->status)->toBe('published')->and($occurrence->reviewed_by)->toBe($reviewer->id);
});

test('unpublishing needs the review permission and a reason', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $temple = editorialTemple(['status' => 'published']);

    $this->actingAs($editor)->post("/admin/content/temple/{$temple->id}/unpublish", ['reason' => 'Disputed timings'])->assertForbidden();
    $this->actingAs($reviewer)->post("/admin/content/temple/{$temple->id}/unpublish", [])->assertSessionHasErrors('reason');
    $this->actingAs($reviewer)->post("/admin/content/temple/{$temple->id}/unpublish", ['reason' => 'Disputed timings'])->assertSessionHasNoErrors();

    expect($temple->refresh()->status)->toBe('archived')
        ->and(AuditEvent::query()->where('action', 'content.unpublished')->value('reason'))->toBe('Disputed timings');
});
