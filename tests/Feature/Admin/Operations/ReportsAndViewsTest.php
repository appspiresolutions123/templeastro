<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\SavedView;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('reports are limited to staff with the reports permission and revenue needs payments access', function () {
    $this->actingAs(User::factory()->staff(Role::SupportAgent)->create())->get('/admin/reports')->assertForbidden();
    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())->get('/admin/reports')->assertForbidden();

    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())
        ->get('/admin/reports')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/Index')->where('report.revenue', null)->where('can.revenue', false));

    $this->actingAs(User::factory()->staff(Role::FinanceApprover)->create())
        ->get('/admin/reports')
        ->assertInertia(fn (Assert $page) => $page->where('can.revenue', true)->whereNot('report.revenue', null));
});

test('the funnel, time to offer and revenue come from real bookings, quotes and payments', function () {
    $this->travelTo(now('Asia/Kolkata')->startOfWeek()->addDays(2)->setTime(12, 0));

    // Offered within the 24-hour target, paid and completed.
    $fast = Booking::factory()->status(BookingStatus::Completed)->create(['submitted_at' => now()->subHours(30), 'completed_at' => now()]);
    $quote = Quote::factory()->create(['booking_id' => $fast->id, 'created_at' => now()->subHours(28)]);
    PaymentAttempt::factory()->captured()->create(['booking_id' => $fast->id, 'quote_id' => $quote->id, 'amount_minor' => 250000]);

    // Offered late (30 hours after submission).
    $late = Booking::factory()->status(BookingStatus::OfferIssued)->create(['submitted_at' => now()->subHours(40)]);
    Quote::factory()->create(['booking_id' => $late->id, 'created_at' => now()->subHours(10)]);

    // Still waiting and past the target.
    Booking::factory()->status(BookingStatus::Submitted)->create(['submitted_at' => now()->subHours(26)]);

    // Outside the range.
    Booking::factory()->create(['submitted_at' => now()->subYears(2)]);

    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->get('/admin/reports?preset=4w')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.preset', '4w')
            ->where('report.summary.requests', 3)
            ->where('report.summary.paid', 1)
            ->where('report.funnel.0.count', 3)
            ->where('report.funnel.1.count', 2)
            ->where('report.funnel.2.count', 1)
            ->where('report.funnel.3.count', 1)
            ->where('report.timeToOffer.offered', 2)
            ->where('report.timeToOffer.within_sla', 1)
            ->where('report.timeToOffer.late_offers', 1)
            ->where('report.timeToOffer.waiting_overdue', 1)
            ->where('report.timeToOffer.average_hours', 16)
            ->where('report.revenue.total_captured', 250000)
            ->where('report.topServices.0.requests', 1));
});

test('custom ranges are validated and the report export is audited with its purpose', function () {
    $admin = User::factory()->staff(Role::Admin)->create();

    $this->actingAs($admin)->get('/admin/reports?from=2026-01-01&to=2025-01-01')->assertSessionHasErrors('to');
    $this->get('/admin/reports?from=2024-01-01&to=2026-01-01')->assertSessionHasErrors('to');

    $this->get('/admin/reports/export?preset=12w')->assertSessionHasErrors('purpose');

    $csv = $this->get('/admin/reports/export?from=2026-10-01&to=2026-10-31&purpose=Monthly+operations+review')->assertOk()->streamedContent();

    expect($csv)->toStartWith('section,item,metric,value')
        ->toContain('funnel,Requested,count,0')
        ->and(AuditEvent::query()->where('action', 'reports.exported')->value('meta'))->toMatchArray(['from' => '2026-10-01', 'to' => '2026-10-31']);
});

test('staff save, overwrite and delete their own views on lists they can open', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $this->actingAs($operator)
        ->postJson('/admin/saved-views', ['list' => 'bookings', 'name' => 'Hyderabad poojas', 'query' => 'page=3&status=submitted&city=1'])
        ->assertCreated()
        ->assertJsonPath('view.query', 'city=1&status=submitted');

    $this->postJson('/admin/saved-views', ['list' => 'bookings', 'name' => 'Hyderabad poojas', 'query' => 'status=confirmed'])
        ->assertOk();

    $this->getJson('/admin/saved-views?list=bookings')
        ->assertOk()
        ->assertJsonCount(1, 'views')
        ->assertJsonPath('views.0.query', 'status=confirmed');

    $this->getJson('/admin/saved-views?list=content')->assertForbidden();

    $view = SavedView::query()->sole();
    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())->deleteJson("/admin/saved-views/{$view->id}")->assertNotFound();
    $this->actingAs($operator)->deleteJson("/admin/saved-views/{$view->id}")->assertOk()->assertJsonCount(0, 'views');
});

test('the dashboard activity feed only shows events from the viewer\'s areas', function () {
    $booking = Booking::factory()->create();
    AuditEvent::record('booking.offer_issued', $booking, null, [], User::factory()->staff(Role::BookingOperator)->create());
    AuditEvent::record('access.revoked', null, 'Left the team', [], User::factory()->staff(Role::SuperAdmin)->create());
    AuditEvent::record('staff.signed_in');

    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())
        ->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->has('activity', 1)
            ->where('activity.0.action', 'booking.offer_issued')
            ->where('activity.0.href', "/admin/bookings/{$booking->id}"));

    $this->actingAs(User::factory()->staff(Role::Admin)->create())
        ->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->has('activity', 2));
});
