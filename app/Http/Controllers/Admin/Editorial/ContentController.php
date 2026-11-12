<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Enums\ContentStatus;
use App\Enums\Permission;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\PageController;
use App\Http\Requests\Admin\Editorial\SaveContentDraftRequest;
use App\Http\Requests\Admin\Editorial\StoreContentRequest;
use App\Models\Article;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\City;
use App\Models\ContentVersion;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\HelpArticle;
use App\Models\LibraryCategory;
use App\Models\PolicyVersion;
use App\Models\Service;
use App\Models\Temple;
use App\Services\Content\ContentPublisher;
use App\Services\Content\ContentTypes;
use App\Services\Editorial\ContentCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Typed content list and structured editor (AD S10–S11, REQ AD05).
 */
class ContentController extends Controller
{
    use PaginatesLists, StreamsCsv;

    public function __construct(private ContentCatalog $catalog, private ContentPublisher $publisher) {}

    /**
     * Unified content list with filters in the query string.
     */
    public function index(Request $request): Response
    {
        $editable = $request->user()->editableContentTypes();

        $filters = $request->validate([
            'type' => ['nullable', Rule::in($editable)],
            'status' => ['nullable', Rule::in(['draft', 'in_review', 'returned', 'scheduled', 'published', 'archived', 'superseded'])],
            'locale' => ['nullable', Rule::in(['te', 'te_missing'])],
            'review' => ['nullable', Rule::in(['due'])],
            'mine' => ['nullable', Rule::in(['1'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $sort = $this->sortValue($request, ['title', 'type', 'status', 'updated']);

        $page = $this->catalog->paginate(
            [...$filters, 'mine' => ($filters['mine'] ?? null) ? $request->user()->id : null],
            $this->perPage($request),
            $editable,
            $sort,
        );
        $rows = $this->catalog->decorate(collect($page->items()));

        return Inertia::render('admin/content/Index', [
            'items' => [
                'data' => $rows,
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'links' => $page->linkCollection()->all(),
            ],
            'filters' => [
                'type' => $filters['type'] ?? null,
                'status' => $filters['status'] ?? null,
                'locale' => $filters['locale'] ?? null,
                'review' => $filters['review'] ?? null,
                'mine' => $filters['mine'] ?? null,
                'search' => $filters['search'] ?? null,
                'sort' => $sort,
            ],
            'types' => collect(ContentTypes::editorial())->only($editable)->map(fn (array $d, string $key) => ['value' => $key, 'label' => $d['label']])->values(),
            'scoped' => count($editable) < count(ContentTypes::editorial()),
            'quickViews' => $this->quickViewCounts($editable, $request->user()->id),
            'options' => $this->createOptions(),
        ]);
    }

    /**
     * Audited CSV of the filtered content list (types the viewer may edit only). Columns are
     * titles, statuses and freshness dates; no personal data.
     */
    public function export(Request $request): StreamedResponse
    {
        $editable = $request->user()->editableContentTypes();
        $filters = $request->validate([
            'purpose' => ['required', 'string', 'min:5', 'max:255'],
            'type' => ['nullable', Rule::in($editable)],
            'status' => ['nullable', Rule::in(['draft', 'in_review', 'returned', 'scheduled', 'published', 'archived', 'superseded'])],
            'locale' => ['nullable', Rule::in(['te', 'te_missing'])],
            'review' => ['nullable', Rule::in(['due'])],
            'mine' => ['nullable', Rule::in(['1'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $purpose = $filters['purpose'];
        unset($filters['purpose']);
        $sort = $this->sortValue($request, ['title', 'type', 'status', 'updated']);
        $query = [...$filters, 'mine' => ($filters['mine'] ?? null) ? $request->user()->id : null];
        $perPage = 500;

        $fetch = function (int $page) use ($query, $perPage, $editable, $sort) {
            Paginator::currentPageResolver(fn () => $page);

            return $this->catalog->paginate($query, $perPage, $editable, $sort);
        };

        AuditEvent::record('content.exported', null, $purpose, ['filters' => array_filter($filters), 'rows' => $fetch(1)->total()], $request->user());

        return $this->streamCsv('content-'.now()->format('Ymd-His').'.csv', [
            'type', 'id', 'title', 'slug', 'status', 'live_version', 'pending', 'telugu_approved', 'review_due', 'last_checked', 'updated_at_ist',
        ], function (callable $write) use ($fetch): void {
            $page = 1;

            do {
                $paginator = $fetch($page);

                foreach ($this->catalog->decorate(collect($paginator->items())) as $row) {
                    $write([
                        $row['type_label'],
                        $row['id'],
                        $row['title'],
                        $row['slug'],
                        $row['status'],
                        $row['version'],
                        collect($row['pending'])->map(fn (array $v) => $v['label'].' ('.strtoupper($v['locale']).')')->implode('; '),
                        $row['telugu'] ? 'yes' : 'no',
                        $row['review_due'] ? 'yes' : 'no',
                        $row['checked_at'] ? Carbon::parse($row['checked_at'])->toDateString() : null,
                        $row['updated_at'] ? Carbon::parse($row['updated_at'])->setTimezone('Asia/Kolkata')->format('Y-m-d H:i') : null,
                    ]);
                }

                $page++;
            } while ($page <= $paginator->lastPage());
        });
    }

    /**
     * Counts for the list's quick views: the viewer's open drafts and records with a
     * version in review, returned or scheduled (types the viewer may edit only).
     *
     * @param  list<string>  $editable
     * @return array{mine: int, in_review: int, returned: int, scheduled: int}
     */
    private function quickViewCounts(array $editable, int $userId): array
    {
        $morphs = collect($editable)->map(fn (string $type) => $this->catalog->morphClass($type))->all();
        $distinct = fn ($query): int => $query->whereIn('versionable_type', $morphs)
            ->distinct()->get(['versionable_type', 'versionable_id'])->count();

        return [
            'mine' => $distinct(ContentVersion::query()->where('author_id', $userId)->whereIn('status', [ContentStatus::Draft, ContentStatus::Returned])),
            'in_review' => $distinct(ContentVersion::query()->where('status', ContentStatus::InReview)),
            'returned' => $distinct(ContentVersion::query()->where('status', ContentStatus::Returned)),
            'scheduled' => $distinct(ContentVersion::query()->where('status', ContentStatus::Scheduled)),
        ];
    }

    /**
     * Create the base record in draft and open the editor.
     */
    public function store(StoreContentRequest $request, string $type): RedirectResponse
    {
        $model = $this->catalog->createBase($type, $request->validated(), $request->user());
        AuditEvent::record('content.created', $model, null, ['type' => $type]);
        Inertia::flash('toast', ['type' => 'success', 'message' => ContentTypes::get($type)['label'].' draft created.']);

        return to_route('admin.content.edit', ['type' => $type, 'id' => $model->getKey()]);
    }

    /**
     * Structured editor with locale tabs, preview and history.
     */
    public function edit(Request $request, string $type, int $id): Response
    {
        $model = $this->catalog->find($type, $id);
        $user = $request->user();
        $locale = $request->query('locale') === 'te' ? 'te' : 'en';
        $morph = $model->getMorphClass();

        $versions = ContentVersion::query()
            ->where('versionable_type', $morph)->where('versionable_id', $model->getKey())
            ->with(['author:id,name', 'reviewer:id,name'])
            ->orderByDesc('version')->orderByDesc('id')
            ->limit(30)->get();

        $draft = $versions->first(fn (ContentVersion $v) => $v->locale === $locale
            && $v->author_id === $user->id
            && in_array($v->status, [ContentStatus::Draft, ContentStatus::Returned], true));

        // After submitting, the author keeps seeing what they sent for review rather than the live text.
        $submitted = $draft === null ? $versions->first(fn (ContentVersion $v) => $v->locale === $locale
            && $v->author_id === $user->id
            && in_array($v->status, [ContentStatus::InReview, ContentStatus::Scheduled], true)) : null;

        $values = $draft?->data ?? $submitted?->data ?? $this->catalog->liveValues($model, $locale);
        $definition = ContentTypes::get($type);

        return Inertia::render('admin/content/Edit', [
            'type' => $type,
            'typeLabel' => $definition['label'],
            'translatable' => $definition['translatable'],
            'locale' => $locale,
            'record' => $this->recordSummary($type, $model),
            'values' => $values,
            'englishValues' => $locale === 'en' ? null : $this->catalog->liveValues($model, 'en'),
            'draft' => $draft ? $this->versionSummary($draft) : null,
            'pending' => $versions
                ->filter(fn (ContentVersion $v) => $v->locale === $locale && in_array($v->status, [ContentStatus::InReview, ContentStatus::Scheduled], true))
                ->map(fn (ContentVersion $v) => $this->versionSummary($v))->values(),
            'otherDrafts' => $versions->filter(fn (ContentVersion $v) => $v->locale === $locale && $v->author_id !== $user->id
                && in_array($v->status, [ContentStatus::Draft, ContentStatus::Returned], true))->count(),
            'history' => $versions->map(fn (ContentVersion $v) => $this->versionSummary($v) + [
                'changes' => collect($this->catalog->diff($model, $v->data ?? [], $v->locale))->where('changed', true)->values(),
            ])->values(),
            'readiness' => $this->catalog->readinessIssues($type, array_merge($this->catalog->liveValues($model, $locale), $values), $locale),
            'occurrences' => $model instanceof Festival ? $this->occurrences($model) : null,
            'options' => $this->editorOptions($type, $model),
            'can' => [
                'review' => $user->hasPermission(Permission::ReviewContent),
            ],
        ]);
    }

    /**
     * Save the author's working draft for the locale.
     */
    public function update(SaveContentDraftRequest $request, string $type, int $id): RedirectResponse
    {
        $model = $this->catalog->find($type, $id);
        $locale = $request->validated('locale');

        $version = $this->publisher->saveDraft($model, $request->draftData(), $request->user(), $locale, $request->validated('change_summary'));
        AuditEvent::record('content.draft_saved', $model, null, ['version' => $version->version, 'locale' => $locale]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved (v'.$version->version.', '.strtoupper($locale).').']);

        return to_route('admin.content.edit', ['type' => $type, 'id' => $id, 'locale' => $locale === 'en' ? null : $locale]);
    }

    /**
     * Send the author's draft to the review queue.
     */
    public function submit(Request $request, string $type, int $id): RedirectResponse
    {
        $model = $this->catalog->find($type, $id);
        $locale = $request->validate(['locale' => ['required', Rule::in(array_keys(config('temple.locales')))]])['locale'];

        $draft = ContentVersion::query()
            ->where('versionable_type', $model->getMorphClass())->where('versionable_id', $model->getKey())
            ->where('locale', $locale)->where('author_id', $request->user()->id)
            ->whereIn('status', [ContentStatus::Draft, ContentStatus::Returned])
            ->latest('id')->first();

        if ($draft === null) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Save a draft before submitting it for review.');
        }

        $issues = $this->catalog->readinessIssues($type, array_merge($this->catalog->liveValues($model, $locale), $draft->data ?? []), $locale);

        if ($issues !== []) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Not ready for review: '.implode(' ', $issues));
        }

        $this->publisher->submit($draft, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Submitted for review. Another reviewer must approve it.']);

        return to_route('admin.content.edit', ['type' => $type, 'id' => $id, 'locale' => $locale === 'en' ? null : $locale]);
    }

    /**
     * Withdraw a live record with a reason (history is kept).
     */
    public function unpublish(Request $request, string $type, int $id): RedirectResponse
    {
        $model = $this->catalog->find($type, $id);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];

        if ($model->getAttribute('status') !== 'published') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only published content can be unpublished.');
        }

        $this->publisher->unpublish($model, $request->user(), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unpublished. The record stays in history.']);

        return to_route('admin.content.edit', ['type' => $type, 'id' => $id]);
    }

    /**
     * Header summary of a record.
     *
     * @return array<string, mixed>
     */
    private function recordSummary(string $type, Model $model): array
    {
        $title = ContentTypes::get($type)['title'];
        $translations = $model->getAttribute('translations') ?? [];

        return [
            'id' => $model->getKey(),
            'title' => $model->getAttribute($title),
            'slug' => $model->getAttribute('slug'),
            'status' => $model->getAttribute('status'),
            'version' => $model instanceof PolicyVersion ? $model->version : null,
            'effective_at' => $model instanceof PolicyVersion ? $model->effective_at?->toIso8601String() : null,
            'updated_at' => $model->getAttribute('updated_at')?->toIso8601String(),
            'telugu_approved' => (bool) ($translations['te']['approved'] ?? false),
            'public_path' => match ($type) {
                'temple' => '/en/temples/'.$model->getAttribute('slug'),
                'article' => '/en/dharma/'.$model->getAttribute('slug'),
                'help' => '/en/help/'.$model->getAttribute('slug'),
                'policy' => '/en/policies/'.$model->getAttribute('slug'),
                'page' => '/en/'.(in_array($model->getAttribute('slug'), PageController::BUILT_IN, true) ? '' : 'pages/').$model->getAttribute('slug'),
                default => '/en/festivals',
            },
        ];
    }

    /**
     * Compact version summary.
     *
     * @return array<string, mixed>
     */
    private function versionSummary(ContentVersion $version): array
    {
        return [
            'id' => $version->id,
            'version' => $version->version,
            'locale' => $version->locale,
            'status' => $version->status->value,
            'status_label' => $version->status->label(),
            'change_summary' => $version->change_summary,
            'review_note' => $version->review_note,
            'author' => $version->author?->name,
            'author_id' => $version->author_id,
            'reviewer' => $version->reviewer?->name,
            'submitted_at' => $version->submitted_at?->toIso8601String(),
            'reviewed_at' => $version->reviewed_at?->toIso8601String(),
            'scheduled_for' => $version->scheduled_for?->toIso8601String(),
            'published_at' => $version->published_at?->toIso8601String(),
            'updated_at' => $version->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Occurrence rows for a festival.
     *
     * @return list<array<string, mixed>>
     */
    private function occurrences(Festival $festival): array
    {
        return $festival->occurrences()->with('reviewer:id,name')->orderByDesc('year')->orderBy('starts_on')->get()
            ->map(fn (FestivalOccurrence $o) => [
                'id' => $o->id,
                'year' => $o->year,
                'region' => $o->region,
                'convention' => $o->convention,
                'starts_on' => $o->starts_on?->toDateString(),
                'ends_on' => $o->ends_on?->toDateString(),
                'timing_note' => $o->timing_note,
                'sources' => $o->sources ?? [],
                'is_primary' => $o->is_primary,
                'status' => $o->status,
                'reviewer' => $o->reviewer?->name,
                'reviewed_at' => $o->reviewed_at?->toIso8601String(),
                'created_by' => $this->occurrenceAuthorId($o),
            ])->all();
    }

    /**
     * Who last changed an occurrence (from the audit log).
     */
    private function occurrenceAuthorId(FestivalOccurrence $occurrence): ?int
    {
        return AuditEvent::query()->where('subject_type', 'FestivalOccurrence')->where('subject_id', (string) $occurrence->id)
            ->whereIn('action', ['occurrence.created', 'occurrence.updated'])->latest('id')->value('actor_id');
    }

    /**
     * Select options for the create dialog.
     *
     * @return array<string, mixed>
     */
    private function createOptions(): array
    {
        return [
            'cities' => City::query()->orderBy('name')->get(['id', 'name', 'state'])->map(fn (City $c) => ['value' => $c->id, 'label' => $c->name.', '.$c->state]),
            'categories' => LibraryCategory::query()->orderBy('sort')->get(['id', 'name'])->map(fn (LibraryCategory $c) => ['value' => $c->id, 'label' => $c->name]),
            'helpCategories' => collect(HelpArticle::CATEGORIES)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'policySlugs' => collect(PolicyVersion::SLUGS)->map(fn (string $slug) => ['value' => $slug, 'label' => str($slug)->replace('-', ' ')->title()->toString()]),
        ];
    }

    /**
     * Select options for the editor of a type.
     *
     * @return array<string, mixed>
     */
    private function editorOptions(string $type, Model $model): array
    {
        $options = $this->createOptions();

        return match ($type) {
            'temple' => ['cities' => $options['cities'], 'related' => $this->relatedOptions('temples')],
            'festival' => ['related' => $this->relatedOptions('festivals')],
            'article' => ['categories' => $options['categories'], 'related' => $this->relatedOptions('articles')],
            'help' => [
                'helpCategories' => $options['helpCategories'],
                'supportActions' => collect(SaveContentDraftRequest::SUPPORT_ACTIONS)->map(fn (string $v) => ['value' => $v, 'label' => str($v)->replace('_', ' ')->ucfirst()->toString()]),
            ],
            'policy' => [
                'hasTiers' => $model->getAttribute('slug') === 'cancellation-refunds',
                'nextVersion' => (int) PolicyVersion::query()->where('slug', $model->getAttribute('slug'))->max('version') + 1,
                'acceptedBookings' => $this->bookingsOnPolicy($model),
            ],
            default => [],
        };
    }

    /**
     * Records an editor can curate as cross-links ("Related" sections), excluding the record's own type.
     * Unpublished records are listed with a hint because they only appear once published.
     *
     * @return array<string, list<array{value: int, label: string, hint: string|null}>>
     */
    private function relatedOptions(string $except): array
    {
        $option = fn (Model $model, string $label, bool $live, ?string $extra = null) => [
            'value' => (int) $model->getKey(),
            'label' => $label,
            'hint' => $live ? $extra : trim(($extra ? $extra.' · ' : '').'not live'),
        ];

        $all = [
            'temples' => fn () => Temple::query()->with('city:id,name')->orderBy('name')->get(['id', 'name', 'status', 'city_id'])
                ->map(fn (Temple $t) => $option($t, $t->name, $t->status === 'published', $t->city?->name))->all(),
            'festivals' => fn () => Festival::query()->orderBy('name')->get(['id', 'name', 'status'])
                ->map(fn (Festival $f) => $option($f, $f->name, $f->status === 'published'))->all(),
            'services' => fn () => Service::query()->orderBy('domain')->orderBy('title')->get(['id', 'title', 'status', 'domain'])
                ->map(fn (Service $s) => $option($s, $s->title, $s->status === 'published', $s->domain->label()))->all(),
            'articles' => fn () => Article::query()->orderBy('title')->get(['id', 'title', 'status'])
                ->map(fn (Article $a) => $option($a, $a->title, $a->status === 'published'))->all(),
        ];

        return collect($all)->except($except)->map(fn (callable $load) => $load())->all();
    }

    /**
     * Bookings that reference a policy version (kept on their accepted version).
     */
    private function bookingsOnPolicy(Model $policy): int
    {
        return Booking::query()->where('policy_version_id', $policy->getKey())->count();
    }
}
