<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\QuoteStatus;
use App\Enums\ReviewStatus;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Review;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

/**
 * A booking scheduled this month (mid-month, IST) with an accepted offer of the given total.
 *
 * @param  array<string, mixed>  $attributes
 */
function monthBooking(Provider $provider, BookingStatus $status, int $totalMinor, array $attributes = []): Booking
{
    $start = now('Asia/Kolkata')->startOfMonth()->addDays(14)->setTime(10, 0)->utc();
    $booking = Booking::factory()->status($status)->create([
        'assigned_provider_id' => $provider->id,
        'scheduled_start' => $start,
        'scheduled_end' => $start->copy()->addHour(),
        ...$attributes,
    ]);
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'provider_id' => $provider->id, 'status' => QuoteStatus::Accepted, 'total_minor' => $totalMinor]);
    $booking->update(['accepted_quote_id' => $quote->id]);

    return $booking;
}

test('the dashboard summarises this month from real bookings and labels value as booking value', function () {
    [$user, $provider] = portalPartner();
    [, $other] = portalPartner();

    monthBooking($provider, BookingStatus::Confirmed, 250000, ['confirmed_at' => now()->subDays(2), 'provider_acknowledged_at' => now()->subDays(2)->addMinutes(30)]);
    monthBooking($provider, BookingStatus::Completed, 150000, ['confirmed_at' => now()->subDays(3), 'provider_acknowledged_at' => now()->subDays(3)->addMinutes(90)]);
    monthBooking($provider, BookingStatus::Cancelled, 999900);
    monthBooking($provider, BookingStatus::AwaitingPayment, 999900);
    monthBooking($other, BookingStatus::Confirmed, 999900);

    $this->actingAs($user)->get('/partner')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/Dashboard')
            ->where('performance.bookings', 2)
            ->where('performance.completed', 1)
            ->where('performance.booking_value_minor', 400000)
            ->where('performance.acknowledgement_minutes', 60)
            ->where('performance.acknowledgement_sample', 2)
            ->where('performance.reviews.count', 0)
            ->where('performance.reviews.average', null));
});

test('the average rating appears only from three approved reviews', function () {
    [$user, $provider] = portalPartner();
    $review = fn (int $rating, ReviewStatus $status = ReviewStatus::Approved) => Review::factory()->create([
        'booking_id' => Booking::factory()->status(BookingStatus::Completed)->create(['assigned_provider_id' => $provider->id])->id,
        'rating' => $rating,
        'status' => $status,
    ]);

    $review(5);
    $review(4);
    $review(1, ReviewStatus::Pending);

    $this->actingAs($user)->get('/partner')
        ->assertInertia(fn (Assert $page) => $page->where('performance.reviews.count', 2)->where('performance.reviews.average', null));

    $review(3);

    $this->actingAs($user)->get('/partner')
        ->assertInertia(fn (Assert $page) => $page->where('performance.reviews.count', 3)->where('performance.reviews.average', 4));
});

test('the reviews page shows only this partner\'s published reviews with team replies', function () {
    [$user, $provider] = portalPartner(ProviderType::Astrologer);
    [, $other] = portalPartner(ProviderType::Astrologer);
    $author = User::factory()->create(['name' => 'Srinivas Rao Kandukuri']);
    $booking = fn (Provider $for) => Booking::factory()->status(BookingStatus::Completed)->create(['assigned_provider_id' => $for->id, 'user_id' => $author->id]);

    Review::factory()->approved()->create(['booking_id' => $booking($provider)->id, 'rating' => 5, 'title' => 'Clear and kind', 'provider_reply' => 'Thank you for your trust.', 'provider_replied_at' => now()]);
    Review::factory()->approved()->create(['booking_id' => $booking($provider)->id, 'rating' => 2, 'title' => 'Started late']);
    Review::factory()->create(['booking_id' => $booking($provider)->id, 'title' => 'Still in moderation']);
    Review::factory()->create(['booking_id' => $booking($provider)->id, 'status' => ReviewStatus::Rejected, 'title' => 'Rejected one']);
    Review::factory()->approved()->create(['booking_id' => $booking($other)->id, 'title' => 'Someone else']);

    $this->actingAs($user)->get('/partner/reviews')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('partner/Reviews')
            ->has('reviews', 2)
            ->where('summary.count', 2)
            ->where('summary.average', null)
            ->where('summary.replied', 1)
            ->where('summary.distribution.0', ['rating' => 5, 'count' => 1])
            ->where('reviews.1.author', 'Srinivas K.')
            ->where('reviews.1.reply', 'Thank you for your trust.'))
        ->assertDontSee('Still in moderation')
        ->assertDontSee('Rejected one')
        ->assertDontSee('Someone else')
        ->assertDontSee('Kandukuri');

    $this->actingAs($user)->get('/partner/reviews?rating=2')
        ->assertInertia(fn (Assert $page) => $page->has('reviews', 1)->where('reviews.0.title', 'Started late'));

    $this->actingAs($user)->get('/partner/reviews?reply=with&sort=lowest')
        ->assertInertia(fn (Assert $page) => $page->has('reviews', 1)->where('reviews.0.title', 'Clear and kind'));
});

test('checklist items link straight to the field that fixes them', function () {
    [$user, $provider] = portalPartner(attributes: ['headline' => null, 'photo_path' => null]);

    $this->actingAs($user)->get('/partner/profile')
        ->assertInertia(fn (Assert $page) => $page->component('partner/Profile')
            ->where('checklist', fn ($items) => collect($items)->firstWhere('key', 'headline')['href'] === '/partner/profile#headline'
                && collect($items)->firstWhere('key', 'photo')['href'] === '/partner/profile#photo'
                && collect($items)->firstWhere('key', 'headline')['done'] === false));
});
