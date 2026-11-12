<?php

namespace App\Http\Controllers\Admin\Governance;

use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Append-only audit log viewer and restricted export (AD S20, REQ N13).
 */
class AuditController extends Controller
{
    use PaginatesLists;

    /**
     * Timezone used for date filters and the "Today" preset.
     */
    private const TIMEZONE = 'Asia/Kolkata';

    /**
     * Quick views: label and the actions they match.
     *
     * @var array<string, string>
     */
    public const PRESETS = [
        'today' => 'Today',
        'exports' => 'Exports',
        'access' => 'Access changes',
        'sensitive' => 'Sensitive reveals',
    ];

    /**
     * Actions that reveal personal or sensitive data to staff.
     *
     * @var list<string>
     */
    private const SENSITIVE_ACTIONS = ['booking.intake_viewed', 'attachment.downloaded', 'user.viewed', 'notification.viewed', 'partner.booking_viewed', 'partner.trip_viewed'];

    /**
     * Filterable log.
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);

        $events = ($filters['sort'] === 'time' ? $query->orderBy('created_at')->orderBy('id') : $query->orderByDesc('created_at')->orderByDesc('id'))
            ->with('actor:id,name,email')
            ->paginate($this->perPage($request))->withQueryString()
            ->through(fn (AuditEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'actor' => $event->actor ? ['id' => $event->actor->id, 'name' => $event->actor->name, 'email' => $event->actor->email] : null,
                'subject_type' => $event->subject_type,
                'subject_id' => $event->subject_id,
                'subject_label' => $event->subject_label,
                'reason' => $event->reason,
                'ip_address' => $event->ip_address,
                'meta' => $event->meta,
                'created_at' => $event->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/audit/Index', [
            'events' => $events,
            'filters' => $filters,
            'actors' => User::query()->where('is_staff', true)->orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name]),
            'subjectTypes' => AuditEvent::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'actionPrefixes' => AuditEvent::query()->distinct()->pluck('action')
                ->map(fn (string $action) => explode('.', $action)[0])->unique()->sort()->values(),
            'presets' => collect(self::PRESETS)->map(fn (string $label, string $key) => [
                'value' => $key,
                'label' => $label,
                'count' => $this->applyPreset(AuditEvent::query(), $key)->count(),
            ])->values(),
        ]);
    }

    /**
     * Streamed CSV export of the filtered log. The export itself is audited with its purpose.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $purpose = $request->validate(['purpose' => ['required', 'string', 'min:5', 'max:255']])['purpose'];
        $query = $this->query($filters);

        AuditEvent::record('audit.exported', null, $purpose, ['filters' => array_filter($filters), 'rows' => (clone $query)->count()]);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'created_at', 'actor_id', 'actor', 'action', 'subject_type', 'subject_id', 'subject_label', 'reason', 'ip_address', 'meta'], escape: '\\');

            $query->with('actor:id,name')->orderBy('id')->chunk(500, function ($events) use ($out): void {
                foreach ($events as $event) {
                    fputcsv($out, [
                        $event->id,
                        $event->created_at?->toIso8601String(),
                        $event->actor_id,
                        $event->actor?->name,
                        $event->action,
                        $event->subject_type,
                        $event->subject_id,
                        $this->safeCell($event->subject_label),
                        $this->safeCell($event->reason),
                        $event->ip_address,
                        $event->meta ? json_encode($event->meta) : '',
                    ], escape: '\\');
                }
            });

            fclose($out);
        }, 'audit-log-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Validated filters. Dates are IST calendar days; `sort=time` lists oldest first.
     *
     * @return array{actor: ?int, action: ?string, subject_type: ?string, from: ?string, to: ?string, search: ?string, preset: ?string, sort: string}
     */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'actor' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:64'],
            'subject_type' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'preset' => ['nullable', Rule::in(array_keys(self::PRESETS))],
        ]);

        return [
            'actor' => isset($data['actor']) ? (int) $data['actor'] : null,
            'action' => $data['action'] ?? null,
            'subject_type' => $data['subject_type'] ?? null,
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'search' => $data['search'] ?? null,
            'preset' => $data['preset'] ?? null,
            'sort' => $this->sortValue($request, ['time']),
        ];
    }

    /**
     * Filtered query.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<AuditEvent>
     */
    private function query(array $filters): Builder
    {
        $query = AuditEvent::query()
            ->when($filters['actor'], fn ($q, $actor) => $q->where('actor_id', $actor))
            ->when($filters['action'], fn ($q, $action) => $q->whereRaw('substr(action, 1, ?) = ?', [mb_strlen($action), $action]))
            ->when($filters['subject_type'], fn ($q, $type) => $q->where('subject_type', $type))
            ->when($filters['from'], fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from, self::TIMEZONE)->startOfDay()->utc()))
            ->when($filters['to'], fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse($to, self::TIMEZONE)->endOfDay()->utc()))
            ->when($filters['search'], function ($q, string $search): void {
                $like = "%{$search}%";
                $q->where(fn ($w) => $w->where('subject_label', 'like', $like)->orWhere('reason', 'like', $like)->orWhere('action', 'like', $like));
            });

        return $filters['preset'] ? $this->applyPreset($query, $filters['preset']) : $query;
    }

    /**
     * Restrict the query to a quick view.
     *
     * @param  Builder<AuditEvent>  $query
     * @return Builder<AuditEvent>
     */
    private function applyPreset(Builder $query, string $preset): Builder
    {
        return match ($preset) {
            'today' => $query->where('created_at', '>=', now(self::TIMEZONE)->startOfDay()->utc()),
            'exports' => $query->where('action', 'like', '%.exported'),
            'access' => $query->where(fn ($q) => $q->where('action', 'like', 'access.%')->orWhereIn('action', ['user.suspended', 'user.reactivated', 'user.sessions_revoked'])),
            'sensitive' => $query->whereIn('action', self::SENSITIVE_ACTIONS),
            default => $query,
        };
    }

    /**
     * Neutralise spreadsheet formula injection in free-text cells.
     */
    private function safeCell(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
