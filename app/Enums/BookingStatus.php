<?php

namespace App\Enums;

/**
 * Combined request and booking lifecycle (PRD section 19).
 *
 * Request: Draft → Submitted → UnderReview ↔ AwaitingClarification → OfferIssued → AwaitingPayment
 * Booking: AwaitingPayment → Confirmed → InProgress → Completed
 */
enum BookingStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case AwaitingClarification = 'awaiting_clarification';
    case OfferIssued = 'offer_issued';
    case AwaitingPayment = 'awaiting_payment';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case RescheduleRequested = 'reschedule_requested';
    case CancellationRequested = 'cancellation_requested';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';
    case NoShow = 'no_show';
    case FulfilmentException = 'fulfilment_exception';
    case PaidNeedsResolution = 'paid_needs_resolution';

    /**
     * Human readable label shown to devotees and staff.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Request submitted',
            self::UnderReview => 'Under review',
            self::AwaitingClarification => 'Awaiting your details',
            self::OfferIssued => 'Offer ready',
            self::AwaitingPayment => 'Payment due',
            self::Confirmed => 'Confirmed',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
            self::RescheduleRequested => 'Reschedule requested',
            self::CancellationRequested => 'Cancellation requested',
            self::Cancelled => 'Cancelled',
            self::Rejected => 'Not available',
            self::Withdrawn => 'Withdrawn',
            self::Expired => 'Offer expired',
            self::NoShow => 'No-show recorded',
            self::FulfilmentException => 'Under investigation',
            self::PaidNeedsResolution => 'Paid – needs resolution',
        };
    }

    /**
     * Visual tone used by status badges.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Confirmed, self::Completed, self::InProgress => 'success',
            self::OfferIssued, self::AwaitingPayment, self::AwaitingClarification => 'action',
            self::Submitted, self::UnderReview, self::RescheduleRequested, self::CancellationRequested, self::Draft => 'info',
            self::PaidNeedsResolution, self::FulfilmentException, self::NoShow => 'danger',
            default => 'muted',
        };
    }

    /**
     * Whether the devotee must act next.
     */
    public function needsUserAction(): bool
    {
        return in_array($this, [self::AwaitingClarification, self::OfferIssued, self::AwaitingPayment], true);
    }

    /**
     * Whether the lifecycle has ended.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Completed, self::Cancelled, self::Rejected, self::Withdrawn, self::Expired, self::NoShow,
        ], true);
    }

    /**
     * Whether the service is booked and paid.
     */
    public function isConfirmedBooking(): bool
    {
        return in_array($this, [self::Confirmed, self::InProgress, self::RescheduleRequested, self::CancellationRequested], true);
    }

    /**
     * Allowed next states.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Withdrawn, self::Expired],
            self::Submitted => [self::UnderReview, self::Rejected, self::Withdrawn],
            self::UnderReview => [self::AwaitingClarification, self::OfferIssued, self::Rejected, self::Withdrawn],
            self::AwaitingClarification => [self::UnderReview, self::OfferIssued, self::Rejected, self::Withdrawn],
            self::OfferIssued => [self::AwaitingPayment, self::UnderReview, self::Expired, self::Withdrawn, self::Rejected],
            self::AwaitingPayment => [self::Confirmed, self::OfferIssued, self::UnderReview, self::Expired, self::Withdrawn, self::PaidNeedsResolution],
            self::Confirmed => [self::InProgress, self::Completed, self::RescheduleRequested, self::CancellationRequested, self::Cancelled, self::NoShow, self::FulfilmentException],
            self::InProgress => [self::Completed, self::NoShow, self::FulfilmentException],
            self::RescheduleRequested => [self::Confirmed, self::Cancelled, self::CancellationRequested],
            self::CancellationRequested => [self::Cancelled, self::Confirmed],
            self::FulfilmentException => [self::Completed, self::Cancelled, self::Confirmed],
            self::NoShow => [self::FulfilmentException],
            self::PaidNeedsResolution => [self::Confirmed, self::Cancelled],
            default => [],
        };
    }

    /**
     * Whether a transition to the given state is allowed.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->transitions(), true);
    }
}
