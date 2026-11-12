<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\QuoteStatus;
use App\Enums\ServiceDomain;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\GuardsBookingVersion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Bookings\AddBookingNoteRequest;
use App\Http\Requests\Admin\Operations\Bookings\AssignBookingRequest;
use App\Http\Requests\Admin\Operations\Bookings\BookingActionRequest;
use App\Http\Requests\Admin\Operations\Bookings\CompleteBookingRequest;
use App\Http\Requests\Admin\Operations\Bookings\IssueOfferRequest;
use App\Http\Requests\Admin\Operations\Bookings\ProposeRescheduleRequest;
use App\Http\Requests\Admin\Operations\Bookings\ProviderCancelRequest;
use App\Http\Requests\Admin\Operations\Bookings\RecordNoShowRequest;
use App\Http\Requests\Admin\Operations\Bookings\RecordProviderAcceptanceRequest;
use App\Http\Requests\Admin\Operations\Bookings\RecordProviderAcknowledgementRequest;
use App\Http\Requests\Admin\Operations\Bookings\RejectBookingRequest;
use App\Http\Requests\Admin\Operations\Bookings\RequestClarificationRequest;
use App\Http\Requests\Admin\Operations\Bookings\RequestRefundRequest;
use App\Http\Requests\Admin\Operations\Bookings\ResendNotificationRequest;
use App\Http\Requests\Admin\Operations\Bookings\ResolvePaidBookingRequest;
use App\Http\Requests\Admin\Operations\Bookings\RevealIntakeRequest;
use App\Http\Requests\Admin\Operations\Bookings\SetMeetingRequest;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Bookings\CancellationService;
use App\Services\Bookings\CapacityService;
use App\Services\Bookings\QuoteService;
use App\Services\Bookings\RescheduleService;
use App\Services\Notifications\Notifier;
use App\Services\Payments\RefundService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Operator actions on a booking (AD S04, REQ AD02/AD04). Every action is version-checked
 * and goes through the booking domain services.
 */
class BookingActionController extends Controller
{
    use FlashesToasts, GuardsBookingVersion;

    /**
     * Minutes an intake reveal stays valid for one booking.
     */
    public const REVEAL_MINUTES = 30;

    /**
     * Create a new controller instance.
     */
    public function __construct(private BookingWorkflow $workflow, private Notifier $notifier) {}

    /**
     * Assign the booking to the current user or another operator.
     */
    public function assign(AssignBookingRequest $request, Booking $booking): RedirectResponse
    {
        $this->ensureOpen($booking);
        $operator = $request->operator();
        $previous = $booking->operator?->name;

        $this->updateBookingVersioned($booking, $request->expectedVersion(), ['operator_id' => $operator->id]);

        $this->workflow->note($booking, $request->user(), $previous
            ? "Reassigned from {$previous} to {$operator->name}."
            : "Assigned to {$operator->name}.");
        AuditEvent::record('booking.assigned', $booking, null, ['operator_id' => $operator->id], $request->user());

        return $this->backWithToast($operator->is($request->user()) ? 'Assigned to you.' : "Assigned to {$operator->name}.");
    }

    /**
     * Submitted → under review.
     */
    public function startReview(BookingActionRequest $request, Booking $booking): RedirectResponse
    {
        $this->workflow->transition($booking, BookingStatus::UnderReview, $request->user(), __('Our team started reviewing your request.'), [
            'operator_id' => $booking->operator_id ?? $request->user()->id,
        ], $request->expectedVersion());

        return $this->backWithToast('Review started.');
    }

    /**
     * Ask the devotee for missing details.
     */
    public function requestClarification(RequestClarificationRequest $request, Booking $booking): RedirectResponse
    {
        $message = (string) $request->string('message');

        DB::transaction(function () use ($request, $booking, $message): void {
            $version = $this->ensureUnderReview($booking, $request);

            $this->workflow->transition($booking, BookingStatus::AwaitingClarification, $request->user(), __('We need a few more details: :message', ['message' => $message]), [
                'clarification_request' => $message,
            ], $version);
        });

        $this->notifier->bookingNotice($booking, 'clarification_requested');

        return $this->backWithToast('Clarification requested from the devotee.');
    }

    /**
     * Issue an exact, expiring offer (REQ AD02, PAY01).
     */
    public function issueOffer(IssueOfferRequest $request, Booking $booking, QuoteService $quotes): RedirectResponse
    {
        if (! in_array($booking->status, [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification, BookingStatus::OfferIssued], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('An offer cannot be issued for a booking that is :status.', ['status' => strtolower($booking->status->label())]));
        }

        $quote = DB::transaction(function () use ($request, $booking, $quotes) {
            $version = $this->ensureUnderReview($booking, $request);
            $this->ensureBookingVersion($booking, $version);

            if ($booking->operator_id === null) {
                $this->updateBookingVersioned($booking, $version, ['operator_id' => $request->user()->id]);
            }

            return $quotes->issue($booking->refresh(), $request->quoteData(), $request->user());
        });

        return $this->backWithToast("Offer v{$quote->version} for ".Money::format($quote->total_minor).' sent to the devotee.');
    }

    /**
     * Close the request with a reason and alternatives.
     */
    public function reject(RejectBookingRequest $request, Booking $booking): RedirectResponse
    {
        $message = trim(__('We could not offer this service for your request: :reason', ['reason' => $request->string('reason')])
            .($request->filled('alternatives') ? ' '.__('Alternatives: :alternatives', ['alternatives' => $request->string('alternatives')]) : '')
            .' '.__('You have not been charged.'));

        DB::transaction(function () use ($request, $booking, $message): void {
            $this->workflow->transition($booking, BookingStatus::Rejected, $request->user(), $message, [], $request->expectedVersion());
            $booking->quotes()->where('status', QuoteStatus::Issued)->update(['status' => QuoteStatus::Superseded]);
        });

        $this->notifier->bookingNotice($booking, 'request_rejected');

        return $this->backWithToast('Request closed and the devotee was notified.');
    }

    /**
     * Add or change the meeting link and joining instructions.
     */
    public function setMeeting(SetMeetingRequest $request, Booking $booking): RedirectResponse
    {
        if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::InProgress], true) || ! in_array($booking->mode, ['online', 'phone'], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Meeting details can only be added to confirmed online or phone bookings.'));
        }

        $this->updateBookingVersioned($booking, $request->expectedVersion(), [
            'meeting_url' => $request->input('meeting_url') ?: null,
            'meeting_instructions' => $request->input('meeting_instructions') ?: null,
        ]);

        $this->workflow->log($booking, null, null, $request->user(), __('Meeting details added. Open your booking to see how to join.'), 'public', 'meeting');
        AuditEvent::record('booking.meeting_set', $booking, null, ['has_url' => $request->filled('meeting_url')], $request->user());

        return $this->backWithToast('Meeting details saved.');
    }

    /**
     * Confirmed → in progress.
     */
    public function start(BookingActionRequest $request, Booking $booking): RedirectResponse
    {
        $this->workflow->transition($booking, BookingStatus::InProgress, $request->user(), __('Your service has started.'), [], $request->expectedVersion());

        return $this->backWithToast('Marked in progress.');
    }

    /**
     * Record completion with an evidence method. Never automatic (REQ AD04).
     */
    public function complete(CompleteBookingRequest $request, Booking $booking): RedirectResponse
    {
        $method = (string) $request->input('evidence_method');
        $note = (string) $request->string('note');

        if ($booking->scheduled_start === null || $booking->scheduled_start->isFuture()) {
            throw DomainRuleException::because('NOT_STARTED', __('A booking can be marked completed only after its appointment time has started.'));
        }

        DB::transaction(function () use ($request, $booking, $method, $note): void {
            $this->workflow->transition($booking, BookingStatus::Completed, $request->user(), __('Your service was marked completed. If anything was not right, open a support case from this booking.'), [
                'completed_at' => now(),
                'completion_evidence' => [
                    'method' => $method,
                    'note' => $note,
                    'recorded_by' => $request->user()->id,
                    'recorded_at' => now()->toIso8601String(),
                ],
            ], $request->expectedVersion());

            $this->workflow->note($booking, $request->user(), 'Completion evidence ('.CompleteBookingRequest::EVIDENCE_METHODS[$method].'): '.$note);
            AuditEvent::record('booking.completed', $booking, $note, ['evidence_method' => $method], $request->user());
        });

        $this->notifier->bookingNotice($booking, 'booking_completed');

        return $this->backWithToast('Booking marked completed.');
    }

    /**
     * Unmask sensitive intake for a stated purpose; the purpose is audited (REQ N11).
     */
    public function revealIntake(RevealIntakeRequest $request, Booking $booking): RedirectResponse
    {
        abort_if($booking->status === BookingStatus::Draft, 404);

        $request->session()->put(self::revealKey($booking), [
            'purpose' => (string) $request->input('purpose'),
            'label' => $request->purposeLabel(),
            'expires_at' => now()->addMinutes(self::REVEAL_MINUTES)->getTimestamp(),
        ]);

        AuditEvent::record('booking.intake_viewed', $booking, $request->purposeLabel(), ['purpose' => $request->input('purpose')], $request->user());

        return $this->backWithToast('Sensitive details shown for '.self::REVEAL_MINUTES.' minutes. Your purpose was recorded.', 'info');
    }

    /**
     * Session key holding an intake reveal for a booking.
     */
    public static function revealKey(Booking $booking): string
    {
        return 'booking_reveal.'.$booking->getKey();
    }

    /**
     * Record that a linked provider accepted the request (before the offer, REQ AD02).
     */
    public function recordProviderAcceptance(RecordProviderAcceptanceRequest $request, Booking $booking): RedirectResponse
    {
        if (! in_array($booking->status, [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification, BookingStatus::OfferIssued], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Provider acceptance is recorded while the request is being reviewed, before the offer is accepted.'));
        }

        $provider = Provider::findOrFail($request->integer('provider_id'));

        if (! $booking->service->providers()->whereKey($provider->id)->exists()) {
            throw ValidationException::withMessages(['provider_id' => __('This provider is not linked to the service.')]);
        }

        $channel = (string) $request->input('channel');
        $note = trim((string) $request->input('note'));

        DB::transaction(function () use ($request, $booking, $provider, $channel, $note): void {
            $this->updateBookingVersioned($booking, $request->expectedVersion(), [
                'provider_accepted_at' => now(),
                'provider_accepted_recorded_by' => $request->user()->id,
            ]);

            $event = $this->workflow->log($booking, null, null, $request->user(), trim("Provider {$provider->name} accepted the request (".RecordProviderAcceptanceRequest::CHANNELS[$channel].'). '.$note), 'internal', 'provider_accepted');
            $event->update(['meta' => ['provider_id' => $provider->id, 'channel' => $channel]]);

            AuditEvent::record('booking.provider_accepted', $booking, $note ?: null, ['provider_id' => $provider->id, 'channel' => $channel], $request->user());
        });

        return $this->backWithToast("Acceptance by {$provider->name} recorded. You can issue the offer.");
    }

    /**
     * Record that the assigned provider acknowledged the confirmed appointment (REQ AD04).
     */
    public function recordProviderAcknowledgement(RecordProviderAcknowledgementRequest $request, Booking $booking): RedirectResponse
    {
        if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Provider acknowledgement is recorded after the booking is confirmed.'));
        }

        if ($booking->assigned_provider_id === null) {
            throw DomainRuleException::because('PROVIDER_REQUIRED', __('Assign a provider before recording an acknowledgement.'));
        }

        $channel = (string) $request->input('channel');
        $note = trim((string) $request->input('note'));
        $provider = $booking->assignedProvider;

        DB::transaction(function () use ($request, $booking, $provider, $channel, $note): void {
            $this->updateBookingVersioned($booking, $request->expectedVersion(), ['provider_acknowledged_at' => now()]);

            $event = $this->workflow->log($booking, null, null, $request->user(), trim("Provider {$provider?->name} acknowledged the appointment (".RecordProviderAcceptanceRequest::CHANNELS[$channel].'). '.$note), 'internal', 'provider_acknowledged');
            $event->update(['meta' => ['provider_id' => $booking->assigned_provider_id, 'channel' => $channel]]);

            AuditEvent::record('booking.provider_acknowledged', $booking, $note ?: null, ['provider_id' => $booking->assigned_provider_id, 'channel' => $channel], $request->user());
        });

        return $this->backWithToast('Provider acknowledgement recorded.');
    }

    /**
     * Record a user or provider no-show; opens an exception instead of completing.
     */
    public function recordNoShow(RecordNoShowRequest $request, Booking $booking): RedirectResponse
    {
        $byProvider = $request->input('party') === 'provider';

        DB::transaction(function () use ($request, $booking, $byProvider): void {
            $byProvider
                ? $this->workflow->transition($booking, BookingStatus::FulfilmentException, $request->user(), __('The provider could not attend. Our team is arranging an alternative or a refund under the accepted policy.'), [
                    'exception_reason' => 'provider_no_show',
                ], $request->expectedVersion())
                : $this->workflow->transition($booking, BookingStatus::NoShow, $request->user(), __('We recorded that the appointment could not go ahead because nobody was available to attend. Contact support if this is not right.'), [
                    'exception_reason' => 'user_no_show',
                ], $request->expectedVersion());

            $this->workflow->note($booking, $request->user(), ($byProvider ? 'Provider no-show: ' : 'User no-show: ').$request->string('note'));
        });

        return $this->backWithToast($byProvider ? 'Provider no-show recorded as a fulfilment exception.' : 'User no-show recorded.', 'warning');
    }

    /**
     * Provider cannot attend: cancel and request a full refund (F06, AC 10).
     */
    public function providerCancel(ProviderCancelRequest $request, Booking $booking, CancellationService $cancellations): RedirectResponse
    {
        $this->ensureBookingVersion($booking, $request->expectedVersion());

        $booking = $cancellations->cancelByProvider($booking, $request->user(), (string) $request->string('reason'));

        return $this->backWithToast($booking->refunds()->exists()
            ? 'Booking cancelled. A full refund was requested for finance approval.'
            : 'Booking cancelled.');
    }

    /**
     * Propose a replacement time at the accepted price (F06).
     */
    public function proposeReschedule(ProposeRescheduleRequest $request, Booking $booking, RescheduleService $reschedules): RedirectResponse
    {
        $this->ensureBookingVersion($booking, $request->expectedVersion());

        if ($booking->accepted_quote_id === null) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('This booking has no accepted offer to reschedule.'));
        }

        if ($booking->domain === ServiceDomain::Pilgrimage) {
            throw DomainRuleException::because('TRIP_DEPARTURE_REQUIRED', __('Trips move between departures. Propose a new departure from the trips queue.'));
        }

        $reschedules->propose(
            $booking,
            $request->user(),
            $request->filled('slot_id') ? $request->integer('slot_id') : null,
            $request->manualStart(),
            $request->input('notes'),
        );

        return $this->backWithToast('New time proposed. The original appointment stays reserved until the devotee accepts.');
    }

    /**
     * Resolve "paid needs resolution": rebook with consent, or cancel and refund (F04, AC 05).
     */
    public function resolve(ResolvePaidBookingRequest $request, Booking $booking, CapacityService $capacity, RefundService $refunds): RedirectResponse
    {
        if ($booking->status !== BookingStatus::PaidNeedsResolution) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('This booking does not need payment resolution.'));
        }

        $reason = (string) $request->string('reason');

        if ($request->isRebook()) {
            DB::transaction(function () use ($request, $booking, $capacity, $reason): void {
                $this->ensureBookingVersion($booking, $request->expectedVersion());

                $slot = $request->filled('slot_id') ? AvailabilitySlot::findOrFail($request->integer('slot_id')) : null;

                if ($slot !== null && ! $capacity->commit($capacity->hold($slot, $booking))) {
                    throw DomainRuleException::because('SLOT_UNAVAILABLE', __('That time was just taken. Choose another slot.'));
                }

                $start = $slot?->starts_at ?? $request->manualStartUtc();

                $this->workflow->transition($booking, BookingStatus::Confirmed, $request->user(), __('Your booking is confirmed for the new time you agreed with our team.'), [
                    'scheduled_start' => $start,
                    'scheduled_end' => $slot?->ends_at ?? $start->copy()->addMinutes($booking->service->duration_minutes),
                    'slot_id' => $slot?->id,
                    'assigned_provider_id' => $slot?->provider_id ?? $booking->assigned_provider_id,
                    'confirmed_at' => now(),
                ], $request->expectedVersion());

                $this->workflow->note($booking, $request->user(), 'Rebooked with devotee consent: '.$reason);
            });

            $this->notifier->bookingNotice($booking, 'booking_confirmed');

            return $this->backWithToast('Booking rebooked and confirmed.');
        }

        DB::transaction(function () use ($request, $booking, $refunds, $reason): void {
            $this->workflow->transition($booking, BookingStatus::Cancelled, $request->user(), __('We could not keep your appointment time, so this booking is cancelled and a full refund has been requested.'), [
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
                'cancelled_by' => 'operations',
            ], $request->expectedVersion());

            $booking->holds()->whereIn('status', [HoldStatus::Active, HoldStatus::Committed])->update(['status' => HoldStatus::Released]);

            if ($booking->refundableBalance() > 0) {
                $refunds->request($booking, $booking->refundableBalance(), 'paid_needs_resolution', $request->user(), $reason);
            }
        });

        $this->notifier->bookingNotice($booking, 'booking_cancelled');

        return $this->backWithToast('Booking cancelled. A full refund was requested for finance approval.');
    }

    /**
     * Request a (partial) refund. Finance approves separately (maker/checker, AC 07).
     */
    public function requestRefund(RequestRefundRequest $request, Booking $booking, RefundService $refunds): RedirectResponse
    {
        $this->ensureBookingVersion($booking, $request->expectedVersion());

        $refund = $refunds->request(
            $booking,
            $request->minorUnits('amount'),
            (string) $request->input('reason'),
            $request->user(),
            (string) $request->string('detail'),
        );

        return $this->backWithToast("Refund {$refund->reference} for ".Money::format($refund->amount_minor).' requested. A finance approver must approve it.');
    }

    /**
     * Internal note on the timeline (never shown to the devotee).
     */
    public function addNote(AddBookingNoteRequest $request, Booking $booking): RedirectResponse
    {
        $this->workflow->note($booking, $request->user(), (string) $request->string('body'));

        return $this->backWithToast('Internal note added.');
    }

    /**
     * Resend a service notice. Delivery failure is recorded, never changes booking state (AC 12).
     */
    public function resendNotification(ResendNotificationRequest $request, Booking $booking): RedirectResponse
    {
        $template = (string) $request->input('template');
        $log = $this->notifier->bookingNotice($booking, $template)?->refresh();

        AuditEvent::record('notification.resent', $booking, null, ['template' => $template, 'status' => $log?->status], $request->user());

        return match ($log?->status) {
            null, 'failed' => $this->backWithToast('Delivery failed. The attempt is recorded in the notification log.', 'error'),
            'sent' => $this->backWithToast('Notification sent.'),
            default => $this->backWithToast('Notification queued. Delivery is retried automatically and failures appear on the dashboard.', 'info'),
        };
    }

    /**
     * Move a submitted request into review first, returning the version to use next.
     */
    private function ensureUnderReview(Booking $booking, BookingActionRequest $request): int
    {
        $version = $request->expectedVersion();

        if ($booking->status === BookingStatus::Submitted) {
            $this->workflow->transition($booking, BookingStatus::UnderReview, $request->user(), __('Our team started reviewing your request.'), [
                'operator_id' => $booking->operator_id ?? $request->user()->id,
            ], $version);

            return $version + 1;
        }

        return $version;
    }

    /**
     * Reject actions on closed bookings.
     */
    private function ensureOpen(Booking $booking): void
    {
        if ($booking->status->isTerminal()) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('This booking is closed.'));
        }
    }
}
