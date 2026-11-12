<?php

use App\Enums\BookingStatus;
use App\Enums\ReviewStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->devotee = User::factory()->create(['name' => 'Lakshmi Narayana Rao']);
    $this->provider = Provider::factory()->create();
    $this->service = Service::factory()->create();
});

/**
 * A booking owned by the devotee in the given state, completed the given number of days ago.
 */
function reviewableBooking(User $user, Provider $provider, Service $service, BookingStatus $status = BookingStatus::Completed, ?int $completedDaysAgo = 5): Booking
{
    return Booking::factory()->status($status)->create([
        'user_id' => $user->id,
        'service_id' => $service->id,
        'assigned_provider_id' => $provider->id,
        'completed_at' => $completedDaysAgo === null ? null : now()->subDays($completedDaysAgo),
    ]);
}

/**
 * Valid review form input.
 *
 * @return array<string, mixed>
 */
function reviewInput(array $overrides = []): array
{
    return [
        'rating' => 5,
        'title' => 'Calm and well explained',
        'body' => 'The priest explained each step of the homam and arrived on time.',
        'confirm' => true,
        ...$overrides,
    ];
}

test('a devotee can review their own completed booking once and edit it while pending', function () {
    $booking = reviewableBooking($this->devotee, $this->provider, $this->service);

    $this->actingAs($this->devotee)
        ->post("/en/account/bookings/{$booking->id}/review", reviewInput())
        ->assertRedirect("/en/account/bookings/{$booking->id}");

    $review = Review::query()->sole();

    expect($review->status)->toBe(ReviewStatus::Pending)
        ->and($review->provider_id)->toBe($this->provider->id)
        ->and($review->service_id)->toBe($this->service->id);

    $this->put("/en/account/bookings/{$booking->id}/review", reviewInput(['rating' => 4, 'title' => 'Edited title']))
        ->assertRedirect();

    expect($review->fresh()->rating)->toBe(4)->and($review->fresh()->title)->toBe('Edited title');

    $this->post("/en/account/bookings/{$booking->id}/review", reviewInput())
        ->assertSessionHas('error_code', 'REVIEW_NOT_ALLOWED');

    expect(Review::query()->count())->toBe(1);

    $review->update(['status' => ReviewStatus::Approved]);

    $this->put("/en/account/bookings/{$booking->id}/review", reviewInput(['title' => 'Too late']))
        ->assertSessionHas('error_code', 'REVIEW_LOCKED');

    $this->get("/en/account/bookings/{$booking->id}")
        ->assertInertia(fn (Assert $page) => $page->where('review.status', 'approved')->where('reviewEligibility.can_edit', false));
});

test('bookings that are not completed or are past the 90 day window cannot be reviewed', function (BookingStatus $status, ?int $daysAgo) {
    $booking = reviewableBooking($this->devotee, $this->provider, $this->service, $status, $daysAgo);

    $this->actingAs($this->devotee)
        ->post("/en/account/bookings/{$booking->id}/review", reviewInput())
        ->assertSessionHas('error_code', 'REVIEW_NOT_ALLOWED');

    expect(Review::query()->count())->toBe(0);
})->with([
    'confirmed' => [BookingStatus::Confirmed, null],
    'cancelled' => [BookingStatus::Cancelled, null],
    'completed 91 days ago' => [BookingStatus::Completed, 91],
]);

test('another devotee’s booking returns 404 for reviews', function () {
    $booking = reviewableBooking($this->devotee, $this->provider, $this->service);

    $this->actingAs(User::factory()->create())
        ->post("/en/account/bookings/{$booking->id}/review", reviewInput())
        ->assertNotFound();

    expect(Review::query()->count())->toBe(0);
});

test('a review needs a rating, enough text and the personal-data confirmation', function () {
    $booking = reviewableBooking($this->devotee, $this->provider, $this->service);

    $this->actingAs($this->devotee)
        ->post("/en/account/bookings/{$booking->id}/review", reviewInput(['rating' => 7, 'body' => 'Short', 'confirm' => false]))
        ->assertSessionHasErrors(['rating', 'body', 'confirm']);
});

test('only staff with the moderation permission can open and act on the queue', function () {
    $review = Review::factory()->create();

    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())
        ->get('/admin/reviews-moderation')
        ->assertForbidden();

    $this->post("/admin/reviews-moderation/{$review->id}/reject", ['reason' => 'Contains a phone number'])
        ->assertForbidden();

    foreach ([Role::SupportAgent, Role::ContentReviewer, Role::Admin] as $role) {
        $this->actingAs(User::factory()->staff($role)->create())
            ->get('/admin/reviews-moderation')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/reviews-moderation/Index')->where('reviews.total', 1));
    }

    $this->actingAs($this->devotee)->get('/admin/reviews-moderation')->assertForbidden();
});

test('approval needs every guideline confirmed; reject and hide need a reason and are audited', function () {
    $moderator = User::factory()->staff(Role::SupportAgent)->create();
    $review = Review::factory()->create();

    $this->actingAs($moderator)
        ->post("/admin/reviews-moderation/{$review->id}/approve", ['guidelines' => ['no_personal_data' => true]])
        ->assertSessionHasErrors('guidelines.no_claims');

    expect($review->fresh()->status)->toBe(ReviewStatus::Pending);

    $this->post("/admin/reviews-moderation/{$review->id}/approve", [
        'guidelines' => ['no_personal_data' => true, 'no_claims' => true, 'no_abuse' => true, 'about_service' => true],
    ])->assertRedirect();

    expect($review->fresh()->status)->toBe(ReviewStatus::Approved)
        ->and($review->fresh()->moderated_by)->toBe($moderator->id);

    $this->post("/admin/reviews-moderation/{$review->id}/hide", [])->assertSessionHasErrors('reason');
    $this->post("/admin/reviews-moderation/{$review->id}/hide", ['reason' => 'Provider dispute under investigation'])->assertRedirect();

    expect($review->fresh()->status)->toBe(ReviewStatus::Hidden);

    $pending = Review::factory()->create();
    $this->post("/admin/reviews-moderation/{$pending->id}/reject", ['reason' => 'Includes a phone number'])->assertRedirect();

    expect($pending->fresh()->status)->toBe(ReviewStatus::Rejected)
        ->and(AuditEvent::query()->whereIn('action', ['review.approved', 'review.hidden', 'review.rejected'])->count())->toBe(3)
        ->and(AuditEvent::query()->where('action', 'review.rejected')->value('reason'))->toBe('Includes a phone number');
});

test('public pages show approved reviews only and an average only from three approved reviews', function () {
    $this->service->providers()->attach($this->provider->id);

    Review::factory()->create([
        'booking_id' => reviewableBooking($this->devotee, $this->provider, $this->service)->id,
        'rating' => 5,
        'title' => 'Pending review text',
    ]);
    Review::factory()->approved()->create([
        'booking_id' => reviewableBooking($this->devotee, $this->provider, $this->service)->id,
        'rating' => 5,
        'title' => 'Approved one',
    ]);
    Review::factory()->approved()->create([
        'booking_id' => reviewableBooking($this->devotee, $this->provider, $this->service)->id,
        'rating' => 4,
    ]);

    $this->get("/en/priests/{$this->provider->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('services/providers/Show')
            ->where('reviews.count', 2)
            ->where('reviews.average', null)
            ->has('reviews.items', 2)
            ->where('reviews.items.0.verified', true));

    Review::factory()->approved()->create([
        'booking_id' => reviewableBooking($this->devotee, $this->provider, $this->service)->id,
        'rating' => 3,
    ]);

    $this->get("/en/priests/{$this->provider->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('reviews.count', 3)->where('reviews.average', 4));

    $this->get("/en/poojas/{$this->service->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('services/ServiceShow')->where('reviews.count', 3)->where('reviews.average', 4));

    $this->get("/en/priests/{$this->provider->slug}")->assertDontSee('Pending review text');
});

test('the public review payload carries no personal data', function () {
    $this->service->providers()->attach($this->provider->id);
    $booking = reviewableBooking($this->devotee, $this->provider, $this->service);
    Review::factory()->approved()->create(['booking_id' => $booking->id, 'provider_reply' => 'Thank you for having us.']);

    $response = $this->get("/en/priests/{$this->provider->slug}");

    $response->assertInertia(fn (Assert $page) => $page
        ->where('reviews.items.0.author', 'Lakshmi R.')
        ->where('reviews.items.0.provider_reply', 'Thank you for having us.')
        ->missing('reviews.items.0.user_id')
        ->missing('reviews.items.0.booking_id')
        ->missing('reviews.items.0.email'));

    $payload = json_encode($response->viewData('page')['props']['reviews']);

    expect($payload)->not->toContain('Lakshmi Narayana Rao')
        ->not->toContain($this->devotee->email)
        ->not->toContain($booking->reference)
        ->not->toContain($booking->id);
});

test('operators can relay a provider reply that is audited', function () {
    $review = Review::factory()->approved()->create();

    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->post("/admin/reviews-moderation/{$review->id}/reply", ['reply' => 'Thank you, we were glad to help.'])
        ->assertRedirect();

    expect($review->fresh()->provider_reply)->toBe('Thank you, we were glad to help.')
        ->and($review->fresh()->provider_replied_at)->not->toBeNull()
        ->and(AuditEvent::query()->where('action', 'review.reply_saved')->exists())->toBeTrue();
});
