<?php

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Booking;
use App\Models\User;
use App\Services\Notifications\Notifier;
use App\Services\Payments\RefundService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * User and provider cancellation using the accepted policy snapshot (F05, F06).
 */
class CancellationService
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private BookingWorkflow $workflow,
        private RefundService $refunds,
        private Notifier $notifier,
    ) {}

    /**
     * Estimate the refund for a user cancellation right now.
     *
     * @return array{eligible: bool, mode: string, refund_minor: int, refund: string, percent: int, hours_before: int|null, reason: string, captured_minor: int, already_refunded_minor?: int}
     */
    public function estimate(Booking $booking): array
    {
        $captured = (int) ($booking->capturedPayment()?->amount_minor ?? 0);
        $paidStates = [BookingStatus::Confirmed, BookingStatus::RescheduleRequested];
        $unpaidStates = [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification, BookingStatus::OfferIssued, BookingStatus::AwaitingPayment];

        if (in_array($booking->status, $unpaidStates, true)) {
            return ['eligible' => true, 'mode' => 'withdraw', 'refund_minor' => 0, 'refund' => Money::format(0), 'percent' => 0, 'hours_before' => null, 'captured_minor' => 0,
                'reason' => __('No payment has been taken, so withdrawing this request costs nothing.')];
        }

        if (! in_array($booking->status, $paidStates, true) || $booking->scheduled_start === null) {
            return ['eligible' => false, 'mode' => 'none', 'refund_minor' => 0, 'refund' => Money::format(0), 'percent' => 0, 'hours_before' => null, 'captured_minor' => $captured,
                'reason' => __('This booking can no longer be cancelled online. Please contact support.')];
        }

        $hours = (int) floor(now()->diffInMinutes($booking->scheduled_start, false) / 60);

        if ($hours < 0) {
            return ['eligible' => false, 'mode' => 'none', 'refund_minor' => 0, 'refund' => Money::format(0), 'percent' => 0, 'hours_before' => $hours, 'captured_minor' => $captured,
                'reason' => __('The appointment time has passed. If something went wrong, open a support case.')];
        }

        $percent = 0;
        $label = __('Inside the final window, cancellation is not refundable under the accepted policy.');

        foreach ($booking->policy?->cancellationTiers() ?? [] as $tier) {
            if ($hours >= $tier['hours_before']) {
                $percent = (int) $tier['refund_percent'];
                $label = isset($tier['label'])
                    ? __((string) $tier['label'])
                    : __(':percent% refund when cancelled at least :hours hours before the start.', ['percent' => $percent, 'hours' => $tier['hours_before']]);
                break;
            }
        }

        $balance = $booking->refundableBalance();
        $refund = min($balance, intdiv($captured * $percent, 100));

        return ['eligible' => true, 'mode' => 'cancel', 'refund_minor' => $refund, 'refund' => Money::format($refund), 'percent' => $percent, 'hours_before' => $hours, 'captured_minor' => $captured, 'reason' => $label,
            // Money already refunded (or being refunded) is never paid back twice.
            'already_refunded_minor' => max(0, $captured - $balance)];
    }

    /**
     * Devotee cancels or withdraws. Revalidates eligibility atomically.
     */
    public function cancelByUser(Booking $booking, User $user, string $reason, int $expectedVersion): Booking
    {
        return DB::transaction(function () use ($booking, $user, $reason, $expectedVersion) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $estimate = $this->estimate($booking);

            if (! $estimate['eligible']) {
                throw DomainRuleException::because('NOT_CANCELLABLE', $estimate['reason']);
            }

            if ($estimate['mode'] === 'withdraw') {
                $booking = $this->workflow->transition($booking, BookingStatus::Withdrawn, $user, __('You withdrew this request.'), [
                    'cancelled_at' => now(), 'cancellation_reason' => $reason, 'cancelled_by' => 'user',
                ], $expectedVersion);
                $this->releaseHolds($booking);

                return $booking;
            }

            $booking = $this->workflow->transition($booking, BookingStatus::Cancelled, $user, __('You cancelled this booking. Estimated refund: :amount.', ['amount' => $estimate['refund']]), [
                'cancelled_at' => now(), 'cancellation_reason' => $reason, 'cancelled_by' => 'user',
            ], $expectedVersion);

            $this->releaseHolds($booking);

            if ($estimate['refund_minor'] > 0) {
                $this->refunds->request($booking, $estimate['refund_minor'], 'user_cancellation', $user, $reason, [
                    'policy_version_id' => $booking->policy_version_id,
                    'percent' => $estimate['percent'],
                    'hours_before' => $estimate['hours_before'],
                ]);
            }

            $this->notifier->bookingNotice($booking, 'booking_cancelled');
            $this->notifier->providerUpdate($booking, 'cancelled');

            return $booking;
        });
    }

    /**
     * Staff completes a cancellation the devotee asked for (by phone, email or a recorded
     * request) using the same policy estimate and refund request as a self-service cancellation.
     */
    public function cancelOnBehalf(Booking $booking, User $staff, string $reason, int $expectedVersion): Booking
    {
        return DB::transaction(function () use ($booking, $staff, $reason, $expectedVersion) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($booking->version !== $expectedVersion) {
                throw DomainRuleException::because('VERSION_CONFLICT', __('This booking changed while you were working. Reload to see the latest state.'));
            }

            $probe = clone $booking;

            if ($booking->status === BookingStatus::CancellationRequested) {
                $probe->status = BookingStatus::Confirmed;
            }

            $estimate = $this->estimate($probe);

            if (! $estimate['eligible']) {
                throw DomainRuleException::because('NOT_CANCELLABLE', $estimate['reason']);
            }

            $attributes = ['cancelled_at' => now(), 'cancellation_reason' => $reason, 'cancelled_by' => 'support'];

            if ($estimate['mode'] === 'withdraw') {
                $booking = $this->workflow->transition($booking, BookingStatus::Withdrawn, $staff, __('Our support team withdrew this request at your request.'), $attributes, $expectedVersion);
                $this->releaseHolds($booking);

                return $booking;
            }

            $booking = $this->workflow->transition($booking, BookingStatus::Cancelled, $staff, __('Our support team cancelled this booking at your request. Estimated refund: :amount.', ['amount' => $estimate['refund']]), $attributes, $expectedVersion);

            $this->releaseHolds($booking);

            if ($estimate['refund_minor'] > 0) {
                $this->refunds->request($booking, $estimate['refund_minor'], 'user_cancellation', $staff, $reason, [
                    'policy_version_id' => $booking->policy_version_id,
                    'percent' => $estimate['percent'],
                    'hours_before' => $estimate['hours_before'],
                    'on_behalf' => true,
                ]);
            }

            $this->notifier->bookingNotice($booking, 'booking_cancelled');
            $this->notifier->providerUpdate($booking, 'cancelled');

            return $booking;
        });
    }

    /**
     * Provider or operations cancellation: full refund unless the user picks an alternative.
     */
    public function cancelByProvider(Booking $booking, User $operator, string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $operator, $reason) {
            $booking = $this->workflow->transition($booking, BookingStatus::Cancelled, $operator, __('The provider could not attend (:reason). A full refund has been requested; you may also ask us for an alternative.', ['reason' => $reason]), [
                'cancelled_at' => now(), 'cancellation_reason' => $reason, 'cancelled_by' => 'provider',
            ]);

            $this->releaseHolds($booking);

            if ($booking->refundableBalance() > 0) {
                $this->refunds->request($booking, $booking->refundableBalance(), 'provider_cancellation', $operator, $reason);
            }

            $this->notifier->bookingNotice($booking, 'booking_cancelled');

            return $booking;
        });
    }

    /**
     * Release all capacity held by the booking.
     */
    private function releaseHolds(Booking $booking): void
    {
        $booking->holds()->whereIn('status', [HoldStatus::Active, HoldStatus::Committed])->update(['status' => HoldStatus::Released]);
    }
}
