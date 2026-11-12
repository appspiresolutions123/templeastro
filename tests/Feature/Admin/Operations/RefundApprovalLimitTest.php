<?php

use App\Enums\BookingStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payments\RefundService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    config(['temple.refunds.approval_limit_minor' => 2500000]);
});

function limitRefund(int $amount, ?User $requester = null): Refund
{
    $booking = Booking::factory()->status(BookingStatus::Cancelled)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'total_minor' => $amount, 'base_minor' => $amount]);
    PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => $amount]);

    return app(RefundService::class)->request($booking, $amount, 'provider_cancellation', $requester ?? User::factory()->staff(Role::BookingOperator)->create());
}

test('a finance approver can approve a refund up to the delegated limit', function () {
    $refund = limitRefund(2500000);
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->post("/admin/refunds/{$refund->id}/approve")->assertSessionHasNoErrors();

    expect($refund->refresh()->status)->toBe(RefundStatus::Succeeded);
});

test('a refund above the limit needs a super admin', function () {
    $refund = limitRefund(2500100);
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)
        ->from("/admin/refunds/{$refund->id}")
        ->post("/admin/refunds/{$refund->id}/approve")
        ->assertSessionHasErrors(['domain' => 'This refund is above the delegated approval limit of ₹25,000. A super admin must approve it.']);

    expect($refund->refresh()->status)->toBe(RefundStatus::Requested)
        ->and(AuditEvent::where('action', 'refund.over_limit_blocked')->where('actor_id', $finance->id)->exists())->toBeTrue();

    $superAdmin = User::factory()->staff(Role::SuperAdmin)->create();
    $this->actingAs($superAdmin)->post("/admin/refunds/{$refund->id}/approve")->assertSessionHasNoErrors();

    expect($refund->refresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->approved_by)->toBe($superAdmin->id);
});

test('the limit is configurable and shown with a needs super admin flag', function () {
    config(['temple.refunds.approval_limit_minor' => 100000]);
    $over = limitRefund(150000);
    limitRefund(50000);
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->get('/admin/refunds')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/refunds/Index')
            ->where('approvalLimit.minor', 100000)
            ->where('approvalLimit.formatted', '₹1,000')
            ->where('refunds.data', fn ($rows) => collect($rows)->firstWhere('id', $over->id)['over_limit'] === true
                && collect($rows)->where('over_limit', true)->count() === 1));

    $this->actingAs($finance)->get("/admin/refunds/{$over->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('refund.over_limit', true)
            ->where('can.approveOverLimit', false));
});

test('refund filters narrow by date, requester, amount and over-limit flag', function () {
    $requester = User::factory()->staff(Role::BookingOperator)->create();
    $small = limitRefund(100000, $requester);
    $large = limitRefund(3000000);
    $old = limitRefund(200000);
    $old->forceFill(['created_at' => now()->subDays(40)])->save();
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $ids = fn (string $query) => collect($this->actingAs($finance)->get('/admin/refunds?'.$query)->viewData('page')['props']['refunds']['data'])->pluck('id')->all();

    expect($ids('requester='.$requester->id))->toBe([$small->id])
        ->and($ids('min=1500'))->toEqualCanonicalizing([$large->id, $old->id])
        ->and($ids('max=1000'))->toBe([$small->id])
        ->and($ids('over_limit=1'))->toBe([$large->id])
        ->and($ids('from='.now()->subDays(2)->toDateString().'&to='.now()->toDateString()))->toEqualCanonicalizing([$small->id, $large->id]);

    $this->actingAs($finance)->get('/admin/refunds?over_limit=1&min=10')
        ->assertInertia(fn (Assert $page) => $page->where('filters.over_limit', '1')->where('filters.min', '10'));
});

test('refund export requires a purpose, is audited and neutralises formulas', function () {
    $refund = limitRefund(120000);
    $refund->forceFill(['reason' => '=HYPERLINK("x")'])->save();
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $this->actingAs($finance)->get('/admin/refunds/export')->assertSessionHasErrors('purpose');

    $response = $this->actingAs($finance)->get('/admin/refunds/export?status=all&purpose=Month-end+reconciliation');
    $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = $response->streamedContent();

    expect($csv)->toContain($refund->reference)
        ->and($csv)->toContain("'=HYPERLINK")
        ->and($csv)->not->toContain($refund->booking->user->email)
        ->and(AuditEvent::where('action', 'refunds.exported')->where('reason', 'Month-end reconciliation')->exists())->toBeTrue();
});

test('support agents can see their refund queue but cannot export or approve', function () {
    $support = User::factory()->staff(Role::SupportAgent)->create();
    $refund = limitRefund(50000);

    $this->actingAs($support)->get('/admin/refunds')->assertOk();
    $this->actingAs($support)->get('/admin/refunds/export?purpose=Testing+export')->assertForbidden();
    $this->actingAs($support)->post("/admin/refunds/{$refund->id}/approve")->assertForbidden();

    expect($refund->refresh()->status)->toBe(RefundStatus::Requested);
});
