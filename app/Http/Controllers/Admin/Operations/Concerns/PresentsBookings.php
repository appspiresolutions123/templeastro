<?php

namespace App\Http\Controllers\Admin\Operations\Concerns;

use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Compact booking row used by queues, the dashboard and user summaries.
 *
 * Callers should eager load: user, service, city, assignedProvider, requestedProvider, operator.
 */
trait PresentsBookings
{
    /**
     * Statuses still awaiting operator review (24 staffed hour SLA).
     *
     * @return list<BookingStatus>
     */
    protected static function reviewStatuses(): array
    {
        return [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification];
    }

    /**
     * When the next operator action is due.
     */
    protected function bookingDueAt(Booking $booking): ?CarbonInterface
    {
        return match (true) {
            in_array($booking->status, [BookingStatus::Submitted, BookingStatus::UnderReview], true) => ($booking->submitted_at ?? $booking->created_at)?->copy()->addHours(24),
            $booking->status === BookingStatus::OfferIssued => $booking->relationLoaded('quotes')
                ? $booking->quotes->firstWhere('status.value', 'issued')?->expires_at
                : null,
            $booking->status === BookingStatus::AwaitingPayment => $booking->relationLoaded('acceptedQuote')
                ? $booking->acceptedQuote?->expires_at
                : null,
            $booking->status->isConfirmedBooking() => $booking->scheduled_start,
            default => null,
        };
    }

    /**
     * Queue row projection. Never includes intake, address or meeting links.
     *
     * @return array{id: string, reference: string, status: string, status_label: string, tone: string, domain: string, domain_label: string, service: string|null, city: string|null, mode: string|null, customer: string|null, customer_email: string|null, provider: string|null, provider_assigned: bool, operator: string|null, operator_id: int|null, preferred_date: string|null, preferred_window: string|null, scheduled_start: string|null, timezone: string, submitted_at: string|null, updated_at: string|null, due_at: string|null, is_overdue: bool, version: int}
     */
    protected function bookingRow(Booking $booking, ?User $viewer = null): array
    {
        $due = $this->bookingDueAt($booking);
        $provider = $booking->assignedProvider ?? $booking->requestedProvider;
        $canSeeContact = $viewer?->hasPermission(Permission::ViewSensitiveIntake) ?? false;

        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'status_label' => $booking->status->label(),
            'tone' => $booking->status->tone(),
            'domain' => $booking->domain->value,
            'domain_label' => $booking->domain->label(),
            'service' => $booking->service?->title,
            'city' => $booking->city?->name,
            'mode' => $booking->mode,
            'customer' => $booking->user?->name,
            'customer_email' => $booking->user ? ($canSeeContact ? $booking->user->email : $booking->user->maskedEmail()) : null,
            'provider' => $provider?->name,
            'provider_assigned' => $booking->assignedProvider !== null,
            'operator' => $booking->operator?->name,
            'operator_id' => $booking->operator_id,
            'preferred_date' => $booking->preferred_date?->toDateString(),
            'preferred_window' => $booking->preferred_window,
            'scheduled_start' => $booking->scheduled_start?->toIso8601String(),
            'timezone' => $booking->timezone,
            'submitted_at' => $booking->submitted_at?->toIso8601String(),
            'updated_at' => $booking->updated_at?->toIso8601String(),
            'due_at' => $due?->toIso8601String(),
            'is_overdue' => $due !== null && $due->isPast() && ! $booking->status->isTerminal(),
            'version' => $booking->version,
        ];
    }
}
