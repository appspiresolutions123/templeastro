<?php

use App\Enums\BookingStatus;
use App\Enums\ReviewStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\Review;
use App\Models\Temple;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => $this->withoutVite());

$guidelines = ['no_personal_data' => true, 'no_claims' => true, 'no_abuse' => true, 'about_service' => true];

test('bulk approval needs every guideline confirmed and audits each review', function () use ($guidelines) {
    $moderator = User::factory()->staff(Role::SupportAgent)->create();
    $pending = Review::factory()->count(2)->create();
    $approved = Review::factory()->approved()->create();

    $this->actingAs($moderator)
        ->post('/admin/reviews-moderation/bulk', ['action' => 'approve', 'ids' => $pending->modelKeys(), 'guidelines' => ['no_claims' => true]])
        ->assertSessionHasErrors('guidelines.no_personal_data');

    expect(Review::query()->where('status', ReviewStatus::Approved)->count())->toBe(1);

    $this->post('/admin/reviews-moderation/bulk', [
        'action' => 'approve',
        'ids' => [...$pending->modelKeys(), $approved->id],
        'guidelines' => $guidelines,
    ])->assertRedirect()->assertInertiaFlash('toast.message', '2 reviews approved and published. 1 skipped because their status had already changed.');

    expect(Review::query()->where('status', ReviewStatus::Approved)->count())->toBe(3)
        ->and(AuditEvent::query()->where('action', 'review.approved')->count())->toBe(2)
        ->and(AuditEvent::query()->where('action', 'reviews.bulk_moderated')->value('meta'))->toMatchArray(['action' => 'approve', 'decided' => 2, 'skipped' => 1]);
});

test('bulk hide needs a reason and is limited to moderators', function () {
    $reviews = Review::factory()->approved()->count(2)->create();

    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())
        ->post('/admin/reviews-moderation/bulk', ['action' => 'hide', 'ids' => $reviews->modelKeys(), 'reason' => 'Dispute'])
        ->assertForbidden();

    $this->actingAs(User::factory()->staff(Role::ContentReviewer)->create())
        ->post('/admin/reviews-moderation/bulk', ['action' => 'hide', 'ids' => $reviews->modelKeys()])
        ->assertSessionHasErrors('reason');

    $this->post('/admin/reviews-moderation/bulk', ['action' => 'hide', 'ids' => $reviews->modelKeys(), 'reason' => 'Provider dispute under investigation'])
        ->assertRedirect();

    expect(Review::query()->where('status', ReviewStatus::Hidden)->count())->toBe(2)
        ->and(AuditEvent::query()->where('action', 'review.hidden')->pluck('reason')->unique()->all())->toBe(['Provider dispute under investigation']);
});

test('review export needs a purpose, is audited and leaves out review text', function () {
    $review = Review::factory()->create(['title' => 'Very kind pandit', 'body' => 'Call me on 9848012345']);
    $moderator = User::factory()->staff(Role::SupportAgent)->create();

    $this->actingAs($moderator)->get('/admin/reviews-moderation/export')->assertSessionHasErrors('purpose');

    $csv = $this->get('/admin/reviews-moderation/export?status=all&purpose=Monthly+quality+review')->assertOk()->streamedContent();

    expect($csv)->toContain('Very kind pandit')
        ->not->toContain('9848012345')
        ->and(AuditEvent::query()->where('action', 'reviews.exported')->value('reason'))->toBe('Monthly quality review');
});

test('account export is limited to access managers, masks contact details and is audited', function () {
    User::factory()->create(['name' => 'Lakshmi Narayana Rao', 'email' => 'lakshmi.rao@example.com']);

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->get('/admin/users/export?purpose=Dormant+account+review')
        ->assertForbidden();

    $csv = $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->get('/admin/users/export?purpose=Dormant+account+review')
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('Lakshmi R.')
        ->toContain('@example.com')
        ->not->toContain('lakshmi.rao@example.com')
        ->not->toContain('Narayana Rao')
        ->and(AuditEvent::query()->where('action', 'users.exported')->value('meta'))->toMatchArray(['rows' => 1]);
});

test('content export follows the viewer\'s content types and is audited', function () {
    Temple::factory()->create(['name' => 'Alpha Temple', 'slug' => 'alpha-temple']);

    $csv = $this->actingAs(User::factory()->staff(Role::TempleContributor)->create())
        ->get('/admin/content/export?purpose=Freshness+review')
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('Alpha Temple')
        ->and(AuditEvent::query()->where('action', 'content.exported')->exists())->toBeTrue();

    $this->get('/admin/content/export?type=article&purpose=Freshness+review')->assertSessionHasErrors('type');
});

test('failed messages are retried in bulk for the same address and skipped otherwise', function () {
    Mail::fake();
    $devotee = User::factory()->create(['email' => 'devotee@example.com']);
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $devotee->id, 'scheduled_start' => now()->addDays(2)]);
    $failed = app(Notifier::class)->bookingNotice($booking, 'booking_completed');
    $changed = app(Notifier::class)->bookingNotice($booking, 'booking_cancelled');
    NotificationLog::query()->whereKey([$failed->id, $changed->id])->update(['status' => 'failed', 'last_error' => 'SMTP timeout']);
    $changed->forceFill(['recipient_hash' => NotificationLog::recipientHash('old@example.com')])->save();

    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())
        ->post('/admin/outbox/retry', ['ids' => [$failed->id]])
        ->assertForbidden();

    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())
        ->post('/admin/outbox/retry', ['ids' => [$failed->id, $changed->id]])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', '1 message queued for delivery again. Skipped: 1 recipient address changed since.');

    expect($failed->refresh()->status)->toBe('sent')
        ->and($changed->refresh()->status)->toBe('failed')
        ->and(AuditEvent::query()->where('action', 'notification.retried')->where('subject_id', (string) $failed->id)->exists())->toBeTrue();
});
