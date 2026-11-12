<?php

use App\Enums\ContentStatus;
use App\Enums\Role;
use App\Models\ContentVersion;
use App\Models\Temple;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * A content version on a temple.
 */
function deVersion(Temple $temple, User $author, ContentStatus $status, array $attributes = []): ContentVersion
{
    return ContentVersion::create([
        'versionable_type' => $temple->getMorphClass(),
        'versionable_id' => $temple->id,
        'version' => (int) ContentVersion::where('versionable_id', $temple->id)->max('version') + 1,
        'locale' => 'en',
        'data' => ['name' => $temple->name.' (edited)'],
        'status' => $status,
        'author_id' => $author->id,
        ...$attributes,
    ]);
}

test('editors see their own drafts, returned versions and scheduled items', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $colleague = User::factory()->staff(Role::ContentEditor)->create();
    $temple = Temple::factory()->create(['name' => 'Chilkur Balaji']);

    deVersion($temple, $editor, ContentStatus::Draft);
    deVersion($temple, $editor, ContentStatus::Returned, ['review_note' => 'Add a source for the timings.']);
    deVersion($temple, $editor, ContentStatus::Scheduled, ['scheduled_for' => now()->addDay()]);
    deVersion($temple, $colleague, ContentStatus::Draft);
    deVersion($temple, $colleague, ContentStatus::InReview, ['submitted_at' => now()->subHours(30)]);
    Temple::factory()->stale()->create();
    Temple::factory()->stale()->draft()->create();

    $this->actingAs($editor)
        ->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('editorial.mine.drafts', 1)
            ->where('editorial.mine.returned', 1)
            ->where('editorial.mine.scheduled', 1)
            ->where('editorial.mine.rows.0.status', 'returned')
            ->where('editorial.mine.rows.0.title', 'Chilkur Balaji (edited)')
            ->where('editorial.mine.rows.0.review_note', 'Add a source for the timings.')
            ->where('editorial.mine.rows.0.edit_type', 'temple')
            ->where('editorial.mine.rows.0.edit_id', $temple->id)
            ->where('editorial.review', null)
            ->where('editorial.stale_temples', 1)
            ->where('bookings', null));
});

test('reviewers see the review queue size and the oldest waiting age', function () {
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $temple = Temple::factory()->create();

    deVersion($temple, $editor, ContentStatus::InReview, ['submitted_at' => now()->subHours(50)]);
    deVersion($temple, $editor, ContentStatus::InReview, ['submitted_at' => now()->subHours(3)]);
    deVersion($temple, $editor, ContentStatus::Approved);

    $this->actingAs($reviewer)
        ->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('editorial.review.count', 2)
            ->where('editorial.review.oldest_hours', 50)
            ->whereNot('editorial.review.oldest_submitted_at', null)
            ->where('editorial.mine.drafts', 0)
            ->where('editorial.stale_temples', 0));
});

test('staff without content permissions do not get the editorial section', function () {
    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())
        ->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('editorial', null));
});
