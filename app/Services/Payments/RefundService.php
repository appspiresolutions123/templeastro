<?php

namespace App\Services\Payments;

use App\Enums\Permission;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Refund;
use App\Models\User;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Notifications\Notifier;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Maker/checker refunds that never exceed the captured balance (F05, AC 07).
 */
class RefundService
{
    /**
     * Create a new service instance.
     */
    public function __construct(private PaymentGateway $gateway, private BookingWorkflow $workflow, private Notifier $notifier) {}

    /**
     * Open a refund request against the captured payment.
     *
     * @param  array<string, mixed>  $policySnapshot
     */
    public function request(Booking $booking, int $amountMinor, string $reason, ?User $requester, ?string $detail = null, array $policySnapshot = []): Refund
    {
        return DB::transaction(function () use ($booking, $amountMinor, $reason, $requester, $detail, $policySnapshot) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $payment = $booking->capturedPayment();

            if ($payment === null) {
                throw DomainRuleException::because('NO_CAPTURE', __('There is no captured payment to refund.'));
            }

            if ($amountMinor <= 0 || $amountMinor > $booking->refundableBalance()) {
                throw DomainRuleException::because('REFUND_EXCEEDS_BALANCE', __('Refund amount exceeds the remaining refundable balance.'));
            }

            $refund = $booking->refunds()->create([
                'payment_attempt_id' => $payment->id,
                'amount_minor' => $amountMinor,
                'currency' => $payment->currency,
                'reason' => $reason,
                'reason_detail' => $detail,
                'status' => RefundStatus::Requested,
                'policy_snapshot' => $policySnapshot ?: null,
                'requested_by' => $requester?->id,
                'idempotency_key' => (string) Str::ulid(),
            ]);

            AuditEvent::record('refund.requested', $refund, $reason, ['amount_minor' => $amountMinor, 'booking' => $booking->reference], $requester);
            $this->workflow->log($booking, null, null, $requester, __('Refund :ref requested for review.', ['ref' => $refund->reference]), 'public', 'refund');

            return $refund;
        });
    }

    /**
     * Approve (checker) and send to the gateway.
     */
    public function approve(Refund $refund, User $approver, ?string $note = null): Refund
    {
        if (! $approver->hasPermission(Permission::ApproveRefunds)) {
            throw DomainRuleException::because('FORBIDDEN', __('You are not allowed to approve refunds.'));
        }

        if ($refund->requested_by !== null && $refund->requested_by === $approver->id) {
            throw DomainRuleException::because('SELF_APPROVAL', __('The person who requested a refund cannot approve it.'));
        }

        if ($refund->status !== RefundStatus::Requested) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Only requested refunds can be approved.'));
        }

        if ($this->exceedsApprovalLimit($refund->amount_minor) && ! $approver->hasRole(Role::SuperAdmin)) {
            AuditEvent::record('refund.over_limit_blocked', $refund, null, ['amount_minor' => $refund->amount_minor, 'limit_minor' => $this->approvalLimitMinor()], $approver);

            throw DomainRuleException::because('OVER_LIMIT', __('This refund is above the delegated approval limit of :limit. A super admin must approve it.', ['limit' => Money::format($this->approvalLimitMinor())]));
        }

        $refund->update([
            'status' => RefundStatus::Approved,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'decision_note' => $note,
        ]);

        AuditEvent::record('refund.approved', $refund, $note, ['amount_minor' => $refund->amount_minor], $approver);

        return $this->process($refund);
    }

    /**
     * Largest refund (in minor units) a finance approver may approve without a super admin.
     */
    public function approvalLimitMinor(): int
    {
        return (int) config('temple.refunds.approval_limit_minor', 2500000);
    }

    /**
     * Whether an amount is above the delegated finance approval limit.
     */
    public function exceedsApprovalLimit(int $amountMinor): bool
    {
        return $amountMinor > $this->approvalLimitMinor();
    }

    /**
     * Reject a requested refund.
     */
    public function reject(Refund $refund, User $approver, string $note): Refund
    {
        if (! $approver->hasPermission(Permission::ApproveRefunds) || $refund->status !== RefundStatus::Requested) {
            throw DomainRuleException::because('FORBIDDEN', __('This refund cannot be rejected.'));
        }

        $refund->update(['status' => RefundStatus::Rejected, 'approved_by' => $approver->id, 'decision_note' => $note]);
        AuditEvent::record('refund.rejected', $refund, $note, [], $approver);

        return $refund;
    }

    /**
     * Send (or retry) the refund with its original idempotency key.
     */
    public function process(Refund $refund): Refund
    {
        if (! in_array($refund->status, [RefundStatus::Approved, RefundStatus::Failed], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Only approved or failed refunds can be processed.'));
        }

        $refund->update(['status' => RefundStatus::Processing, 'attempts' => $refund->attempts + 1]);

        try {
            $gatewayId = $this->gateway->refund($refund);
            $refund->update([
                'status' => RefundStatus::Succeeded,
                'gateway_refund_id' => $gatewayId,
                'processed_at' => now(),
                'failure_reason' => null,
            ]);
            $this->workflow->log($refund->booking, null, null, null, __('Refund :ref of :amount sent to your original payment method.', ['ref' => $refund->reference, 'amount' => $refund->toSummary()['amount']]), 'public', 'refund');
        } catch (Throwable $e) {
            $refund->update(['status' => RefundStatus::Failed, 'failure_reason' => mb_substr($e->getMessage(), 0, 250)]);

            return $refund->refresh();
        }

        $this->notifier->bookingNotice($refund->booking, 'refund_sent');

        return $refund->refresh();
    }
}
