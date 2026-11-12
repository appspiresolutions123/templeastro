<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Payments\ExportFinanceRecordsRequest;
use App\Http\Requests\Admin\Operations\Payments\MarkPaymentReconciledRequest;
use App\Models\AuditEvent;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gateway ledger, exceptions and reconciliation (AD S15). Amounts are read-only.
 */
class PaymentController extends Controller
{
    use FlashesToasts, PaginatesLists, StreamsCsv;

    /**
     * Column sorts offered by the ledger (`key` ascending, `-key` descending).
     *
     * @var array<string, string>
     */
    private const SORTS = ['created' => 'created_at', 'amount' => 'amount_minor', 'status' => 'status', 'captured' => 'captured_at'];

    /**
     * Payload keys safe to show in the event summary (never card or UPI credentials).
     */
    private const SAFE_PAYLOAD_KEYS = ['order_id', 'payment_id', 'method', 'reason', 'status', 'amount', 'currency'];

    /**
     * Ledger list with filters, totals and an exceptions tab.
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $ledger = $this->filtered($filters);

        $totals = [
            'captured_minor' => (int) (clone $ledger)->where('status', PaymentStatus::Captured)->sum('amount_minor'),
            'refunded_minor' => (int) Refund::query()
                ->where('status', RefundStatus::Succeeded)
                ->whereIn('payment_attempt_id', (clone $ledger)->select('id'))
                ->sum('amount_minor'),
        ];
        $totals['net_minor'] = $totals['captured_minor'] - $totals['refunded_minor'];
        $totals = array_merge($totals, [
            'captured' => Money::format($totals['captured_minor']),
            'refunded' => Money::format($totals['refunded_minor']),
            'net' => Money::format($totals['net_minor']),
        ]);

        $query = $filters['tab'] === 'exceptions' ? $this->exceptions() : $ledger;

        if (! $this->applySort($query, $filters['sort'], self::SORTS)) {
            $query->latest();
        }

        $payments = $query
            ->with(['booking:id,reference,status,user_id', 'booking.user:id,name'])
            ->withCount(['refunds', 'events'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (PaymentAttempt $attempt) => $this->row($attempt));

        return Inertia::render('admin/payments/Index', [
            'filters' => $filters,
            'payments' => $payments,
            'totals' => $totals,
            'exceptionCount' => $this->exceptions()->count(),
            'unreconciledCount' => PaymentAttempt::query()->where('status', PaymentStatus::Captured)->whereNull('reconciled_at')->count(),
            'statusOptions' => collect(PaymentStatus::cases())->map(fn (PaymentStatus $s) => ['value' => $s->value, 'label' => $s->label()])->all(),
            'gatewayOptions' => $this->gateways()->map(fn (string $g) => ['value' => $g, 'label' => ucfirst($g)])->all(),
            'canViewBookings' => $request->user()->hasPermission(Permission::ViewBookings),
            'canReconcile' => $this->canMarkReconciled($request->user()),
        ]);
    }

    /**
     * Streamed CSV of the filtered ledger. Safe columns only: no names, emails or phone numbers.
     */
    public function export(ExportFinanceRecordsRequest $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->filtered($filters);

        AuditEvent::record('payments.exported', null, $request->validated('purpose'), [
            'filters' => array_filter(collect($filters)->except(['tab', 'sort'])->all()),
            'rows' => (clone $query)->count(),
        ], $request->user());

        return $this->streamCsv('payments-'.now()->format('Ymd-His').'.csv', [
            'reference', 'booking_reference', 'amount', 'currency', 'status', 'method', 'gateway',
            'gateway_order_id', 'gateway_payment_id', 'captured_at', 'reconciled', 'reconciled_at', 'settlement_reference',
        ], function (callable $write) use ($query): void {
            $query->with('booking:id,reference')->orderBy('created_at')->orderBy('id')->chunk(500, function ($attempts) use ($write): void {
                foreach ($attempts as $attempt) {
                    $write([
                        $attempt->id,
                        $attempt->booking?->reference,
                        number_format($attempt->amount_minor / 100, 2, '.', ''),
                        $attempt->currency,
                        $attempt->status->value,
                        $attempt->method,
                        $attempt->gateway,
                        $attempt->gateway_order_id,
                        $attempt->gateway_payment_id,
                        $attempt->captured_at?->toIso8601String(),
                        $attempt->reconciled_at !== null ? 'yes' : 'no',
                        $attempt->reconciled_at?->toIso8601String(),
                        $attempt->settlement_reference,
                    ]);
                }
            });
        });
    }

    /**
     * Mark a captured payment as matched to a gateway settlement.
     */
    public function markReconciled(MarkPaymentReconciledRequest $request, PaymentAttempt $payment): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($this->canMarkReconciled($actor), 403);

        if ($payment->status !== PaymentStatus::Captured) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Only captured payments can be marked as reconciled.'));
        }

        if ($payment->reconciled_at !== null) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('This payment was already reconciled on :date.', ['date' => $payment->reconciled_at->timezone('Asia/Kolkata')->format('j M Y')]));
        }

        $payment->forceFill([
            'reconciled_at' => now(),
            'reconciled_by' => $actor->id,
            'settlement_reference' => $request->validated('settlement_reference'),
            'reconciliation_note' => $request->validated('note'),
        ])->save();

        AuditEvent::record('payment.marked_reconciled', $payment, $request->validated('note'), [
            'settlement_reference' => $payment->settlement_reference,
            'amount_minor' => $payment->amount_minor,
            'booking_id' => $payment->booking_id,
        ], $actor);

        return $this->backWithToast(__('Payment marked as reconciled against settlement :ref.', ['ref' => $payment->settlement_reference]));
    }

    /**
     * Attempt detail with gateway events and refunds.
     */
    public function show(Request $request, PaymentAttempt $payment): Response
    {
        $payment->load(['booking.service', 'booking.user', 'quote', 'hold.slot', 'events' => fn ($q) => $q->orderBy('id'), 'refunds.requester', 'reconciler:id,name']);
        $booking = $payment->booking;

        return Inertia::render('admin/payments/Show', [
            'payment' => array_merge($payment->toSummary(), [
                'currency' => $payment->currency,
                'idempotency_key' => $payment->idempotency_key,
                'expires_at' => $payment->expires_at?->toIso8601String(),
                'is_final' => $payment->status->isFinal(),
                'exception' => $this->exceptionReason($payment),
                'reconciled_by' => $payment->reconciler?->name,
                'reconciliation_note' => $payment->reconciliation_note,
            ]),
            'booking' => $booking ? [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'status' => $booking->status->value,
                'status_label' => $booking->status->label(),
                'tone' => $booking->status->tone(),
                'service' => $booking->service?->title,
                'customer' => $booking->user?->name,
                'refundable_balance' => Money::format($booking->refundableBalance()),
            ] : null,
            'quote' => $payment->quote ? [
                'id' => $payment->quote->id,
                'version' => $payment->quote->version,
                'status' => $payment->quote->status->value,
                'total' => Money::format($payment->quote->total_minor, $payment->quote->currency),
            ] : null,
            'hold' => $payment->hold ? [
                'status' => $payment->hold->status->value,
                'expires_at' => $payment->hold->expires_at?->toIso8601String(),
                'slot_starts_at' => $payment->hold->slot?->starts_at?->toIso8601String(),
            ] : null,
            'events' => $payment->events->map(fn (PaymentEvent $event) => [
                'id' => $event->id,
                'event_id' => $event->event_id,
                'type' => $event->type,
                'signature_valid' => $event->signature_valid,
                'outcome' => $event->outcome,
                'processed_at' => $event->processed_at?->toIso8601String(),
                'created_at' => $event->created_at?->toIso8601String(),
                'payload' => collect($event->payload ?? [])->only(self::SAFE_PAYLOAD_KEYS)->map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v))->all(),
            ])->values(),
            'refunds' => $payment->refunds->map(fn (Refund $refund) => array_merge($refund->toSummary(), [
                'requester' => $refund->requester?->name,
            ]))->values(),
            'canViewBookings' => $request->user()->hasPermission(Permission::ViewBookings),
            'canReconcile' => $this->canMarkReconciled($request->user()),
        ]);
    }

    /**
     * Ask the gateway for the latest status and apply it.
     */
    public function reconcile(Request $request, PaymentAttempt $payment, PaymentService $payments): RedirectResponse
    {
        if ($payment->status->isFinal()) {
            return $this->backWithToast(__('This payment is already :status; nothing to reconcile.', ['status' => strtolower($payment->status->label())]), 'info');
        }

        $before = $payment->status;
        $payment = $payments->reconcile($payment);

        AuditEvent::record('payment.reconciled', $payment, null, ['from' => $before->value, 'to' => $payment->status->value], $request->user());

        return $this->backWithToast(__('Reconciled. Gateway status: :status.', ['status' => strtolower($payment->status->label())]), $payment->status === PaymentStatus::Failed ? 'warning' : 'success');
    }

    /**
     * Finance approvers and super admins may mark settlements reconciled.
     */
    private function canMarkReconciled(User $user): bool
    {
        return $user->hasPermission(Permission::ViewPayments)
            && ($user->hasRole(Role::FinanceApprover) || $user->hasRole(Role::SuperAdmin));
    }

    /**
     * Filters echoed from the query string.
     *
     * Every value is whitelisted; anything unexpected is dropped.
     *
     * @return array{tab: string, status: string, gateway: string, from: string, to: string, reconciled: string, q: string, sort: string}
     */
    private function filters(Request $request): array
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';

        return [
            'tab' => $text('tab') === 'exceptions' ? 'exceptions' : 'ledger',
            'status' => PaymentStatus::tryFrom($text('status')) ? $text('status') : '',
            'gateway' => $this->gateways()->contains($text('gateway')) ? $text('gateway') : '',
            'from' => $this->date($text('from')) ? $text('from') : '',
            'to' => $this->date($text('to')) ? $text('to') : '',
            'reconciled' => in_array($text('reconciled'), ['yes', 'no'], true) ? $text('reconciled') : '',
            'q' => mb_substr($text('q'), 0, 80),
            'sort' => $this->sortValue($request, array_keys(self::SORTS)),
        ];
    }

    /**
     * Gateways that appear in the ledger.
     *
     * @return Collection<int, string>
     */
    private function gateways(): Collection
    {
        return once(fn () => PaymentAttempt::query()->distinct()->orderBy('gateway')->pluck('gateway'));
    }

    /**
     * Ledger query with filters applied.
     *
     * @param  array{tab: string, status: string, gateway: string, from: string, to: string, reconciled: string, q: string, sort: string}  $filters
     * @return Builder<PaymentAttempt>
     */
    private function filtered(array $filters): Builder
    {
        return PaymentAttempt::query()
            ->when(PaymentStatus::tryFrom($filters['status']), fn (Builder $q, PaymentStatus $s) => $q->where('status', $s))
            ->when($filters['gateway'] !== '', fn (Builder $q) => $q->where('gateway', $filters['gateway']))
            ->when($this->date($filters['from']), fn (Builder $q, Carbon $d) => $q->where('created_at', '>=', $d->startOfDay()->utc()))
            ->when($this->date($filters['to']), fn (Builder $q, Carbon $d) => $q->where('created_at', '<=', $d->endOfDay()->utc()))
            ->when($filters['reconciled'] === 'yes', fn (Builder $q) => $q->whereNotNull('reconciled_at'))
            ->when($filters['reconciled'] === 'no', fn (Builder $q) => $q->where('status', PaymentStatus::Captured)->whereNull('reconciled_at'))
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('gateway_order_id', $filters['q'])
                ->orWhere('gateway_payment_id', $filters['q'])
                ->orWhereHas('booking', fn (Builder $b) => $b->where('reference', strtoupper($filters['q'])))));
    }

    /**
     * Attempts needing finance attention.
     *
     * @return Builder<PaymentAttempt>
     */
    private function exceptions(): Builder
    {
        $healthy = [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::Completed, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested];

        return PaymentAttempt::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $stale) => $stale
                ->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending])
                ->where('created_at', '<', now()->subMinutes(15)))
            ->orWhere(fn (Builder $captured) => $captured
                ->where('status', PaymentStatus::Captured)
                ->where(fn (Builder $inner) => $inner
                    ->whereHas('booking', fn (Builder $b) => $b->whereNotIn('status', $healthy)->where('status', '!=', BookingStatus::Cancelled))
                    ->orWhereIn('booking_id', PaymentAttempt::query()
                        ->select('booking_id')
                        ->where('status', PaymentStatus::Captured)
                        ->groupBy('booking_id')
                        ->havingRaw('count(*) > 1')))));
    }

    /**
     * Why an attempt is an exception, if it is one.
     */
    private function exceptionReason(PaymentAttempt $attempt): ?string
    {
        if (in_array($attempt->status, [PaymentStatus::Created, PaymentStatus::Pending], true) && $attempt->created_at?->lt(now()->subMinutes(15))) {
            return __('Pending for more than 15 minutes — reconcile before releasing capacity.');
        }

        if ($attempt->status !== PaymentStatus::Captured || $attempt->booking === null) {
            return null;
        }

        if ($attempt->booking->payments()->where('status', PaymentStatus::Captured)->count() > 1) {
            return __('Duplicate capture — return the surplus through a controlled refund.');
        }

        if (in_array($attempt->booking->status, [BookingStatus::PaidNeedsResolution, BookingStatus::AwaitingPayment, BookingStatus::OfferIssued, BookingStatus::UnderReview, BookingStatus::Expired, BookingStatus::Withdrawn], true)) {
            return __('Captured without a confirmed booking — rebook with consent or refund.');
        }

        return null;
    }

    /**
     * Ledger row projection.
     *
     * @return array<string, mixed>
     */
    private function row(PaymentAttempt $attempt): array
    {
        return array_merge($attempt->toSummary(), [
            'booking_id' => $attempt->booking_id,
            'booking_reference' => $attempt->booking?->reference,
            'booking_status' => $attempt->booking?->status->label(),
            'booking_tone' => $attempt->booking?->status->tone(),
            'customer' => $attempt->booking?->user?->name,
            'refunds_count' => $attempt->refunds_count,
            'events_count' => $attempt->events_count,
            'exception' => $this->exceptionReason($attempt),
        ]);
    }

    /**
     * Parse a Y-m-d filter in IST.
     */
    private function date(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value, 'Asia/Kolkata');
    }
}
