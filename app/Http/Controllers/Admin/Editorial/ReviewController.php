<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Enums\ContentStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Editorial\ApproveVersionRequest;
use App\Models\AuditEvent;
use App\Models\ContentVersion;
use App\Models\Temple;
use App\Services\Content\ContentPublisher;
use App\Services\Content\ContentTypes;
use App\Services\Editorial\ContentCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Review and publication queue with comparison, return and rollback (AD S12, AC 20).
 */
class ReviewController extends Controller
{
    use PaginatesLists;

    public function __construct(private ContentCatalog $catalog, private ContentPublisher $publisher) {}

    /**
     * Versions waiting for review (or scheduled).
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'queue' => ['nullable', Rule::in(['in_review', 'scheduled', 'returned'])],
            'type' => ['nullable', Rule::in(array_keys(ContentTypes::all()))],
            'locale' => ['nullable', Rule::in(array_keys(config('temple.locales')))],
            'author' => ['nullable', Rule::in(['mine', 'others'])],
        ]);
        $queue = $filters['queue'] ?? 'in_review';
        $sort = $this->sortValue($request, ['submitted']);
        $userId = $request->user()->id;
        $dateColumn = $queue === 'scheduled' ? 'scheduled_for' : 'submitted_at';

        $versions = ContentVersion::query()
            ->where('status', $queue)
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('versionable_type', $this->catalog->morphClass($type)))
            ->when($filters['locale'] ?? null, fn ($q, $locale) => $q->where('locale', $locale))
            ->when(($filters['author'] ?? null) === 'mine', fn ($q) => $q->where('author_id', $userId))
            ->when(($filters['author'] ?? null) === 'others', fn ($q) => $q->where(fn ($w) => $w->whereNull('author_id')->orWhere('author_id', '!=', $userId)))
            ->with(['author:id,name', 'reviewer:id,name', 'versionable'])
            ->orderBy($dateColumn, $sort === '-submitted' ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString()
            ->through(fn (ContentVersion $v) => $this->row($v, $userId));

        return Inertia::render('admin/reviews/Index', [
            'versions' => $versions,
            'filters' => [
                'queue' => $queue,
                'type' => $filters['type'] ?? null,
                'locale' => $filters['locale'] ?? null,
                'author' => $filters['author'] ?? null,
                'sort' => $sort,
            ],
            'counts' => ContentVersion::query()->whereIn('status', ['in_review', 'scheduled', 'returned'])
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'types' => collect(ContentTypes::all())->map(fn (array $d, string $key) => ['value' => $key, 'label' => $d['label']])->values(),
        ]);
    }

    /**
     * Side-by-side comparison of a version with the live record.
     */
    public function show(Request $request, ContentVersion $version): Response
    {
        $version->load(['author:id,name', 'reviewer:id,name']);
        $model = $version->versionable;
        abort_if($model === null, 404);
        $type = (string) ContentTypes::keyFor($model);

        $published = ContentVersion::query()
            ->where('versionable_type', $version->versionable_type)->where('versionable_id', $version->versionable_id)
            ->where('locale', $version->locale)->whereNotNull('published_at')
            ->with('reviewer:id,name')->orderByDesc('version')->limit(15)->get()
            ->map(fn (ContentVersion $v) => [
                'id' => $v->id,
                'version' => $v->version,
                'status' => $v->status->value,
                'status_label' => $v->status->label(),
                'published_at' => $v->published_at?->toIso8601String(),
                'reviewer' => $v->reviewer?->name,
                'change_summary' => $v->change_summary,
            ]);

        return Inertia::render('admin/reviews/Show', [
            'version' => $this->row($version, $request->user()->id) + [
                'data' => $version->data,
                'review_note' => $version->review_note,
                'reviewer' => $version->reviewer?->name,
                'reviewed_at' => $version->reviewed_at?->toIso8601String(),
                'published_at' => $version->published_at?->toIso8601String(),
            ],
            'diff' => $this->catalog->diff($model, $version->data ?? [], $version->locale),
            'readiness' => $this->catalog->readinessIssues($type, array_merge($this->catalog->liveValues($model, $version->locale), $version->data ?? []), $version->locale),
            'englishValues' => $version->locale === 'en' ? null : $this->catalog->liveValues($model, 'en'),
            'published' => $published,
            'checklist' => collect(ApproveVersionRequest::CHECKLIST)->map(fn (string $label, string $key) => compact('key', 'label'))->values(),
            'record' => [
                'type' => $type,
                'id' => $model->getKey(),
                'status' => $model->getAttribute('status'),
                'title' => $model->getAttribute(ContentTypes::get($type)['title']),
            ],
        ]);
    }

    /**
     * Approve and publish now or at a scheduled time.
     */
    public function approve(ApproveVersionRequest $request, ContentVersion $version): RedirectResponse
    {
        $scheduleAt = $request->validated('schedule_at') ? Carbon::parse($request->validated('schedule_at'))->toDateTimeString() : null;
        $version = $this->publisher->approve($version, $request->user(), $request->validated('note'), $scheduleAt);
        $model = $version->versionable;

        AuditEvent::record('content.review_checklist', $model, null, ['version' => $version->version, 'checklist' => $request->validated('checklist')]);

        if ($model instanceof Temple && $version->status === ContentStatus::Published) {
            $model->forceFill(['last_checked_at' => now()])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $version->status === ContentStatus::Scheduled
            ? 'Approved and scheduled for '.$version->scheduled_for?->timezone('Asia/Kolkata')->format('j M Y, g:i A').' IST.'
            : 'Approved and published.']);

        return to_route('admin.reviews.index');
    }

    /**
     * Return to the author with a required reason.
     */
    public function returnToAuthor(Request $request, ContentVersion $version): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];
        $this->publisher->returnToAuthor($version, $request->user(), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Returned to the author with your reason.']);

        return to_route('admin.reviews.index');
    }

    /**
     * Restore a previously published version as a new published version.
     */
    public function rollback(Request $request, ContentVersion $version): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];

        if ($version->published_at === null) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only previously published versions can be restored.');
        }

        $restored = $this->publisher->rollback($version, $request->user(), $reason);
        $type = (string) ContentTypes::keyFor($restored->versionable);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Restored v'.$version->version.' as v'.$restored->version.'.']);

        return to_route('admin.content.edit', ['type' => $type, 'id' => $restored->versionable_id, 'locale' => $restored->locale === 'en' ? null : $restored->locale]);
    }

    /**
     * Queue row projection.
     *
     * @return array<string, mixed>
     */
    private function row(ContentVersion $version, int $viewerId): array
    {
        $model = $version->versionable;
        $type = $model ? (string) ContentTypes::keyFor($model) : null;

        return [
            'id' => $version->id,
            'type' => $type,
            'type_label' => $type ? ContentTypes::get($type)['label'] : 'Removed record',
            'record_id' => $version->versionable_id,
            'title' => $model && $type ? ($version->data[ContentTypes::get($type)['title']] ?? $model->getAttribute(ContentTypes::get($type)['title'])) : null,
            'version' => $version->version,
            'locale' => $version->locale,
            'status' => $version->status->value,
            'status_label' => $version->status->label(),
            'author' => $version->author?->name,
            'is_own' => $version->author_id === $viewerId,
            'change_summary' => $version->change_summary,
            'submitted_at' => $version->submitted_at?->toIso8601String(),
            'scheduled_for' => $version->scheduled_for?->toIso8601String(),
            'age_hours' => $version->submitted_at ? (int) $version->submitted_at->diffInHours(now()) : null,
        ];
    }
}
