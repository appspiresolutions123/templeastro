<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Services\Partners\PartnerChangeDiff;
use App\Services\Partners\PartnerSubmissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Partner changes queue (permission partners.review): service, price and profile proposals
 * from the partner portal, approved or rejected through PartnerSubmissions.
 */
class PartnerChangeController extends Controller
{
    use FlashesToasts, PaginatesLists;

    /** Statuses a submission can be in. */
    private const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];

    /** Submission types. */
    private const TYPES = [
        PartnerSubmission::SUBJECT_SERVICE => 'Service',
        PartnerSubmission::SUBJECT_PRICE => 'Price',
        PartnerSubmission::SUBJECT_PROFILE => 'Profile',
        PartnerSubmission::SUBJECT_PACKAGE => 'Pilgrimage package',
    ];

    public function __construct(private PartnerChangeDiff $diff, private PartnerSubmissions $submissions) {}

    /**
     * Queue with filters in the query string. Unknown values are dropped, not rejected,
     * so shared links never break.
     */
    public function index(Request $request): Response
    {
        $string = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $string($key)) === 1 && strtotime($string($key)) !== false ? $string($key) : '';

        $filters = [
            'status' => array_key_exists($string('status'), self::STATUSES) ? $string('status') : '',
            'provider' => ctype_digit($string('provider')) ? $string('provider') : '',
            'type' => array_key_exists($string('type'), self::TYPES) ? $string('type') : '',
            'from' => $date('from'),
            'to' => $date('to'),
            'sort' => $this->sortValue($request, ['submitted', 'reviewed']),
            'q' => mb_substr($string('q'), 0, 80),
        ];

        $query = PartnerSubmission::query()
            ->with(['provider:id,name,type', 'submitter:id,name', 'reviewer:id,name'])
            ->when($filters['status'], fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['provider'], fn (Builder $q, string $provider) => $q->where('provider_id', (int) $provider))
            ->when($filters['type'], fn (Builder $q, string $type) => $q->where('subject_type', $type))
            ->when($filters['from'], fn (Builder $q, string $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'], fn (Builder $q, string $to) => $q->whereDate('created_at', '<=', $to))
            ->when($filters['q'], function (Builder $q, string $term): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn (Builder $w) => $w->where('summary', 'like', $like)->orWhereHas('provider', fn (Builder $p) => $p->where('name', 'like', $like)));
            });

        $sorted = $this->applySort($query, $filters['sort'], [
            'submitted' => 'created_at',
            'reviewed' => fn (Builder $q, string $direction) => $q->orderByRaw('reviewed_at is null')->orderBy('reviewed_at', $direction),
        ]);

        if (! $sorted) {
            $query->orderByRaw("case status when 'pending' then 0 else 1 end")->orderByDesc('created_at');
        }

        $changes = $query->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (PartnerSubmission $submission) => $this->row($submission));

        $oldest = PartnerSubmission::query()->pending()->min('created_at');

        return Inertia::render('admin/partner-changes/Index', [
            'changes' => $changes,
            'filters' => $filters,
            'options' => [
                'statuses' => collect(self::STATUSES)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
                'types' => collect(self::TYPES)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
                'providers' => Provider::query()->whereIn('id', PartnerSubmission::query()->select('provider_id'))->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Provider $provider) => ['value' => (string) $provider->id, 'label' => $provider->name])->values(),
            ],
            'counts' => [
                'pending' => PartnerSubmission::query()->pending()->count(),
                'service' => PartnerSubmission::query()->pending()->where('subject_type', PartnerSubmission::SUBJECT_SERVICE)->count(),
                'price' => PartnerSubmission::query()->pending()->where('subject_type', PartnerSubmission::SUBJECT_PRICE)->count(),
                'profile' => PartnerSubmission::query()->pending()->where('subject_type', PartnerSubmission::SUBJECT_PROFILE)->count(),
                'package' => PartnerSubmission::query()->pending()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->count(),
                'oldest_pending_at' => $oldest ? Carbon::parse($oldest)->toIso8601String() : null,
            ],
        ]);
    }

    /**
     * Detail with the field-by-field diff and decision controls.
     */
    public function show(Request $request, PartnerSubmission $submission): Response
    {
        $submission->load(['provider', 'submitter:id,name,email', 'reviewer:id,name']);
        $user = $request->user();

        return Inertia::render('admin/partner-changes/Show', [
            'change' => [
                ...$this->row($submission),
                'summary' => $submission->summary,
                'review_note' => $submission->review_note,
                'provider_type' => $submission->provider->type->label(),
                'provider_published' => $submission->provider->is_published,
                'is_new' => in_array($submission->subject_type, [PartnerSubmission::SUBJECT_SERVICE, PartnerSubmission::SUBJECT_PACKAGE], true) && $submission->action === 'create',
            ],
            'diff' => $this->diff->rows($submission),
            'can' => [
                'decide' => $submission->status === 'pending' && $submission->submitted_by !== $user->id,
                'is_own' => $submission->submitted_by === $user->id,
            ],
            'history' => PartnerSubmission::query()
                ->where('provider_id', $submission->provider_id)
                ->whereKeyNot($submission->id)
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (PartnerSubmission $other) => [
                    'id' => $other->id,
                    'subject' => $this->diff->subjectLabel($other),
                    'status' => $other->status,
                    'status_label' => self::STATUSES[$other->status] ?? ucfirst($other->status),
                    'created_at' => $other->created_at?->toIso8601String(),
                ])->values(),
        ]);
    }

    /**
     * Approve and apply the proposal.
     */
    public function approve(Request $request, PartnerSubmission $submission): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->submissions->approve($submission, $request->user(), $note);

        return $this->backWithToast('Approved. The change is now live for devotees.');
    }

    /**
     * Reject with a reason the partner can read.
     */
    public function reject(Request $request, PartnerSubmission $submission): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']])['note'];
        $this->submissions->reject($submission, $request->user(), $note);

        return $this->backWithToast('Rejected. The partner can see your note.');
    }

    /**
     * Queue row.
     *
     * @return array<string, mixed>
     */
    private function row(PartnerSubmission $submission): array
    {
        return [
            'id' => $submission->id,
            'subject_type' => $submission->subject_type,
            'type_label' => self::TYPES[$submission->subject_type] ?? ucfirst($submission->subject_type),
            'action' => $submission->action,
            'subject' => $this->diff->subjectLabel($submission),
            'provider' => ['id' => $submission->provider->id, 'name' => $submission->provider->name],
            'submitter' => $submission->submitter?->name,
            'status' => $submission->status,
            'status_label' => self::STATUSES[$submission->status] ?? ucfirst($submission->status),
            'status_tone' => match ($submission->status) {
                'pending' => 'warning',
                'approved' => 'success',
                'rejected' => 'danger',
                default => 'muted',
            },
            'reviewer' => $submission->reviewer?->name,
            'reviewed_at' => $submission->reviewed_at?->toIso8601String(),
            'created_at' => $submission->created_at?->toIso8601String(),
        ];
    }
}
