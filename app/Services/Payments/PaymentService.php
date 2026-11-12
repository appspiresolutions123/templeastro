<?php

namespace App\Services\Payments;

use App\Enums\BookingStatus;
use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Bookings\CapacityService;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Checkout, signed-event handling and reconciliation (F04, AC 03–05).
 */
class PaymentService
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private PaymentGateway $gateway,
        private CapacityService $capacity,
        private BookingWorkflow $workflow,
        private Notifier $notifier,
    ) {}

    /**
     * Start (or resume) a hosted checkout for an accepted offer. Returns the gateway URL.
     */
    public function startCheckout(Booking $booking, User $user): string
    {
        if ($booking->user_id !== $user->id) {
            throw DomainRuleException::because('FORBIDDEN', __('This booking is not available.'));
        }

        if ($booking->status !== BookingStatus::AwaitingPayment || $booking->acceptedQuote === null) {
            throw DomainRuleException::because('PAYMENT_NOT_DUE', __('Payment is not due for this booking.'));
        }

        $quote = $booking->acceptedQuote;

        if ($quote->expires_at->isPast()) {
            $this->workflow->transition($booking, BookingStatus::UnderReview, null, __('The offer expired before payment. Our team will refresh it — you have not been charged.'));

            throw DomainRuleException::because('OFFER_EXPIRED', __('This offer expired before payment. No charge was made; our team will send a refreshed offer.'));
        }

        $open = $booking->payments()->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending])->first();

        if ($open) {
            $this->reconcile($open);
            $open->refresh();

            if ($open->status === PaymentStatus::Captured) {
                throw DomainRuleException::because('PAYMENT_CAPTURED', __('Payment already received for this booking.'));
            }

            if (in_array($open->status, [PaymentStatus::Created, PaymentStatus::Pending], true) && $open->expires_at?->isFuture()) {
                return route('sandbox-gateway.show', $open->gateway_order_id);
            }
        }

        return DB::transaction(function () use ($booking, $quote) {
            $hold = $booking->slot ? $this->capacity->hold($booking->slot, $booking) : null;

            $attempt = $booking->payments()->create([
                'quote_id' => $quote->id,
                'slot_hold_id' => $hold?->id,
                'gateway' => $this->gateway->name(),
                'idempotency_key' => $booking->id.':'.$quote->id.':'.($booking->payments()->count() + 1),
                'amount_minor' => $quote->total_minor,
                'currency' => $quote->currency,
                'status' => PaymentStatus::Pending,
                'expires_at' => now()->addMinutes(CapacityService::HOLD_MINUTES),
            ]);

            return $this->gateway->createOrder($attempt);
        });
    }

    /**
     * Record and apply a verified gateway event. Duplicate event ids are ignored.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleEvent(string $eventId, string $type, array $payload, bool $signatureValid): PaymentEvent
    {
        $existing = PaymentEvent::where('event_id', $eventId)->first();

        if ($existing) {
            return $existing;
        }

        $attempt = PaymentAttempt::where('gateway_order_id', $payload['order_id'] ?? null)->first();

        $event = PaymentEvent::create([
            'gateway' => $this->gateway->name(),
            'event_id' => $eventId,
            'type' => $type,
            'payment_attempt_id' => $attempt?->id,
            'payload' => $payload,
            'signature_valid' => $signatureValid,
        ]);

        if (! $signatureValid || $attempt === null) {
            $event->update(['outcome' => $signatureValid ? 'unknown_order' : 'invalid_signature', 'processed_at' => now()]);

            return $event;
        }

        $outcome = match ($type) {
            'payment.captured' => $this->applyCapture($attempt, $payload['payment_id'] ?? null, $payload['method'] ?? null),
            'payment.failed' => $this->applyFailure($attempt, $payload['reason'] ?? __('Payment was declined.')),
            default => 'ignored',
        };

        $event->update(['outcome' => $outcome, 'processed_at' => now()]);

        return $event;
    }

    /**
     * Ask the gateway for the latest status and apply it.
     */
    public function reconcile(PaymentAttempt $attempt): PaymentAttempt
    {
        if ($attempt->status->isFinal()) {
            return $attempt;
        }

        $result = $this->gateway->fetchStatus($attempt);
        $attempt->update(['last_checked_at' => now()]);

        match ($result['status']) {
            'captured' => $this->applyCapture($attempt, $result['payment_id'], $result['method']),
            'failed' => $this->applyFailure($attempt, __('Payment was declined.')),
            default => $attempt->expires_at?->lt(now()->subMinutes(20)) ? $this->expire($attempt) : null,
        };

        return $attempt->refresh();
    }

    /**
     * Apply a capture: confirm when capacity is still valid, otherwise flag Paid needs resolution.
     */
    private function applyCapture(PaymentAttempt $attempt, ?string $paymentId, ?string $method): string
    {
        return DB::transaction(function () use ($attempt, $paymentId, $method) {
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ($attempt->status === PaymentStatus::Captured) {
                return 'already_captured';
            }

            $attempt->update([
                'status' => PaymentStatus::Captured,
                'gateway_payment_id' => $paymentId,
                'method' => $method,
                'captured_at' => now(),
            ]);

            $booking = Booking::query()->lockForUpdate()->findOrFail($attempt->booking_id);
            $otherCaptures = $booking->payments()->where('status', PaymentStatus::Captured)->whereKeyNot($attempt->id)->exists();

            if ($otherCaptures) {
                $this->openFinanceCase($booking, __('Duplicate capture :id received for an already paid booking. Return the surplus through a controlled refund.', ['id' => $attempt->id]));

                return 'duplicate_capture';
            }

            $capacityOk = $attempt->hold === null || $this->capacity->commit($attempt->hold);

            if ($booking->status === BookingStatus::AwaitingPayment && $capacityOk) {
                $quote = $attempt->quote;

                $this->workflow->transition($booking, BookingStatus::Confirmed, null, __('Payment verified. Your booking is confirmed.'), [
                    'scheduled_start' => $quote->starts_at,
                    'scheduled_end' => $quote->ends_at,
                    'confirmed_at' => now(),
                ]);

                $this->notifier->bookingNotice($booking, 'booking_confirmed');

                return 'confirmed';
            }

            $this->flagPaidNeedsResolution($booking);

            return 'paid_needs_resolution';
        });
    }

    /**
     * Apply a failure and release any hold.
     */
    private function applyFailure(PaymentAttempt $attempt, string $reason): string
    {
        if ($attempt->status === PaymentStatus::Captured) {
            return 'ignored_after_capture';
        }

        $attempt->update(['status' => PaymentStatus::Failed, 'failure_reason' => $reason]);

        if ($attempt->hold) {
            $this->capacity->release($attempt->hold);
        }

        $this->workflow->log($attempt->booking, null, null, null, __('A payment attempt failed: :reason No money was taken.', ['reason' => $reason]), 'public', 'payment');

        return 'failed';
    }

    /**
     * Expire an abandoned attempt after reconciliation found no capture.
     */
    private function expire(PaymentAttempt $attempt): void
    {
        $attempt->update(['status' => PaymentStatus::Expired]);

        if ($attempt->hold) {
            $this->capacity->release($attempt->hold);
        }
    }

    /**
     * Visible exception: money captured but the booking cannot be confirmed.
     */
    private function flagPaidNeedsResolution(Booking $booking): void
    {
        $message = __('Payment received but the reserved time was no longer available. Our team will rebook or refund you — please do not pay again.');

        if ($booking->status->canTransitionTo(BookingStatus::PaidNeedsResolution)) {
            $this->workflow->transition($booking, BookingStatus::PaidNeedsResolution, null, $message);
        } else {
            $from = $booking->status;
            $booking->update(['status' => BookingStatus::PaidNeedsResolution, 'version' => $booking->version + 1]);
            $this->workflow->log($booking, $from, BookingStatus::PaidNeedsResolution, null, $message);
        }

        $this->openFinanceCase($booking, __('Late capture without valid capacity. Rebook with consent or refund in full.'));
    }

    /**
     * Open a priority finance case linked to the booking.
     */
    private function openFinanceCase(Booking $booking, string $body): void
    {
        $case = SupportCase::create([
            'user_id' => $booking->user_id,
            'booking_id' => $booking->id,
            'category' => CaseCategory::Payment,
            'subject' => __('Payment exception on :reference', ['reference' => $booking->reference]),
            'status' => CaseStatus::Open,
            'priority' => 'urgent',
            'source' => 'system',
            'due_at' => now()->addHours(4),
        ]);

        $case->messages()->create(['author_type' => 'system', 'body' => $body, 'is_internal' => true]);
    }
}
