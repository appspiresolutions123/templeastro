<?php

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\Review;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Payments\RefundService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * A refund request against a fresh captured booking.
 */
function listFiltersRefund(User $requester, int $amount): Refund
{
    $booking = Booking::factory()->status(BookingStatus::Cancelled)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'total_minor' => 900000, 'base_minor' => 900000]);
    PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => 900000]);

    return app(RefundService::class)->request($booking, $amount, 'provider_cancellation', $requester);
}

/**
 * A payment attempt on its own booking and quote.
 */
function listFiltersPayment(int $amount, bool $captured = true): PaymentAttempt
{
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'total_minor' => $amount, 'base_minor' => $amount]);
    $factory = $captured ? PaymentAttempt::factory()->captured() : PaymentAttempt::factory();

    return $factory->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => $amount]);
}

test('the payments ledger sorts by amount, honours rows per page and drops unknown filter values', function () {
    $finance = User::factory()->staff(Role::FinanceApprover)->create();
    listFiltersPayment(200000);
    listFiltersPayment(900000);
    listFiltersPayment(500000, captured: false);

    $this->actingAs($finance)->get('/admin/payments?sort=-amount&per_page=10&status=bogus&gateway=nope&from=2026-02-31')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/payments/Index')
            ->where('filters.sort', '-amount')
            ->where('filters.status', '')
            ->where('filters.gateway', '')
            ->where('filters.from', '')
            ->where('payments.per_page', 10)
            ->where('payments.data.0.amount_minor', 900000)
            ->where('payments.data.2.amount_minor', 200000)
            ->where('unreconciledCount', 2));

    $this->actingAs($finance)->get('/admin/payments?sort=drop_table&per_page=7')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', '')
            ->where('payments.per_page', 25));
});

test('the payments export keeps working with a sort in the query string', function () {
    $finance = User::factory()->staff(Role::FinanceApprover)->create();
    listFiltersPayment(350000);

    $this->actingAs($finance)
        ->get('/admin/payments/export?purpose=Monthly+settlement&sort=-amount&status=captured')
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    expect(AuditEvent::where('action', 'payments.exported')->value('meta')['filters'] ?? null)->toBe(['status' => 'captured']);
});

test('the refund queue sorts by amount and keeps the status tab when filtering', function () {
    $operator = User::factory()->staff(Role::BookingOperator)->create();
    $finance = User::factory()->staff(Role::FinanceApprover)->create();
    $small = listFiltersRefund($operator, 100000);
    $large = listFiltersRefund($operator, 400000);

    $this->actingAs($finance)->get('/admin/refunds?sort=-amount&per_page=50')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/refunds/Index')
            ->where('filters.status', 'requested')
            ->where('filters.sort', '-amount')
            ->where('refunds.per_page', 50)
            ->where('refunds.data.0.id', $large->id)
            ->where('refunds.data.1.id', $small->id));

    $this->actingAs($finance)->get('/admin/refunds?min=2000&over_limit[]=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.over_limit', '')
            ->has('refunds.data', 1)
            ->where('refunds.data.0.id', $large->id));
});

test('support quick views and filters narrow the case list', function () {
    $agent = User::factory()->staff(Role::SupportAgent)->create();
    $mine = SupportCase::factory()->create(['assignee_id' => $agent->id, 'priority' => 'urgent']);
    $overdue = SupportCase::factory()->create(['due_at' => now()->subHour()]);
    $waiting = SupportCase::factory()->create(['status' => CaseStatus::AwaitingUser]);
    SupportCase::factory()->create(['status' => CaseStatus::Closed]);

    $ids = fn (string $query) => collect($this->actingAs($agent)->get('/admin/support?'.$query)
        ->assertOk()
        ->viewData('page')['props']['cases']['data'])->pluck('id')->all();

    expect($ids('status=needs_action'))->toEqualCanonicalizing([$mine->id, $overdue->id])
        ->and($ids('assignee=me&status=active'))->toBe([$mine->id])
        ->and($ids('due=overdue'))->toBe([$overdue->id])
        ->and($ids('status=awaiting_user'))->toBe([$waiting->id])
        ->and($ids('priority=urgent&status=active'))->toBe([$mine->id]);

    $this->actingAs($agent)->get('/admin/support')
        ->assertInertia(fn (Assert $page) => $page
            ->where('quickViews.needs_action', 2)
            ->where('quickViews.mine', 1)
            ->where('quickViews.overdue', 1)
            ->where('quickViews.urgent', 1));
});

test('support cases sort by due date and reject unknown filter values', function () {
    $agent = User::factory()->staff(Role::SupportAgent)->create();
    $later = SupportCase::factory()->create(['due_at' => now()->addDays(3)]);
    $sooner = SupportCase::factory()->create(['due_at' => now()->addHour()]);

    $this->actingAs($agent)->get('/admin/support?sort=-due&status=nope&assignee=999999&category=x')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', '-due')
            ->where('filters.status', '')
            ->where('filters.assignee', '')
            ->where('filters.category', '')
            ->where('cases.data.0.id', $later->id)
            ->where('cases.data.1.id', $sooner->id));
});

test('the support export is audited, filtered and free of devotee contact data', function () {
    $agent = User::factory()->staff(Role::SupportAgent)->create();
    $devotee = User::factory()->create(['email' => 'private.person@example.com', 'name' => 'Private Person']);
    $urgent = SupportCase::factory()->create(['user_id' => $devotee->id, 'priority' => 'urgent', 'subject' => 'Secret subject line']);
    $normal = SupportCase::factory()->create();

    $this->actingAs($agent)->get('/admin/support/export?priority=urgent')->assertSessionHasErrors('purpose');

    $csv = $this->actingAs($agent)->get('/admin/support/export?priority=urgent&purpose=Monthly+SLA+review')
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain($urgent->reference)
        ->not->toContain($normal->reference)
        ->not->toContain('private.person@example.com')
        ->not->toContain('Private Person')
        ->not->toContain('Secret subject line');

    $event = AuditEvent::where('action', 'support_cases.exported')->firstOrFail();
    expect($event->actor_id)->toBe($agent->id)
        ->and($event->meta['filters'])->toBe(['priority' => 'urgent'])
        ->and($event->meta['rows'])->toBe(1);
});

test('only support staff can export cases', function () {
    $this->actingAs(User::factory()->staff(Role::ContentEditor)->create())
        ->get('/admin/support/export?purpose=Monthly+SLA+review')
        ->assertForbidden();
});

test('the account list filters by last sign-in and sorts by name without fuzzy matching people', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    $recent = User::factory()->create(['name' => 'Zara Recent', 'last_login_at' => now()->subDay()]);
    $dormant = User::factory()->create(['name' => 'Arun Dormant', 'last_login_at' => now()->subDays(120)]);
    $never = User::factory()->create(['name' => 'Meera Never', 'last_login_at' => null]);

    $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/users?'.$query)
        ->assertOk()
        ->viewData('page')['props']['users']['data'])->pluck('name')->all();

    expect($names('last_login=7d'))->toBe([$recent->name])
        ->and($names('last_login=dormant'))->toBe([$dormant->name])
        ->and($names('last_login=never'))->toContain($never->name)->not->toContain($recent->name)
        ->and($names('sort=name&last_login='))->toBe(collect($names('sort=name'))->sort()->values()->all())
        ->and($names('q=Zara'))->toBe([]);
});

test('the privacy queue filters by request type', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    $user = User::factory()->create();
    $user->privacyRequests()->create(['type' => 'export', 'status' => 'requested']);
    $user->privacyRequests()->create(['type' => 'deletion', 'status' => 'requested']);

    $this->actingAs($admin)->get('/admin/users?tab=privacy&privacy_type=deletion&privacy_status=bogus')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.privacy_type', 'deletion')
            ->where('filters.privacy_status', '')
            ->has('privacyRequests.data', 1)
            ->where('privacyRequests.data.0.type', 'deletion'));
});

test('review moderation searches text and sorts by rating', function () {
    $moderator = User::factory()->staff(Role::SuperAdmin)->create();
    $low = Review::factory()->create(['rating' => 2, 'title' => 'Late start', 'body' => 'The priest arrived late.']);
    $high = Review::factory()->create(['rating' => 5, 'title' => 'Wonderful', 'body' => 'Beautiful homam.']);

    $this->actingAs($moderator)->get('/admin/reviews-moderation?q=homam')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('reviews.data', 1)
            ->where('reviews.data.0.id', $high->id));

    $this->actingAs($moderator)->get('/admin/reviews-moderation?sort=rating&per_page=25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'rating')
            ->where('reviews.per_page', 25)
            ->where('reviews.data.0.id', $low->id)
            ->where('reviews.data.1.id', $high->id));
});
