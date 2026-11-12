<?php

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\ContentVersion;
use App\Models\HelpArticle;
use App\Models\User;
use App\Services\Content\ContentPublisher;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * @return array{0: HelpArticle, 1: ContentVersion, 2: User}
 */
function submittedHelpVersion(string $title = 'How refunds work'): array
{
    $article = HelpArticle::create(['category' => 'payments', 'title' => 'Refunds', 'slug' => 'refunds-'.uniqid(), 'body' => 'Old body', 'status' => 'published']);
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $publisher = app(ContentPublisher::class);
    $version = $publisher->submit($publisher->saveDraft($article, ['title' => $title, 'category' => 'payments', 'body' => 'New body', 'summary' => null, 'support_action' => null], $editor), $editor);

    return [$article, $version, $editor];
}

function fullChecklist(): array
{
    return ['checklist' => ['sources' => 1, 'rights' => 1, 'accessibility' => 1, 'cultural' => 1]];
}

test('the queue lists versions in review with a field level comparison', function () {
    [, $version] = submittedHelpVersion();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($reviewer)->get('/admin/reviews')
        ->assertInertia(fn (Assert $page) => $page->component('admin/reviews/Index')->has('versions.data', 1)->where('versions.data.0.title', 'How refunds work'));

    $this->actingAs($reviewer)->get("/admin/reviews/{$version->id}")
        ->assertInertia(fn (Assert $page) => $page->component('admin/reviews/Show')
            ->where('diff', fn ($diff) => collect($diff)->firstWhere('field', 'body')['before'] === 'Old body'
                && collect($diff)->firstWhere('field', 'body')['changed'] === true));
});

test('a reviewer must complete the checklist before approving', function () {
    [$article, $version] = submittedHelpVersion();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", ['checklist' => ['sources' => 1]])
        ->assertSessionHasErrors(['checklist.rights', 'checklist.accessibility', 'checklist.cultural']);

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", fullChecklist())->assertRedirect('/admin/reviews');

    expect($article->refresh()->title)->toBe('How refunds work')
        ->and($version->refresh()->status)->toBe(ContentStatus::Published)
        ->and(AuditEvent::query()->where('action', 'content.review_checklist')->exists())->toBeTrue();
});

test('approval can be scheduled and the publish-due command publishes it', function () {
    [$article, $version] = submittedHelpVersion();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", fullChecklist() + ['schedule_at' => now()->addHour()->toDateTimeString()])
        ->assertSessionHasNoErrors();

    expect($version->refresh()->status)->toBe(ContentStatus::Scheduled)->and($article->refresh()->title)->toBe('Refunds');

    $this->travel(2)->hours();
    $this->artisan('content:publish-due')->assertSuccessful();

    expect($version->refresh()->status)->toBe(ContentStatus::Published)->and($article->refresh()->title)->toBe('How refunds work');
});

test('a returned version goes back to its author who can revise and resubmit', function () {
    [$article, $version, $editor] = submittedHelpVersion();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/return", [])->assertSessionHasErrors('reason');
    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/return", ['reason' => 'Cite the refund policy section.'])->assertSessionHasNoErrors();

    expect($version->refresh()->status)->toBe(ContentStatus::Returned)->and($version->review_note)->toBe('Cite the refund policy section.');

    $this->actingAs($editor)->get("/admin/content/help/{$article->id}")
        ->assertInertia(fn (Assert $page) => $page->where('draft.id', $version->id)->where('draft.review_note', 'Cite the refund policy section.'));

    $this->actingAs($editor)->put("/admin/content/help/{$article->id}", ['locale' => 'en', 'data' => ['title' => 'How refunds work', 'category' => 'payments', 'body' => 'Revised body']])
        ->assertSessionHasNoErrors();
    $this->actingAs($editor)->post("/admin/content/help/{$article->id}/submit", ['locale' => 'en'])->assertSessionHasNoErrors();

    expect($version->refresh()->status)->toBe(ContentStatus::InReview)->and($version->data['body'])->toBe('Revised body');
});

test('rollback restores a published version as a new published version with an audit trail', function () {
    [$article, $version] = submittedHelpVersion('First title');
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/approve", fullChecklist());

    $publisher = app(ContentPublisher::class);
    $second = $publisher->submit($publisher->saveDraft($article, ['title' => 'Second title', 'category' => 'payments', 'body' => 'Second body'], $version->author), $version->author);
    $this->actingAs($reviewer)->post("/admin/reviews/{$second->id}/approve", fullChecklist());
    expect($article->refresh()->title)->toBe('Second title');

    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/rollback", [])->assertSessionHasErrors('reason');
    $this->actingAs($reviewer)->post("/admin/reviews/{$version->id}/rollback", ['reason' => 'Second version misstated refund timing.'])
        ->assertRedirect("/admin/content/help/{$article->id}");

    $restored = ContentVersion::query()->latest('id')->first();

    expect($article->refresh()->title)->toBe('First title')
        ->and($restored->version)->toBe(3)
        ->and($restored->status)->toBe(ContentStatus::Published)
        ->and(AuditEvent::query()->where('action', 'content.rollback')->value('reason'))->toBe('Second version misstated refund timing.');
});

test('editors without the review permission cannot open the queue', function () {
    [, $version] = submittedHelpVersion();
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->get('/admin/reviews')->assertForbidden();
    $this->actingAs($editor)->post("/admin/reviews/{$version->id}/approve", fullChecklist())->assertForbidden();
});
