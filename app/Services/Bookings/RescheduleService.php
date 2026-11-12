<?php

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\QuoteStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reschedule keeps the original appointment until the replacement commits (F06, AC 08).
 * Pilgrimage trips move between departures (App\Services\Pilgrimage\TripReschedules); their
 * seats move in a Booking listener inside the acceptance transaction.
 */
class RescheduleService
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private BookingWorkflow $workflow,
        private CapacityService $capacity,
        private Notifier $notifier,
    ) {}

    /**
     * Devotee asks to move a confirmed booking.
     */
    public function request(Booking $booking, User $user, string $preferredDate, string $preferredWindow, ?string $note, int $expectedVersion): Booking
    {
        if ($booking->scheduled_start && $booking->scheduled_start->lt(now()->addHours(24))) {
            throw DomainRuleException::because('NOT_RESCHEDULABLE', __('Reschedule requests close 24 hours before the appointment. Please contact support.'));
        }

        return $this->workflow->transition($booking, BookingStatus::RescheduleRequested, $user, __('You asked to move this booking to :date (:window). Your current time stays reserved until a new one is confirmed.', [
            'date' => Carbon::parse($preferredDate)->format('j M Y'), 'window' => $preferredWindow,
        ]), ['preferred_date' => $preferredDate, 'preferred_window' => $preferredWindow, 'clarification_request' => $note], $expectedVersion);
    }

    /**
     * Operator proposes a replacement time at the same accepted price.
     */
    public function propose(Booking $booking, User $operator, ?int $slotId, ?string $startsAt, ?string $notes): Quote
    {
        if ($booking->status !== BookingStatus::RescheduleRequested) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('No reschedule is pending.'));
        }

        $accepted = $booking->acceptedQuote;

        if ($accepted === null) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('This booking has no accepted offer to reschedule.'));
        }

        $slot = $slotId ? AvailabilitySlot::findOrFail($slotId) : null;
        $start = $slot?->starts_at ?? Carbon::parse((string) $startsAt, $booking->timezone)->utc();

        return DB::transaction(function () use ($booking, $operator, $accepted, $slot, $start, $notes) {
            $booking->quotes()->where('status', QuoteStatus::Issued)->update(['status' => QuoteStatus::Superseded]);

            $quote = $booking->quotes()->create([
                'version' => (int) $booking->quotes()->max('version') + 1,
                'provider_id' => $slot?->provider_id ?? $booking->assigned_provider_id,
                'slot_id' => $slot?->id,
                'starts_at' => $start,
                'ends_at' => $slot?->ends_at ?? $start->copy()->addMinutes($booking->service->duration_minutes),
                'mode' => $booking->mode,
                'base_minor' => $accepted->base_minor,
                'materials_minor' => $accepted->materials_minor,
                'travel_minor' => $accepted->travel_minor,
                'platform_fee_minor' => $accepted->platform_fee_minor,
                'tax_minor' => $accepted->tax_minor,
                'total_minor' => $accepted->total_minor,
                'currency' => $accepted->currency,
                'notes' => trim(__('Reschedule proposal at the same accepted price.').' '.$notes),
                'policy_version_id' => $accepted->policy_version_id,
                'status' => QuoteStatus::Issued,
                'expires_at' => now()->addHours(24),
                'issued_by' => $operator->id,
            ]);

            $this->workflow->log($booking, null, null, $operator, __('A new time was proposed. Review and accept it to move your booking.'), 'public', 'reschedule');
            $this->notifier->bookingNotice($booking, 'reschedule_proposed');

            return $quote;
        });
    }

    /**
     * Devotee accepts the replacement: commit new capacity, then release the original atomically.
     */
    public function accept(Booking $booking, Quote $quote, User $user): Booking
    {
        if ($quote->booking_id !== $booking->id || $quote->status !== QuoteStatus::Issued || $quote->expires_at->isPast() || $booking->status !== BookingStatus::RescheduleRequested) {
            throw DomainRuleException::because('OFFER_EXPIRED', __('This proposed time is no longer available.'));
        }

        $previousProvider = $booking->assignedProvider;

        try {
            $moved = DB::transaction(function () use ($booking, $quote, $user) {
                $originalHolds = $booking->holds()->where('status', HoldStatus::Committed)->get();

                if ($quote->slot) {
                    $hold = $this->capacity->hold($quote->slot, $booking);

                    if (! $this->capacity->commit($hold)) {
                        throw DomainRuleException::because('SLOT_UNAVAILABLE', __('That time was just taken.'));
                    }
                }

                foreach ($originalHolds as $old) {
                    if ($old->availability_slot_id !== $quote->slot_id) {
                        $this->capacity->release($old);
                    }
                }

                $booking->acceptedQuote?->update(['status' => QuoteStatus::Superseded]);
                $quote->update(['status' => QuoteStatus::Accepted, 'accepted_at' => now()]);

                return $this->workflow->transition($booking, BookingStatus::Confirmed, $user, __('Your booking moved to the new time.'), [
                    'accepted_quote_id' => $quote->id,
                    'slot_id' => $quote->slot_id,
                    'assigned_provider_id' => $quote->provider_id,
                    'scheduled_start' => $quote->starts_at,
                    'scheduled_end' => $quote->ends_at,
                    // The provider acknowledged the old time; the new one needs a fresh acknowledgement.
                    'provider_acknowledged_at' => null,
                ]);
            });
        } catch (DomainRuleException $e) {
            if (! in_array($e->errorCode, ['SLOT_UNAVAILABLE', 'SEATS_UNAVAILABLE'], true)) {
                throw $e;
            }

            $seats = $e->errorCode === 'SEATS_UNAVAILABLE';

            $quote->update(['status' => QuoteStatus::Expired]);
            $this->workflow->transition($booking, BookingStatus::Confirmed, null, $seats
                ? __('The proposed departure no longer had enough seats when you accepted it. Your original departure is unchanged.')
                : __('The proposed time was taken before you accepted it. Your original appointment is unchanged.'));

            throw DomainRuleException::because($e->errorCode, $seats
                ? __('That departure no longer has enough seats for your group. Your original departure is still confirmed.')
                : __('That time was just taken. Your original appointment is still confirmed.'));
        }

        $this->notifyProviders($moved, $previousProvider);

        return $moved;
    }

    /**
     * Tell the provider about the new time, or hand over to a different provider: the previous one
     * hears it is cancelled for them and the new one gets the assignment notice.
     */
    private function notifyProviders(Booking $booking, ?Provider $previous): void
    {
        $booking->unsetRelation('assignedProvider');

        if ($previous !== null && $previous->id !== $booking->assigned_provider_id) {
            $this->notifier->providerUpdate($booking, 'cancelled', $previous);
            $this->notifier->providerAssignment($booking);

            return;
        }

        $this->notifier->providerUpdate($booking, 'rescheduled');
    }
}
