<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Enums\Permission;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Editorial\MapImportColumnsRequest;
use App\Http\Requests\Admin\Editorial\StoreImportRequest;
use App\Models\AuditEvent;
use App\Models\DataImport;
use App\Services\Editorial\ImportProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Staged Panchangam and festival imports with per-row validation and reviewer publication (AD S14).
 */
class ImportController extends Controller
{
    use PaginatesLists;

    public function __construct(private ImportProcessor $processor) {}

    /**
     * Import history.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(ImportProcessor::TYPES))],
            'status' => ['nullable', Rule::in(['open', 'mapping', 'staged', 'in_review', 'published', 'rejected', 'discarded'])],
            'issues' => ['nullable', Rule::in(['errors'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $sort = $this->sortValue($request, ['uploaded', 'name']);

        $imports = DataImport::query()
            ->with(['creator:id,name', 'reviewer:id,name'])
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when(($filters['status'] ?? null) === 'open', fn ($q) => $q->whereIn('status', ['mapping', 'staged', 'in_review']))
            ->when(($filters['status'] ?? 'open') !== 'open', fn ($q) => $q->where('status', $filters['status']))
            ->when(($filters['issues'] ?? null) === 'errors', fn ($q) => $q->where('status', '!=', 'mapping')->whereColumn('valid_count', '<', 'row_count'))
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where('original_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%'))
            ->tap(fn ($q) => $this->applySort($q, $sort, ['uploaded' => 'id', 'name' => 'original_name']))
            ->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString()
            ->through(fn (DataImport $import) => $this->summary($import));

        $statusCounts = DataImport::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('admin/imports/Index', [
            'imports' => $imports,
            'filters' => [
                'type' => $filters['type'] ?? null,
                'status' => $filters['status'] ?? null,
                'issues' => $filters['issues'] ?? null,
                'q' => $filters['q'] ?? null,
                'sort' => $sort,
            ],
            'counts' => [
                'open' => (int) (($statusCounts['mapping'] ?? 0) + ($statusCounts['staged'] ?? 0) + ($statusCounts['in_review'] ?? 0)),
                'in_review' => (int) ($statusCounts['in_review'] ?? 0),
            ],
            'types' => collect(ImportProcessor::TYPES)->map(fn (array $d, string $key) => [
                'value' => $key,
                'label' => $key === 'panchangam' ? 'Panchangam days' : 'Festival occurrences',
                'columns' => $d['columns'],
                'required' => $d['required'],
            ])->values(),
        ]);
    }

    /**
     * Upload and stage a CSV.
     */
    public function store(StoreImportRequest $request): RedirectResponse
    {
        $import = $this->processor->stage($request->file('file'), $request->validated('type'), $request->user());

        if ($import->status === 'mapping') {
            Inertia::flash('toast', ['type' => 'info', 'message' => "The file's columns differ from the template. Match each field to a column to continue."]);

            return to_route('admin.imports.show', $import);
        }

        $this->flashStaged($import);

        return to_route('admin.imports.show', $import);
    }

    /**
     * Confirm the field mapping for an upload whose headers did not match the template, then validate it.
     */
    public function map(MapImportColumnsRequest $request, DataImport $import): RedirectResponse
    {
        $this->processor->applyMapping($import, $request->validated('columns'), $request->user());
        $this->flashStaged($import);

        return to_route('admin.imports.show', $import);
    }

    /**
     * Preview table with per-row errors.
     */
    public function show(Request $request, DataImport $import): Response
    {
        $import->load(['creator:id,name', 'reviewer:id,name']);
        $filter = $request->query('rows') === 'errors' ? 'errors' : 'all';
        $rows = collect($import->rows ?? []);

        return Inertia::render('admin/imports/Show', [
            'import' => $this->summary($import),
            'columns' => ImportProcessor::TYPES[$import->type]['columns'],
            'mapping' => $this->processor->mappingStep($import),
            'rows' => ($filter === 'errors' ? $rows->filter(fn (array $r) => $r['errors'] !== []) : $rows)->take(500)->values(),
            'rowFilter' => $filter,
            'history' => AuditEvent::query()->where('subject_type', 'DataImport')->where('subject_id', (string) $import->id)
                ->with('actor:id,name')->orderBy('id')->get()
                ->map(fn (AuditEvent $e) => ['action' => $e->action, 'actor' => $e->actor?->name, 'reason' => $e->reason, 'meta' => $e->meta, 'at' => $e->created_at?->toIso8601String()]),
            'can' => [
                'submit' => $import->status === 'staged' && $import->valid_count > 0,
                'map' => in_array($import->status, ['mapping', 'staged'], true) && ($import->mapping['mode'] ?? 'exact') !== 'exact',
                'publish' => $import->status === 'in_review' && $request->user()->hasPermission(Permission::ReviewContent) && $import->created_by !== $request->user()->id,
                'is_creator' => $import->created_by === $request->user()->id,
            ],
        ]);
    }

    /**
     * Download a CSV template.
     */
    public function template(string $type): HttpResponse
    {
        return response($this->processor->template($type), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"temple-astro-{$type}-template.csv\"",
        ]);
    }

    /**
     * Download the per-row error report.
     */
    public function errors(DataImport $import): HttpResponse
    {
        return response($this->processor->errorReport($import), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"import-{$import->id}-errors.csv\"",
        ]);
    }

    /**
     * Send the staged import to a reviewer.
     */
    public function submit(Request $request, DataImport $import): RedirectResponse
    {
        $this->processor->submit($import, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Submitted for review. Only valid rows can be published.']);

        return to_route('admin.imports.show', $import);
    }

    /**
     * Publish the valid rows (reviewer, not the uploader).
     */
    public function publish(Request $request, DataImport $import): RedirectResponse
    {
        $request->validate(['confirm_source' => ['accepted']], ['confirm_source.accepted' => 'Confirm the source permission and sample records were checked.']);
        $count = $this->processor->publish($import, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Published {$count} rows. Invalid rows were not published."]);

        return to_route('admin.imports.show', $import);
    }

    /**
     * Reject a submitted import with a reason.
     */
    public function reject(Request $request, DataImport $import): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];

        if ($import->status !== 'in_review') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only imports in review can be rejected.');
        }

        $import->update(['status' => 'rejected', 'reviewed_by' => $request->user()->id]);
        AuditEvent::record('import.rejected', $import, $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Import rejected. Nothing was published.']);

        return to_route('admin.imports.show', $import);
    }

    /**
     * Discard a staged import.
     */
    public function destroy(DataImport $import): RedirectResponse
    {
        if (! in_array($import->status, ['mapping', 'staged'], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only staged imports can be discarded.');
        }

        $import->update(['status' => 'discarded']);
        AuditEvent::record('import.discarded', $import);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Import discarded.']);

        return to_route('admin.imports.index');
    }

    /**
     * Toast with the validation outcome of a staged import.
     */
    private function flashStaged(DataImport $import): void
    {
        $invalid = $import->row_count - $import->valid_count;

        Inertia::flash('toast', [
            'type' => $invalid ? 'warning' : 'success',
            'message' => "Staged {$import->row_count} rows: {$import->valid_count} valid, {$invalid} with errors.",
        ]);
    }

    /**
     * Import projection.
     *
     * @return array<string, mixed>
     */
    private function summary(DataImport $import): array
    {
        return [
            'id' => $import->id,
            'type' => $import->type,
            'type_label' => $import->type === 'panchangam' ? 'Panchangam days' : 'Festival occurrences',
            'original_name' => $import->original_name,
            'status' => $import->status,
            'row_count' => $import->row_count,
            'valid_count' => $import->valid_count,
            'invalid_count' => $import->status === 'mapping' ? 0 : $import->row_count - $import->valid_count,
            'replacements' => collect($import->rows ?? [])->where('action', 'new_version')->where('errors', [])->count(),
            'creator' => $import->creator?->name,
            'reviewer' => $import->reviewer?->name,
            'created_at' => $import->created_at?->toIso8601String(),
            'published_at' => $import->published_at?->toIso8601String(),
        ];
    }
}
