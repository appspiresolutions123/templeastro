<?php

use App\Enums\BookingStatus;
use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(fn () => $this->withoutVite());

/**
 * A booking assigned to the provider.
 *
 * @param  array<string, mixed>  $attributes
 */
function filterBooking(Provider $provider, BookingStatus $status, array $attributes = []): Booking
{
    return Booking::factory()->status($status)->create([
        'assigned_provider_id' => $provider->id,
        'mode' => 'home',
        'scheduled_start' => now()->addDays(3),
        'scheduled_end' => now()->addDays(3)->addHours(2),
        ...$attributes,
    ]);
}

/**
 * A partner submission.
 *
 * @param  array<string, mixed>  $attributes
 */
function filterSubmission(Provider $provider, User $user, array $attributes = []): PartnerSubmission
{
    return PartnerSubmission::create([
        'provider_id' => $provider->id,
        'submitted_by' => $user->id,
        'subject_type' => PartnerSubmission::SUBJECT_PROFILE,
        'action' => 'update',
        'data' => ['headline' => 'New headline'],
        'status' => 'pending',
        ...$attributes,
    ]);
}

test('bookings are split into tabs with counts, including the ones to acknowledge', function () {
    [$user, $provider] = portalPartner();
    $toAcknowledge = filterBooking($provider, BookingStatus::Confirmed);
    filterBooking($provider, BookingStatus::Confirmed, ['provider_acknowledged_at' => now()]);
    filterBooking($provider, BookingStatus::Completed, ['scheduled_start' => now()->subDays(3)]);
    filterBooking($provider, BookingStatus::Cancelled);

    $this->actingAs($user)->get('/partner/bookings')
        ->assertInertia(fn (Assert $page) => $page->component('partner/bookings/Index')
            ->where('tab', 'upcoming')
            ->where('counts', ['upcoming' => 2, 'action' => 1, 'past' => 1, 'cancelled' => 1])
            ->has('bookings', 2));

    $this->actingAs($user)->get('/partner/bookings?tab=action')
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'action')
            ->has('bookings', 1)
            ->where('bookings.0.id', $toAcknowledge->id)
            ->where('bookings.0.can_acknowledge', true));

    $this->actingAs($user)->get('/partner/bookings?tab=cancelled')
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)->where('bookings.0.status', 'cancelled'));
});

test('bookings filter by reference, service, mode and date range', function () {
    [$user, $provider] = portalPartner();
    $homam = Service::factory()->inDomain(ServiceDomain::Pooja)->create(['title' => 'Ganapathi Homam']);
    $match = filterBooking($provider, BookingStatus::Confirmed, ['service_id' => $homam->id, 'scheduled_start' => now()->addDays(10)]);
    filterBooking($provider, BookingStatus::Confirmed, ['mode' => 'online', 'scheduled_start' => now()->addDays(2)]);

    $this->actingAs($user)->get('/partner/bookings?q='.$match->reference)
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)->where('bookings.0.id', $match->id)->where('filters.q', $match->reference));

    $this->actingAs($user)->get('/partner/bookings?q=homam')
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)->where('bookings.0.id', $match->id));

    $this->actingAs($user)->get("/partner/bookings?service={$homam->id}")
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)->where('options.services', fn ($services) => count($services) === 2));

    $this->actingAs($user)->get('/partner/bookings?mode=online')
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)->where('bookings.0.mode', 'online'));

    $from = now('Asia/Kolkata')->addDays(7)->toDateString();
    $this->actingAs($user)->get("/partner/bookings?from={$from}")
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)->where('bookings.0.id', $match->id));

    $to = now('Asia/Kolkata')->addDays(5)->toDateString();
    $this->actingAs($user)->get("/partner/bookings?to={$to}&sort=latest")
        ->assertInertia(fn (Assert $page) => $page->has('bookings', 1)->where('bookings.0.mode', 'online')->where('filters.sort', 'latest'));
});

test('invalid booking filters are ignored instead of failing', function () {
    [$user, $provider] = portalPartner();
    filterBooking($provider, BookingStatus::Confirmed);

    $this->actingAs($user)->get('/partner/bookings?tab=bogus&mode=teleport&from=31-12-2026&service=abc&sort=random')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'upcoming')
            ->where('filters.mode', '')
            ->where('filters.from', '')
            ->where('filters.service', '')
            ->where('filters.sort', '')
            ->has('bookings', 1));
});

test('requests filter by status, type and sent date', function () {
    [$user, $provider] = portalPartner();
    filterSubmission($provider, $user);
    filterSubmission($provider, $user, ['subject_type' => PartnerSubmission::SUBJECT_PRICE, 'status' => 'rejected']);
    $old = filterSubmission($provider, $user, ['subject_type' => PartnerSubmission::SUBJECT_SERVICE, 'data' => ['title' => 'Old idea']]);
    $old->forceFill(['created_at' => now()->subDays(40)])->save();

    $this->actingAs($user)->get('/partner/requests?type=price')
        ->assertInertia(fn (Assert $page) => $page->has('requests', 1)
            ->where('requests.0.subject_type', 'price')
            ->where('counts', ['rejected' => 1]));

    $this->actingAs($user)->get('/partner/requests?status=pending&from='.now()->subDays(7)->toDateString())
        ->assertInertia(fn (Assert $page) => $page->has('requests', 1)->where('requests.0.subject_type', 'profile'));

    $this->actingAs($user)->get('/partner/requests?type=package')
        ->assertInertia(fn (Assert $page) => $page->where('filters.type', '')->has('requests', 3));
});

test('services filter by search, status and category', function () {
    [$user, $provider] = portalPartner();
    $live = Service::factory()->inDomain(ServiceDomain::Pooja)->create(['title' => 'Satyanarayana Vratam', 'owner_provider_id' => $provider->id, 'status' => 'published']);
    Service::factory()->inDomain(ServiceDomain::Pooja)->create(['title' => 'Navagraha Homam', 'owner_provider_id' => $provider->id, 'status' => 'paused']);

    $this->actingAs($user)->get('/partner/services?q=vratam')
        ->assertInertia(fn (Assert $page) => $page->has('owned', 1)->where('owned.0.id', $live->id)->where('totals.owned', 2));

    $this->actingAs($user)->get('/partner/services?status=paused')
        ->assertInertia(fn (Assert $page) => $page->has('owned', 1)->where('owned.0.status', 'paused'));

    $this->actingAs($user)->get("/partner/services?category={$live->service_category_id}")
        ->assertInertia(fn (Assert $page) => $page->where('owned', fn ($rows) => collect($rows)->every(fn ($row) => $row['category'] === $live->category?->translated('name'))));
});

test('availability jumps to any week and filters slots by status', function () {
    [$user, $provider] = portalPartner();
    $start = now('Asia/Kolkata')->addWeeks(3)->startOfWeek()->setTime(9, 0);
    AvailabilitySlot::factory()->create(['provider_id' => $provider->id, 'starts_at' => $start->copy()->utc(), 'ends_at' => $start->copy()->addHour()->utc()]);
    AvailabilitySlot::factory()->create(['provider_id' => $provider->id, 'starts_at' => $start->copy()->addHours(3)->utc(), 'ends_at' => $start->copy()->addHours(4)->utc(), 'status' => SlotStatus::Blocked]);

    $this->actingAs($user)->get('/partner/availability?week='.$start->toDateString())
        ->assertInertia(fn (Assert $page) => $page->where('week.start', $start->toDateString())
            ->has('slots', 2)
            ->where('counts.open', 1)
            ->where('counts.blocked', 1));

    $this->actingAs($user)->get('/partner/availability?week='.$start->toDateString().'&status=blocked')
        ->assertInertia(fn (Assert $page) => $page->where('status', 'blocked')->has('slots', 1)->where('slots.0.status', 'blocked'));

    $this->actingAs($user)->get('/partner/availability?week=not-a-date&status=gone')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('status', ''));
});

test('the shell counts bookings that need the partner to acknowledge them', function () {
    [$user, $provider] = portalPartner(ProviderType::Astrologer);
    filterBooking($provider, BookingStatus::Confirmed, ['mode' => 'online']);
    filterBooking($provider, BookingStatus::Submitted, ['mode' => 'online']);

    $this->actingAs($user)->get('/partner')
        ->assertInertia(fn (Assert $page) => $page->where('partner.action_count', 1)
            ->where('stats.unacknowledged', 1)
            ->has('attention', 1));
});
