<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\Permission;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Payments\ExportFinanceRecordsRequest;
use App\Http\Requests\Admin\Operations\Refunds\ApproveRefundRequest;
use App\Http\Requests\Admin\Operations\Refunds\RejectRefundRequest;
use App\Models\AuditEvent;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payments\RefundService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Maker/checker refund queue (AD S16, AC 07).
 */
class RefundController extends Controller
{
    use FlashesToasts, PaginatesLists, StreamsCsv;

    /**
     * Column sorts offered by the queue (`key` ascending, `-key` descending).
     *
     * @var array<string, string>
     */
    private const SORTS = ['created' => 'created_at', 'amount' => 'amount_minor', 'reference' => 'reference'];

    /**
     * Create a new controller instance.
     */
    public function __construct(private RefundService $refunds) {}

    /**
     * Refund queue by status.
     */
    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $this->ensureCanView($viewer);

        $filters = $this->filters($request);
        $limit = $this->refunds->approvalLimitMinor();

        $query = $this->filtered($filters);

        if (! $this->applySort($query, $filters['sort'], self::SORTS)) {
            $filters['status'] === 'requested' ? $query->oldest() : $query->latest();
        }

        $refunds = $query
            ->with(['booking:id,reference,status', 'requester:id,name', 'approver:id,name', 'payment:id,reconciled_at'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (Refund $refund) => array_merge($refund->toSummary(), [
                'booking_id' => $refund->booking_id,
                'booking_reference' => $refund->booking?->reference,
                'requester' => $refund->requester?->name,
                'requested_by_me' => $refund->requested_by === $viewer->id,
                'approver' => $refund->approver?->name,
                'over_limit' => $refund->amount_minor > $limit,
                'payment_reconciled' => $refund->payment?->reconciled_at !== null,
            ]));

        $counts = Refund::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('admin/refunds/Index', [
            'filters' => $filters,
            'refunds' => $refunds,
            'counts' => collect(RefundStatus::cases())->mapWithKeys(fn (RefundStatus $s) => [$s->value => (int) ($counts[$s->value] ?? 0)])->all(),
            'canApprove' => $viewer->hasPermission(Permission::ApproveRefunds),
            'canExport' => $viewer->hasPermission(Permission::ViewPayments),
            'isSuperAdmin' => $viewer->hasRole(Role::SuperAdmin),
            'approvalLimit' => ['minor' => $limit, 'formatted' => Money::format($limit)],
            'requesterOptions' => User::query()
                ->whereIn('id', Refund::query()->whereNotNull('requested_by')->select('requested_by'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $user) => ['value' => (string) $user->id, 'label' => $user->name])
                ->all(),
        ]);
    }

    /**
     * Streamed CSV of the filtered refund queue. Safe columns only, no personal data.
     */
    public function export(ExportFinanceRecordsRequest $request): StreamedResponse
    {
        $this->ensureCanView($request->user());

        $filters = $this->filters($request);
        $query = $this->filtered($filters);
        $limit = $this->refunds->approvalLimitMinor();

        AuditEvent::record('refunds.exported', null, $request->validated('purpose'), [
            'filters' => array_filter(collect($filters)->except('sort')->all()),
            'rows' => (clone $query)->count(),
        ], $request->user());

        return $this->streamCsv('refunds-'.now()->format('Ymd-His').'.csv', [
            'reference', 'booking_reference', 'payment_reference', 'amount', 'currency', 'status', 'reason',
            'gateway_refund_id', 'requested_at', 'approved_at', 'processed_at', 'over_approval_limit', 'payment_reconciled',
        ], function (callable $write) use ($query, $limit): void {
            $query->with(['booking:id,reference', 'payment:id,reconciled_at'])->orderBy('created_at')->orderBy('id')->chunk(500, function ($refunds) use ($write, $limit): void {
                foreach ($refunds as $refund) {
                    $write([
                        $refund->reference,
                        $refund->booking?->reference,
                        $refund->payment_attempt_id,
                        number_format($refund->amount_minor / 100, 2, '.', ''),
                        $refund->currency,
                        $refund->status->value,
                        $refund->reason,
                        $refund->gateway_refund_id,
                        $refund->created_at?->toIso8601String(),
                        $refund->approved_at?->toIso8601String(),
                        $refund->processed_at?->toIso8601String(),
                        $refund->amount_minor > $limit ? 'yes' : 'no',
                        $refund->payment?->reconciled_at !== null ? 'yes' : 'no',
                    ]);
                }
            });
        });
    }

    /**
     * Refund detail with policy snapshot, booking and payment.
     */
    public function show(Request $request, Refund $refund): Response
    {
        $viewer = $request->user();
        $this->ensureCanView($viewer);

        $refund->load(['booking.service', 'booking.user', 'payment', 'requester', 'approver']);

        $history = AuditEvent::query()
            ->with('actor:id,name')
            ->where('subject_type', 'Refund')
            ->where('subject_id', $refund->id)
            ->orderBy('id')
            ->get()
            ->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'actor' => $event->actor?->name ?? __('System'),
                'reason' => $event->reason,
                'created_at' => $event->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/refunds/Show', [
            'refund' => array_merge($refund->toSummary(), [
                'reason_detail' => $refund->reason_detail,
                'policy_snapshot' => $refund->policy_snapshot ?? [],
                'decision_note' => $refund->decision_note,
                'attempts' => $refund->attempts,
                'approved_at' => $refund->approved_at?->toIso8601String(),
                'requester' => $refund->requester?->name,
                'approver' => $refund->approver?->name,
                'requested_by_me' => $refund->requested_by !== null && $refund->requested_by === $viewer->id,
                'over_limit' => $this->refunds->exceedsApprovalLimit($refund->amount_minor),
            ]),
            'booking' => $refund->booking ? [
                'id' => $refund->booking->id,
                'reference' => $refund->booking->reference,
                'status_label' => $refund->booking->status->label(),
                'tone' => $refund->booking->status->tone(),
                'service' => $refund->booking->service?->title,
                'customer' => $refund->booking->user?->name,
                'scheduled_start' => $refund->booking->scheduled_start?->toIso8601String(),
                'cancellation_reason' => $refund->booking->cancellation_reason,
                'refundable_balance' => Money::format($refund->booking->refundableBalance()),
            ] : null,
            'payment' => $refund->payment?->toSummary(),
            'history' => $history,
            'approvalLimit' => ['minor' => $this->refunds->approvalLimitMinor(), 'formatted' => Money::format($this->refunds->approvalLimitMinor())],
            'can' => [
                'approve' => $viewer->hasPermission(Permission::ApproveRefunds),
                'approveOverLimit' => $viewer->hasPermission(Permission::ApproveRefunds) && $viewer->hasRole(Role::SuperAdmin),
                'viewBooking' => $viewer->hasPermission(Permission::ViewBookings),
                'viewPayment' => $viewer->hasPermission(Permission::ViewPayments),
            ],
        ]);
    }

    /**
     * Approve (checker) and send to the gateway.
     */
    public function approve(ApproveRefundRequest $request, Refund $refund): RedirectResponse
    {
        try {
            $refund = $this->refunds->approve($refund, $request->user(), $request->validated('note'));
        } catch (DomainRuleException $e) {
            if ($e->errorCode === 'SELF_APPROVAL') {
                AuditEvent::record('refund.self_approval_blocked', $refund, $e->getMessage(), [], $request->user());
            }

            throw $e;
        }

        return $refund->status === RefundStatus::Succeeded
            ? $this->backWithToast(__('Refund :ref approved and sent to the gateway.', ['ref' => $refund->reference]))
            : $this->backWithToast(__('Refund :ref approved but the gateway call failed: :reason. It stays open for retry.', ['ref' => $refund->reference, 'reason' => $refund->failure_reason]), 'warning');
    }

    /**
     * Reject a requested refund with a note.
     */
    public function reject(RejectRefundRequest $request, Refund $refund): RedirectResponse
    {
        $this->refunds->reject($refund, $request->user(), $request->validated('note'));

        return $this->backWithToast(__('Refund :ref rejected.', ['ref' => $refund->reference]));
    }

    /**
     * Retry a failed refund with its original idempotency key.
     */
    public function retry(Request $request, Refund $refund): RedirectResponse
    {
        $refund = $this->refunds->process($refund);

        AuditEvent::record('refund.retried', $refund, null, ['status' => $refund->status->value, 'attempts' => $refund->attempts], $request->user());

        return $refund->status === RefundStatus::Succeeded
            ? $this->backWithToast(__('Refund :ref succeeded on retry.', ['ref' => $refund->reference]))
            : $this->backWithToast(__('Retry failed: :reason. The refund stays open and assigned.', ['reason' => $refund->failure_reason]), 'error');
    }

    /**
     * Filters echoed from the query string.
     *
     * @return array{status: string, q: string, from: string, to: string, requester: string, min: string, max: string, over_limit: string, reconciled: string, sort: string}
     */
    private function filters(Request $request): array
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $status = RefundStatus::tryFrom($text('status'));
        $amount = fn (string $key): string => preg_match('/^\d{1,9}$/', $text($key)) ? $text($key) : '';

        return [
            'status' => $text('status') === 'all' ? 'all' : ($status?->value ?? 'requested'),
            'q' => mb_substr($text('q'), 0, 40),
            'from' => $this->isDate($text('from')) ? $text('from') : '',
            'to' => $this->isDate($text('to')) ? $text('to') : '',
            'requester' => ctype_digit($text('requester')) ? $text('requester') : '',
            'min' => $amount('min'),
            'max' => $amount('max'),
            'over_limit' => in_array($text('over_limit'), ['1', 'true', 'on', 'yes'], true) ? '1' : '',
            'reconciled' => in_array($text('reconciled'), ['yes', 'no'], true) ? $text('reconciled') : '',
            'sort' => $this->sortValue($request, array_keys(self::SORTS)),
        ];
    }

    /**
     * Refund query with filters applied. Amount filters are in whole rupees.
     *
     * @param  array{status: string, q: string, from: string, to: string, requester: string, min: string, max: string, over_limit: string, reconciled: string, sort: string}  $filters
     * @return Builder<Refund>
     */
    private function filtered(array $filters): Builder
    {
        $tz = 'Asia/Kolkata';

        return Refund::query()
            ->when($filters['status'] !== 'all', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w
                ->where('reference', strtoupper($filters['q']))
                ->orWhereHas('booking', fn (Builder $b) => $b->where('reference', strtoupper($filters['q'])))))
            ->when($filters['from'] !== '', fn (Builder $query) => $query->where('created_at', '>=', Carbon::createFromFormat('Y-m-d', $filters['from'], $tz)->startOfDay()->utc()))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->where('created_at', '<=', Carbon::createFromFormat('Y-m-d', $filters['to'], $tz)->endOfDay()->utc()))
            ->when($filters['requester'] !== '', fn (Builder $query) => $query->where('requested_by', (int) $filters['requester']))
            ->when($filters['min'] !== '', fn (Builder $query) => $query->where('amount_minor', '>=', (int) $filters['min'] * 100))
            ->when($filters['max'] !== '', fn (Builder $query) => $query->where('amount_minor', '<=', (int) $filters['max'] * 100))
            ->when($filters['over_limit'] === '1', fn (Builder $query) => $query->where('amount_minor', '>', $this->refunds->approvalLimitMinor()))
            ->when($filters['reconciled'] === 'yes', fn (Builder $query) => $query->whereHas('payment', fn (Builder $p) => $p->whereNotNull('reconciled_at')))
            ->when($filters['reconciled'] === 'no', fn (Builder $query) => $query->whereHas('payment', fn (Builder $p) => $p->whereNull('reconciled_at')));
    }

    /**
     * Whether a value is a Y-m-d date.
     */
    private function isDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && Carbon::canBeCreatedFromFormat($value, 'Y-m-d');
    }

    /**
     * Finance viewers and refund requesters may see the queue.
     */
    private function ensureCanView(User $user): void
    {
        abort_unless($user->hasPermission(Permission::ViewPayments) || $user->hasPermission(Permission::RequestRefunds), 403);
    }
}
