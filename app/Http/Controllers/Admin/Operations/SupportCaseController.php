<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\AccessPurpose;
use App\Enums\BookingStatus;
use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\PresentsBookings;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Support\AddCaseNoteRequest;
use App\Http\Requests\Admin\Operations\Support\ExportCasesRequest;
use App\Http\Requests\Admin\Operations\Support\ProcessCancellationRequest;
use App\Http\Requests\Admin\Operations\Support\RecordOnBehalfRequest;
use App\Http\Requests\Admin\Operations\Support\ReplyToCaseRequest;
use App\Http\Requests\Admin\Operations\Support\StoreCaseRequest;
use App\Http\Requests\Admin\Operations\Support\UpdateCaseRequest;
use App\Models\Attachment;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\CaseMessage;
use App\Models\CorrectionRequest;
use App\Models\SupportCase;
use App\Models\User;
use App\Services\Bookings\AttachmentService;
use App\Services\Bookings\CancellationService;
use App\Services\Support\SupportDesk;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Case triage, public replies and private notes (AD S17, REQ AD06).
 */
class SupportCaseController extends Controller
{
    use FlashesToasts, PaginatesLists, PresentsBookings, StreamsCsv;

    /**
     * Column sorts offered by the case list (`key` ascending, `-key` descending).
     *
     * @var list<string>
     */
    private const SORTS = ['due', 'updated', 'created', 'priority', 'reference'];

    /**
     * Triage list, or the correction-request tab.
     */
    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $filters = $this->caseFilters($request);

        $cases = $this->sortedCases($this->filteredCases($filters, $viewer), $filters['sort'])
            ->with(['assignee:id,name', 'booking:id,reference'])
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (SupportCase $case) => $this->caseRow($case));

        $active = [CaseStatus::Open, CaseStatus::InProgress, CaseStatus::AwaitingUser];

        $corrections = $filters['tab'] === 'corrections'
            ? CorrectionRequest::query()
                ->with(['subject', 'reviewer:id,name'])
                ->orderByRaw("case status when 'submitted' then 0 else 1 end")
                ->latest()
                ->paginate(25, ['*'], 'page')
                ->withQueryString()
                ->through(fn (CorrectionRequest $correction) => $this->correctionRow($correction))
            : null;

        return Inertia::render('admin/support/Index', [
            'filters' => $filters,
            'cases' => $cases,
            'corrections' => $corrections,
            'pendingCorrections' => CorrectionRequest::query()->where('status', 'submitted')->count(),
            'quickViews' => [
                'needs_action' => SupportCase::query()->whereIn('status', [CaseStatus::Open, CaseStatus::InProgress])->count(),
                'mine' => SupportCase::query()->whereIn('status', $active)->where('assignee_id', $viewer->id)->count(),
                'unassigned' => SupportCase::query()->whereIn('status', $active)->whereNull('assignee_id')->count(),
                'overdue' => SupportCase::query()->whereIn('status', $active)->where('due_at', '<', now())->count(),
                'urgent' => SupportCase::query()->whereIn('status', $active)->where('priority', 'urgent')->count(),
            ],
            'categoryOptions' => collect(CaseCategory::cases())->map(fn (CaseCategory $c) => ['value' => $c->value, 'label' => $c->label()])->all(),
            'statusOptions' => $this->statusOptions(),
            'sourceOptions' => SupportCase::query()->distinct()->orderBy('source')->pluck('source')->map(fn (string $s) => ['value' => $s, 'label' => Str::headline($s)])->all(),
            'assigneeOptions' => $this->assigneeOptions(),
            'newCaseSources' => [
                ['value' => 'phone', 'label' => 'Phone call'],
                ['value' => 'email', 'label' => 'Email'],
                ['value' => 'whatsapp', 'label' => 'WhatsApp'],
                ['value' => 'staff', 'label' => 'Other (staff recorded)'],
            ],
        ]);
    }

    /**
     * Streamed CSV of the filtered case list. Purpose is audited; the file holds references,
     * category, priority, status, assignee and dates only — no devotee names, contact data or messages.
     */
    public function export(ExportCasesRequest $request): StreamedResponse
    {
        $viewer = $request->user();
        $filters = $this->caseFilters($request);
        $query = $this->sortedCases($this->filteredCases($filters, $viewer), $filters['sort']);

        AuditEvent::record('support_cases.exported', null, $request->validated('purpose'), [
            'filters' => array_filter(collect($filters)->except(['tab', 'sort'])->all()),
            'rows' => (clone $query)->count(),
        ], $viewer);

        return $this->streamCsv('support-cases-'.now()->format('Ymd-His').'.csv', [
            'reference', 'booking_reference', 'category', 'priority', 'status', 'source', 'assignee',
            'due_at_ist', 'overdue', 'created_at_ist', 'updated_at_ist', 'resolved_at_ist',
        ], function (callable $write) use ($query): void {
            $ist = fn (?CarbonInterface $at): ?string => $at?->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i');

            $query->with(['assignee:id,name', 'booking:id,reference'])->chunk(500, function ($cases) use ($write, $ist): void {
                foreach ($cases as $case) {
                    $write([
                        $case->reference,
                        $case->booking?->reference,
                        $case->category->label(),
                        $case->priority,
                        $this->staffStatusLabel($case->status),
                        $case->source,
                        $case->assignee?->name,
                        $ist($case->due_at),
                        $case->due_at !== null && $case->due_at->isPast() && ! in_array($case->status, [CaseStatus::Resolved, CaseStatus::Closed], true) ? 'yes' : 'no',
                        $ist($case->created_at),
                        $ist($case->updated_at),
                        $ist($case->resolved_at),
                    ]);
                }
            });
        });
    }

    /**
     * Validated, shareable case filters. Unknown values are dropped.
     *
     * @return array{tab: string, category: string, priority: string, status: string, assignee: string, due: string, source: string, q: string, sort: string}
     */
    private function caseFilters(Request $request): array
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $status = $text('status');
        $assignee = $text('assignee');
        $source = $text('source');

        return [
            'tab' => $text('tab') === 'corrections' ? 'corrections' : 'cases',
            'category' => CaseCategory::tryFrom($text('category')) ? $text('category') : '',
            'priority' => in_array($text('priority'), ['low', 'normal', 'high', 'urgent'], true) ? $text('priority') : '',
            'status' => in_array($status, ['active', 'needs_action'], true) || CaseStatus::tryFrom($status) ? $status : '',
            'assignee' => in_array($assignee, ['me', 'unassigned'], true) || (ctype_digit($assignee) && User::query()->whereKey((int) $assignee)->where('is_staff', true)->exists()) ? $assignee : '',
            'due' => in_array($text('due'), ['overdue', 'today', 'week', 'none'], true) ? $text('due') : '',
            'source' => $source !== '' && SupportCase::query()->where('source', $source)->exists() ? $source : '',
            'q' => mb_substr($text('q'), 0, 40),
            'sort' => $this->sortValue($request, self::SORTS),
        ];
    }

    /**
     * Case query with the list filters applied.
     *
     * @param  array{tab: string, category: string, priority: string, status: string, assignee: string, due: string, source: string, q: string, sort: string}  $filters
     * @return Builder<SupportCase>
     */
    private function filteredCases(array $filters, User $viewer): Builder
    {
        return SupportCase::query()
            ->when($filters['category'] !== '', fn (Builder $q) => $q->where('category', $filters['category']))
            ->when($filters['priority'] !== '', fn (Builder $q) => $q->where('priority', $filters['priority']))
            ->when($filters['status'] === 'active', fn (Builder $q) => $q->whereIn('status', [CaseStatus::Open, CaseStatus::InProgress, CaseStatus::AwaitingUser]))
            ->when($filters['status'] === 'needs_action', fn (Builder $q) => $q->whereIn('status', [CaseStatus::Open, CaseStatus::InProgress]))
            ->when(CaseStatus::tryFrom($filters['status']), fn (Builder $q, CaseStatus $s) => $q->where('status', $s))
            ->when($filters['assignee'] === 'me', fn (Builder $q) => $q->where('assignee_id', $viewer->id))
            ->when($filters['assignee'] === 'unassigned', fn (Builder $q) => $q->whereNull('assignee_id'))
            ->when(ctype_digit($filters['assignee']), fn (Builder $q) => $q->where('assignee_id', (int) $filters['assignee']))
            ->when($filters['due'] !== '' && $filters['due'] !== 'none', fn (Builder $q) => $q->whereNotIn('status', [CaseStatus::Resolved, CaseStatus::Closed]))
            ->when($filters['due'] === 'overdue', fn (Builder $q) => $q->where('due_at', '<', now()))
            ->when($filters['due'] === 'today', fn (Builder $q) => $q->whereBetween('due_at', [now(), now()->timezone('Asia/Kolkata')->endOfDay()->utc()]))
            ->when($filters['due'] === 'week', fn (Builder $q) => $q->whereBetween('due_at', [now(), now()->addDays(7)]))
            ->when($filters['due'] === 'none', fn (Builder $q) => $q->whereNull('due_at'))
            ->when($filters['source'] !== '', fn (Builder $q) => $q->where('source', $filters['source']))
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('reference', strtoupper($filters['q']))
                ->orWhereHas('booking', fn (Builder $b) => $b->where('reference', strtoupper($filters['q'])))));
    }

    /**
     * Triage order (priority, then due date) unless a column sort is chosen.
     *
     * @param  Builder<SupportCase>  $query
     * @return Builder<SupportCase>
     */
    private function sortedCases(Builder $query, string $sort): Builder
    {
        $priority = "case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end";

        $sorted = $this->applySort($query, $sort, [
            'due' => fn (Builder $q, string $direction) => $q->orderByRaw('case when due_at is null then 1 else 0 end')->orderBy('due_at', $direction),
            'updated' => 'updated_at',
            'created' => 'created_at',
            'priority' => fn (Builder $q, string $direction) => $q->orderByRaw($priority.' '.($direction === 'asc' ? 'asc' : 'desc')),
            'reference' => 'reference',
        ]);

        if (! $sorted) {
            $query->orderByRaw($priority)
                ->orderByRaw('case when due_at is null then 1 else 0 end')
                ->orderBy('due_at')
                ->latest();
        }

        return $query->orderByDesc('id');
    }

    /**
     * Open a case on behalf of a devotee who contacted the team.
     */
    public function store(StoreCaseRequest $request, SupportDesk $desk): RedirectResponse
    {
        $case = $desk->open(
            $request->safe()->only(['category', 'priority', 'subject', 'body', 'source']),
            $request->user(),
            $request->requester(),
            $request->booking(),
        );

        $this->toast(__('Case :ref opened and assigned to you.', ['ref' => $case->reference]));

        return redirect()->route('admin.support.show', $case);
    }

    /**
     * Record a devotee's cancellation request against their booking.
     */
    public function requestCancellation(RecordOnBehalfRequest $request, Booking $booking, SupportDesk $desk): RedirectResponse
    {
        return $this->recordOnBehalf($request, $booking, $desk, 'cancellation');
    }

    /**
     * Record a devotee's reschedule request against their booking.
     */
    public function requestReschedule(RecordOnBehalfRequest $request, Booking $booking, SupportDesk $desk): RedirectResponse
    {
        return $this->recordOnBehalf($request, $booking, $desk, 'reschedule');
    }

    /**
     * Operator completes the cancellation recorded on a case using the accepted policy.
     */
    public function processCancellation(ProcessCancellationRequest $request, SupportCase $case, CancellationService $cancellations): RedirectResponse
    {
        $booking = $case->booking;

        if ($booking === null || $booking->status !== BookingStatus::CancellationRequested) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Only bookings with a recorded cancellation request can be processed here.'));
        }

        $booking = $cancellations->cancelOnBehalf($booking, $request->user(), $request->validated('reason'), $request->integer('version'));
        $refund = $booking->refunds()->latest('id')->first();

        $case->messages()->create([
            'author_id' => $request->user()->id,
            'author_type' => 'staff',
            'body' => $refund
                ? __('Your booking :ref has been cancelled. A refund of :amount has been requested and is awaiting finance approval.', ['ref' => $booking->reference, 'amount' => $refund->toSummary()['amount']])
                : __('Your booking :ref has been cancelled. No refund is due under the accepted cancellation policy.', ['ref' => $booking->reference]),
            'is_internal' => false,
        ]);

        AuditEvent::record('case.cancellation_processed', $case, $request->validated('reason'), [
            'booking' => $booking->reference,
            'refund' => $refund?->reference,
        ], $request->user());

        return $this->backWithToast(__('Booking :ref cancelled.', ['ref' => $booking->reference]));
    }

    /**
     * Shared handler for on-behalf requests.
     *
     * @param  'cancellation'|'reschedule'  $kind
     */
    private function recordOnBehalf(RecordOnBehalfRequest $request, Booking $booking, SupportDesk $desk, string $kind): RedirectResponse
    {
        $case = filled($request->validated('case_id')) ? SupportCase::query()->findOrFail($request->validated('case_id')) : null;

        $result = $desk->recordRequest(
            $booking,
            $request->user(),
            $kind,
            $request->validated('reason'),
            $case,
            $request->filled('version') ? $request->integer('version') : null,
            $request->validated('preferred_times'),
        );

        $what = $kind === 'cancellation' ? __('Cancellation request') : __('Reschedule request');

        return $this->backWithToast($result['transitioned']
            ? __(':what recorded on case :case; the booking is now waiting for an operator.', ['what' => $what, 'case' => $result['case']->reference])
            : __(':what recorded on case :case.', ['what' => $what, 'case' => $result['case']->reference]));
    }

    /**
     * Case detail with separated public conversation and internal notes.
     */
    public function show(Request $request, SupportCase $case): Response
    {
        $viewer = $request->user();
        $case->load(['user', 'assignee', 'messages.author', 'booking.service', 'booking.city', 'booking.user', 'booking.assignedProvider', 'booking.requestedProvider', 'booking.operator']);

        $message = fn (CaseMessage $m) => [
            'id' => $m->id,
            'author' => match ($m->author_type) {
                'system' => __('System'),
                'user' => $m->author?->name ?? $case->name ?? __('Requester'),
                default => $m->author?->name ?? __('Temple Astro team'),
            },
            'author_type' => $m->author_type,
            'body' => $m->body,
            'created_at' => $m->created_at?->toIso8601String(),
        ];

        $history = AuditEvent::query()
            ->with('actor:id,name')
            ->where('subject_type', 'SupportCase')
            ->where('subject_id', $case->id)
            ->orderBy('id')
            ->get()
            ->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'actor' => $event->actor?->name ?? __('System'),
                'reason' => $event->reason,
                'created_at' => $event->created_at?->toIso8601String(),
            ]);

        $sensitive = $viewer->hasPermission(Permission::ViewSensitiveIntake);
        $email = $case->user?->email ?? $case->email;

        return Inertia::render('admin/support/Show', [
            'supportCase' => array_merge($this->caseRow($case), [
                'contact_permission' => $case->contact_permission,
                'resolved_at' => $case->resolved_at?->toIso8601String(),
                'created_at' => $case->created_at?->toIso8601String(),
                'assignee_id' => $case->assignee_id,
            ]),
            'requester' => [
                'id' => $case->user_id,
                'name' => $case->user?->name ?? $case->name,
                'email' => $email === null ? null : ($sensitive ? $email : $this->mask($email)),
                'has_account' => $case->user_id !== null,
            ],
            'booking' => $case->booking ? $this->bookingRow($case->booking, $viewer) : null,
            'publicMessages' => $case->messages->where('is_internal', false)->map($message)->values(),
            'internalNotes' => $case->messages->where('is_internal', true)->map($message)->values(),
            'history' => $history,
            'assigneeOptions' => $this->assigneeOptions(),
            'statusOptions' => $this->statusOptions(),
            'onBehalf' => $case->booking ? $this->onBehalfState($case->booking, $viewer) : null,
            'attachments' => $case->booking && $sensitive
                ? $case->booking->attachments()->latest()->get()->map(fn (Attachment $file) => [
                    ...$file->toSummary(),
                    'download_url' => app(AttachmentService::class)->temporaryUrl($file),
                ])->values()
                : [],
            'accessPurposes' => AccessPurpose::options(),
            'can' => [
                'viewBookings' => $viewer->hasPermission(Permission::ViewBookings),
                'viewUsers' => $viewer->hasPermission(Permission::ViewUsers),
            ],
        ]);
    }

    /**
     * Public reply visible to the devotee.
     */
    public function reply(ReplyToCaseRequest $request, SupportCase $case): RedirectResponse
    {
        $case->messages()->create([
            'author_id' => $request->user()->id,
            'author_type' => 'staff',
            'body' => $request->validated('body'),
            'is_internal' => false,
        ]);

        $from = $case->status;
        $next = $request->boolean('await_user') ? CaseStatus::AwaitingUser : ($from === CaseStatus::Open ? CaseStatus::InProgress : $from);
        $case->forceFill([
            'status' => $next,
            'assignee_id' => $case->assignee_id ?? $request->user()->id,
        ])->save();

        if ($next !== $from) {
            AuditEvent::record('case.status_changed', $case, null, ['from' => $from->value, 'to' => $next->value], $request->user());
        }

        return $this->backWithToast(__('Reply sent to the requester.'));
    }

    /**
     * Internal note (never shown to the devotee).
     */
    public function note(AddCaseNoteRequest $request, SupportCase $case): RedirectResponse
    {
        $case->messages()->create([
            'author_id' => $request->user()->id,
            'author_type' => 'staff',
            'body' => $request->validated('body'),
            'is_internal' => true,
        ]);

        $case->touch();

        return $this->backWithToast(__('Internal note added.'));
    }

    /**
     * Assign, prioritise, change status or link a booking.
     */
    public function update(UpdateCaseRequest $request, SupportCase $case): RedirectResponse
    {
        $data = $request->validated();
        $status = CaseStatus::from($data['status']);
        $bookingId = filled($data['booking_reference'] ?? null)
            ? Booking::query()->where('reference', $data['booking_reference'])->value('id')
            : null;

        $before = [
            'assignee_id' => $case->assignee_id,
            'priority' => $case->priority,
            'status' => $case->status->value,
            'booking_id' => $case->booking_id,
        ];

        $case->forceFill([
            'assignee_id' => $data['assignee_id'] ?? null,
            'priority' => $data['priority'],
            'status' => $status,
            'due_at' => filled($data['due_at'] ?? null) ? Carbon::parse($data['due_at'], 'Asia/Kolkata')->utc() : null,
            'booking_id' => $bookingId,
            'resolved_at' => in_array($status, [CaseStatus::Resolved, CaseStatus::Closed], true) ? ($case->resolved_at ?? now()) : null,
        ])->save();

        $after = [
            'assignee_id' => $case->assignee_id,
            'priority' => $case->priority,
            'status' => $case->status->value,
            'booking_id' => $case->booking_id,
        ];
        $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));

        if ($changed !== []) {
            AuditEvent::record('case.updated', $case, null, [
                'changed' => $changed,
                'from' => array_intersect_key($before, array_flip($changed)),
                'to' => array_intersect_key($after, array_flip($changed)),
            ], $request->user());
        }

        return $this->backWithToast(__('Case :ref updated.', ['ref' => $case->reference]));
    }

    /**
     * What support and operators can do for the linked booking.
     *
     * @return array{booking_id: string, reference: string, status: string, status_label: string, version: int, can_request: bool, can_process: bool, can_request_cancellation: bool, can_request_reschedule: bool, estimate: array<string, mixed>|null}
     */
    private function onBehalfState(Booking $booking, User $viewer): array
    {
        $canProcess = $viewer->hasPermission(Permission::ManageBookings) && $booking->status === BookingStatus::CancellationRequested;
        $estimate = null;

        if ($canProcess) {
            $probe = clone $booking;
            $probe->status = BookingStatus::Confirmed;
            $estimate = collect(app(CancellationService::class)->estimate($probe))->only(['eligible', 'refund', 'percent', 'reason'])->all();
        }

        return [
            'booking_id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'status_label' => $booking->status->label(),
            'version' => $booking->version,
            'can_request' => $viewer->hasPermission(Permission::ManageSupport) && ! $booking->status->isTerminal(),
            'can_request_cancellation' => $booking->status !== BookingStatus::CancellationRequested,
            'can_request_reschedule' => ! in_array($booking->status, [BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested], true),
            'can_process' => $canProcess,
            'estimate' => $estimate,
        ];
    }

    /**
     * Triage row projection.
     *
     * @return array<string, mixed>
     */
    private function caseRow(SupportCase $case): array
    {
        return [
            'id' => $case->id,
            'reference' => $case->reference,
            'subject' => $case->subject,
            'category' => $case->category->value,
            'category_label' => $case->category->label(),
            'priority' => $case->priority,
            'status' => $case->status->value,
            'status_label' => $this->staffStatusLabel($case->status),
            'assignee' => $case->assignee?->name,
            'due_at' => $case->due_at?->toIso8601String(),
            'is_overdue' => $case->due_at !== null && $case->due_at->isPast() && ! in_array($case->status, [CaseStatus::Resolved, CaseStatus::Closed], true),
            'source' => $case->source,
            'booking_id' => $case->booking_id,
            'booking_reference' => $case->booking?->reference,
            'updated_at' => $case->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Correction request row (subject is shown read-only; nothing is edited here).
     *
     * @return array<string, mixed>
     */
    private function correctionRow(CorrectionRequest $correction): array
    {
        $subject = $correction->subject;

        return [
            'id' => $correction->id,
            'reference' => $correction->reference,
            'subject_label' => $subject?->getAttribute('name') ?? $subject?->getAttribute('title') ?? __('Removed record'),
            'subject_type' => Str::headline(class_basename($correction->subject_type)),
            'field' => $correction->field,
            'proposed_text' => $correction->proposed_text,
            'excerpt' => Str::limit($correction->proposed_text, 140),
            'source_url' => $correction->source_url,
            'status' => $correction->status,
            'reviewer' => $correction->reviewer?->name,
            'decision_reason' => $correction->decision_reason,
            'decided_at' => $correction->decided_at?->toIso8601String(),
            'created_at' => $correction->created_at?->toIso8601String(),
        ];
    }

    /**
     * Staff wording for case status (the enum label is devotee-facing).
     */
    private function staffStatusLabel(CaseStatus $status): string
    {
        return $status === CaseStatus::AwaitingUser ? 'Awaiting requester' : $status->label();
    }

    /**
     * Status options for staff.
     *
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return collect(CaseStatus::cases())->map(fn (CaseStatus $s) => ['value' => $s->value, 'label' => $this->staffStatusLabel($s)])->values()->all();
    }

    /**
     * Active staff who can work support cases.
     *
     * @return list<array{id: int, name: string}>
     */
    private function assigneeOptions(): array
    {
        $roles = collect(Role::cases())
            ->filter(fn (Role $role) => in_array(Permission::ManageSupport, $role->permissions(), true))
            ->map(fn (Role $role) => $role->value)
            ->values()
            ->all();

        return User::query()
            ->where('is_staff', true)
            ->where('status', 'active')
            ->whereHas('roleGrants', fn (Builder $q) => $q->effective()->whereIn('role', $roles))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->all();
    }

    /**
     * Mask an email address for support views.
     */
    private function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email), 2, '');

        return mb_substr($local, 0, 2).str_repeat('•', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }
}
