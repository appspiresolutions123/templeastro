<?php

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\Article;
use App\Models\AuditEvent;
use App\Models\ContentVersion;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use App\Services\Editorial\ContentCatalog;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/**
 * English draft payload for a published temple with curated links.
 *
 * @param  array<string, mixed>  $related
 * @return array<string, mixed>
 */
function curatedTempleDraft(Temple $temple, array $related): array
{
    return [
        'locale' => 'en',
        'data' => [
            'name' => $temple->name,
            'deity' => $temple->deity,
            'city_id' => $temple->city_id,
            'introduction' => 'A historic temple.',
            'official_url_verified' => false,
            'sources' => [['label' => 'Temple notice', 'url' => 'https://example.org/notice', 'checked_at' => now()->toDateString()]],
            ...$related,
        ],
    ];
}

test('curated links on a temple go live only after another reviewer approves them', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $temple = Temple::factory()->create(['deity' => 'Brahma']);
    $festival = Festival::factory()->create(['deity' => 'Surya']);
    FestivalOccurrence::factory()->for($festival)->on(now()->addMonth()->toDateString())->create();
    $article = Article::factory()->create();

    $this->actingAs($editor)
        ->get("/admin/content/temple/{$temple->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('options.related.festivals.0.value', $festival->id)
            ->missing('options.related.temples'));

    $this->actingAs($editor)
        ->put("/admin/content/temple/{$temple->id}", curatedTempleDraft($temple, ['related_festival_ids' => [(string) $festival->id], 'related_article_ids' => [$article->id]]))
        ->assertSessionHasNoErrors();
    $this->actingAs($editor)->post("/admin/content/temple/{$temple->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();

    expect($temple->refresh()->related_festival_ids)->toBeNull();
    $this->get("/en/temples/{$temple->slug}")->assertInertia(fn (Assert $page) => $page->has('related.festivals', 0));

    $version = ContentVersion::query()->where('status', ContentStatus::InReview)->sole();

    $this->actingAs($editor)->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]]);
    expect($temple->refresh()->related_festival_ids)->toBeNull();

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]])
        ->assertRedirect('/admin/reviews');

    expect($temple->refresh()->related_festival_ids)->toBe([$festival->id])
        ->and($temple->related_article_ids)->toBe([$article->id]);

    $this->get("/en/temples/{$temple->slug}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('related.festivals.0.festival.slug', $festival->slug)
            ->where('related.articles.0.id', $article->id));
});

test('curated links must point at existing records of the right kind', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $temple = Temple::factory()->create();

    $this->actingAs($editor)
        ->put("/admin/content/temple/{$temple->id}", curatedTempleDraft($temple, ['related_festival_ids' => [999999], 'related_temple_ids' => [$temple->id]]))
        ->assertSessionHasErrors('data.related_festival_ids.0');

    expect(ContentVersion::count())->toBe(0);
});

test('staff link festivals, temples and articles to a service in the service editor with an audit entry', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create();
    $festival = Festival::factory()->create();
    $temple = Temple::factory()->create();

    $this->actingAs($admin)->put("/admin/services/{$service->id}", [
        'domain' => $service->domain->value,
        'service_category_id' => $service->service_category_id,
        'title' => $service->title,
        'slug' => $service->slug,
        'delivery_modes' => $service->delivery_modes,
        'duration_minutes' => $service->duration_minutes,
        'capacity' => $service->capacity,
        'lead_time_hours' => $service->lead_time_hours,
        'pricing_type' => $service->pricing_type->value,
        'price_rupees' => $service->price_minor / 100,
        'assignment_model' => $service->assignment_model,
        'policy_version_id' => $service->policy_version_id,
        'related_festival_ids' => [$festival->id],
        'related_temple_ids' => [$temple->id],
        'related_article_ids' => [],
    ])->assertSessionHasNoErrors();

    expect($service->refresh()->related_festival_ids)->toBe([$festival->id])
        ->and($service->related_temple_ids)->toBe([$temple->id])
        ->and($service->related_article_ids)->toBeNull()
        ->and(AuditEvent::where('action', 'service.updated')->latest('id')->first()->meta['fields'] ?? [])->toContain('related_festival_ids');
});

test('content diffs show curated links by title instead of ids', function () {
    $temple = Temple::factory()->create();
    $festival = Festival::factory()->create(['name' => 'Karthika Deepam']);

    $rows = collect(app(ContentCatalog::class)->diff($temple, ['related_festival_ids' => [$festival->id, 999999]], 'en'));
    $row = $rows->firstWhere('field', 'related_festival_ids');

    expect($row['after'])->toBe(['Karthika Deepam', '#999999 (removed)'])
        ->and($row['changed'])->toBeTrue();
});
