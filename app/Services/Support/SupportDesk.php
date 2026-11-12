<?php

namespace App\Services\Support;

use App\Enums\BookingStatus;
use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Staff-opened cases and requests recorded on a devotee's behalf (REQ AD06, PRD 02 support agent).
 * Support records requests; operators and finance still decide cancellations and refunds.
 */
class SupportDesk
{
    /**
     * Create a new service instance.
     */
    public function __construct(private BookingWorkflow $workflow) {}

    /**
     * Operating due time by priority (PRD 14 proposed service levels).
     */
    public function dueAt(string $priority): CarbonInterface
    {
        return match ($priority) {
            'urgent' => now()->addHours(2),
            'high' => now()->addHours(4),
            'low' => now()->addDays(3),
            default => now()->addDay(),
        };
    }

    /**
     * Open a case for a devotee who contacted the team (phone, email, walk-in).
     *
     * @param  array{category: string, priority: string, subject: string, body: string, source: string}  $data
     */
    public function open(array $data, User $staff, ?User $requester = null, ?Booking $booking = null): SupportCase
    {
        return DB::transaction(function () use ($data, $staff, $requester, $booking): SupportCase {
            $requester ??= $booking?->user;

            $case = SupportCase::create([
                'user_id' => $requester?->id,
                'name' => $requester?->name,
                'email' => $requester?->email,
                'category' => CaseCategory::from($data['category']),
                'subject' => $data['subject'],
                'booking_id' => $booking?->id,
                'status' => CaseStatus::InProgress,
                'priority' => $data['priority'],
                'source' => $data['source'],
                'assignee_id' => $staff->id,
                'due_at' => $this->dueAt($data['priority']),
                'contact_permission' => true,
            ]);

            $case->messages()->create([
                'author_id' => $staff->id,
                'author_type' => 'staff',
                'body' => $data['body'],
                'is_internal' => false,
            ]);

            AuditEvent::record('case.created', $case, null, [
                'source' => $case->source,
                'priority' => $case->priority,
                'booking_id' => $case->booking_id,
                'user_id' => $case->user_id,
            ], $staff);

            return $case;
        });
    }

    /**
     * Record a cancellation or reschedule request on the devotee's behalf. Opens or reuses a
     * linked case, adds a public booking event and moves the booking to the requested state
     * when the state machine allows it.
     *
     * @param  'cancellation'|'reschedule'  $kind
     * @return array{case: SupportCase, transitioned: bool}
     */
    public function recordRequest(Booking $booking, User $staff, string $kind, string $reason, ?SupportCase $case = null, ?int $expectedVersion = null, ?string $preferredTimes = null): array
    {
        return DB::transaction(function () use ($booking, $staff, $kind, $reason, $case, $expectedVersion, $preferredTimes): array {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($expectedVersion !== null && $booking->version !== $expectedVersion) {
                throw DomainRuleException::because('VERSION_CONFLICT', __('This booking changed while you were working. Reload to see the latest state.'));
            }

            if ($case !== null && $case->booking_id !== null && $case->booking_id !== $booking->id) {
                throw DomainRuleException::because('VALIDATION_FAILED', __('This case is linked to a different booking.'));
            }

            $target = $kind === 'cancellation' ? BookingStatus::CancellationRequested : BookingStatus::RescheduleRequested;
            $label = $kind === 'cancellation' ? __('Cancellation') : __('Reschedule');

            if ($booking->status->isTerminal()) {
                throw DomainRuleException::because('INVALID_TRANSITION', __('This booking is :status, so a :kind request cannot be recorded.', ['status' => strtolower($booking->status->label()), 'kind' => strtolower($label)]));
            }

            $case ??= SupportCase::query()
                ->where('booking_id', $booking->id)
                ->whereIn('status', [CaseStatus::Open, CaseStatus::InProgress, CaseStatus::AwaitingUser])
                ->latest()
                ->first();

            $nearTerm = $booking->scheduled_start !== null && $booking->scheduled_start->isBefore(now()->addHours(48));

            if ($case === null) {
                $case = $this->open([
                    'category' => CaseCategory::Booking->value,
                    'priority' => $nearTerm ? 'high' : 'normal',
                    'subject' => __(':kind request for :ref', ['kind' => $label, 'ref' => $booking->reference]),
                    'body' => $this->requestMessage($kind, $reason, $preferredTimes),
                    'source' => 'staff',
                ], $staff, $booking->user, $booking);
            } else {
                $case->forceFill([
                    'booking_id' => $booking->id,
                    'status' => in_array($case->status, [CaseStatus::Resolved, CaseStatus::Closed], true) ? CaseStatus::InProgress : $case->status,
                    'assignee_id' => $case->assignee_id ?? $staff->id,
                    'resolved_at' => null,
                ])->save();

                $case->messages()->create([
                    'author_id' => $staff->id,
                    'author_type' => 'staff',
                    'body' => $this->requestMessage($kind, $reason, $preferredTimes),
                    'is_internal' => false,
                ]);
            }

            $message = $kind === 'cancellation'
                ? __('Our support team recorded your cancellation request (case :case). An operator will confirm the outcome and any refund.', ['case' => $case->reference])
                : __('Our support team recorded your reschedule request (case :case). An operator will confirm a new time.', ['case' => $case->reference]);

            $transitioned = $booking->status !== $target && $booking->status->canTransitionTo($target);

            if ($transitioned) {
                $this->workflow->transition($booking, $target, $staff, $message, [], $booking->version);
            } else {
                $this->workflow->log($booking, null, null, $staff, $message, 'public', 'request');
            }

            AuditEvent::record('case.on_behalf_request', $case, $reason, [
                'kind' => $kind,
                'booking' => $booking->reference,
                'transitioned' => $transitioned,
                'booking_status' => $booking->fresh()?->status->value,
            ], $staff);

            return ['case' => $case, 'transitioned' => $transitioned];
        });
    }

    /**
     * Public case message describing the recorded request.
     */
    private function requestMessage(string $kind, string $reason, ?string $preferredTimes): string
    {
        $lead = $kind === 'cancellation'
            ? __('Cancellation requested on your behalf by our support team.')
            : __('Reschedule requested on your behalf by our support team.');

        return trim($lead."\n".__('Reason: :reason', ['reason' => $reason]).($preferredTimes ? "\n".__('Preferred times: :times', ['times' => $preferredTimes]) : ''));
    }
}
