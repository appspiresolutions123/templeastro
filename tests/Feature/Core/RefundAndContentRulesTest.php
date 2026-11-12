<?php

use App\Enums\BookingStatus;
use App\Enums\ContentStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\HelpArticle;
use App\Models\PaymentAttempt;
use App\Models\Quote;
use App\Models\User;
use App\Services\Content\ContentPublisher;
use App\Services\Payments\RefundService;

function paidBooking(int $amount = 400000): Booking
{
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create();
    $quote = Quote::factory()->create(['booking_id' => $booking->id, 'total_minor' => $amount, 'base_minor' => $amount]);
    PaymentAttempt::factory()->captured()->create(['booking_id' => $booking->id, 'quote_id' => $quote->id, 'amount_minor' => $amount]);

    return $booking;
}

test('refunds can never exceed the captured balance including in-flight requests', function () {
    $booking = paidBooking();
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    app(RefundService::class)->request($booking, 300000, 'partial', $operator);

    expect(fn () => app(RefundService::class)->request($booking, 150000, 'more', $operator))
        ->toThrow(DomainRuleException::class);
    expect($booking->refundableBalance())->toBe(100000);
});

test('the refund requester cannot approve the same refund', function () {
    $finance = User::factory()->staff(Role::FinanceApprover, Role::BookingOperator)->create();
    $refund = app(RefundService::class)->request(paidBooking(), 100000, 'test', $finance);

    app(RefundService::class)->approve($refund, $finance);
})->throws(DomainRuleException::class, 'cannot approve');

test('an approved refund is processed and audited', function () {
    $refund = app(RefundService::class)->request(paidBooking(), 100000, 'test', User::factory()->staff(Role::BookingOperator)->create());
    $finance = User::factory()->staff(Role::FinanceApprover)->create();

    $result = app(RefundService::class)->approve($refund, $finance, 'Policy tier 100%');

    expect($result->status)->toBe(RefundStatus::Succeeded)
        ->and($result->gateway_refund_id)->not->toBeNull()
        ->and(AuditEvent::where('action', 'refund.approved')->exists())->toBeTrue();
});

test('a failed refund keeps its idempotency key on retry', function () {
    $refund = app(RefundService::class)->request(paidBooking(), 100000, 'test', User::factory()->staff(Role::BookingOperator)->create(), '[simulate-failure]');
    $key = $refund->idempotency_key;

    $result = app(RefundService::class)->approve($refund, User::factory()->staff(Role::FinanceApprover)->create());

    expect($result->status)->toBe(RefundStatus::Failed)
        ->and($result->refresh()->idempotency_key)->toBe($key);
});

test('authors cannot publish their own content but a reviewer can', function () {
    $article = HelpArticle::create(['category' => 'booking', 'title' => 'Draft', 'slug' => 'draft', 'body' => 'x', 'status' => 'draft']);
    $editor = User::factory()->staff(Role::ContentEditor, Role::ContentReviewer)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $publisher = app(ContentPublisher::class);

    $version = $publisher->submit($publisher->saveDraft($article, ['title' => 'How booking works', 'body' => 'Steps'], $editor), $editor);

    expect(fn () => $publisher->approve($version, $editor))->toThrow(DomainRuleException::class);

    $publisher->approve($version->refresh(), $reviewer);

    expect($article->refresh()->status)->toBe('published')
        ->and($article->title)->toBe('How booking works')
        ->and($version->refresh()->status)->toBe(ContentStatus::Published);
});

test('approved telugu versions only update translations', function () {
    $article = HelpArticle::create(['category' => 'booking', 'title' => 'Payments', 'slug' => 'payments', 'body' => 'English body', 'status' => 'published']);
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $publisher = app(ContentPublisher::class);

    $version = $publisher->submit($publisher->saveDraft($article, ['title' => 'చెల్లింపులు', 'slug' => 'ignored'], $editor, 'te'), $editor);
    $publisher->approve($version, User::factory()->staff(Role::ContentReviewer)->create());

    $article->refresh();
    app()->setLocale('te');

    expect($article->title)->toBe('Payments')
        ->and($article->slug)->toBe('payments')
        ->and($article->translated('title'))->toBe('చెల్లింపులు');
});

test('audit events are append only', function () {
    $event = AuditEvent::record('test.action');

    expect(fn () => $event->update(['action' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class);
});
