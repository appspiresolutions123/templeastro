<?php

namespace App\Http\Controllers\Admin\Pilgrimage;

use App\Enums\ProviderType;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Pilgrimage\Concerns\PresentsPackages;
use App\Http\Requests\Pilgrimage\PackageRequest;
use App\Models\City;
use App\Models\PartnerSubmission;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\PilgrimageTrip;
use App\Models\Provider;
use App\Models\Temple;
use App\Services\Pilgrimage\OperatorCompliance;
use App\Services\Pilgrimage\PilgrimageDepartures;
use App\Services\Pilgrimage\PilgrimagePackages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pilgrimage packages (permission pilgrimage.manage): list with filters, create for an operator,
 * edit directly (audited), publish once the operator is verified, and manage departures.
 */
class PackageController extends Controller
{
    use FlashesToasts, PaginatesLists, PresentsPackages;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PilgrimagePackages $packages) {}

    /**
     * Package list with shareable filters, sorting and rows per page. Unknown filter
     * values are dropped rather than rejected so shared links keep working.
     */
    public function index(Request $request): Response
    {
        $string = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $id = fn (string $key): string => ctype_digit($string($key)) ? $string($key) : '';

        $filters = [
            'status' => array_key_exists($string('status'), PilgrimagePackage::STATUSES) ? $string('status') : '',
            'operator' => $id('operator'),
            'temple' => $id('temple'),
            'city' => $id('city'),
            'sort' => $this->sortValue($request, ['title', 'status', 'updated']),
            'q' => mb_substr($string('q'), 0, 120),
        ];

        $query = PilgrimagePackage::query()
            ->with(['operator.operatorProfile', 'temples', 'departures' => fn ($q) => $q->open()])
            ->withCount('departures')
            ->when($filters['status'], fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['operator'], fn (Builder $q, string $id) => $q->where('provider_id', (int) $id))
            ->when($filters['temple'], fn (Builder $q, string $id) => $q->whereHas('temples', fn (Builder $t) => $t->whereKey((int) $id)))
            ->when($filters['city'], fn (Builder $q, string $id) => $q->whereJsonContains('departure_city_ids', (int) $id))
            ->when($filters['q'], fn (Builder $q, string $term) => $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%'));

        $sorted = $this->applySort($query, $filters['sort'], [
            'title' => 'title',
            'status' => 'status',
            'updated' => 'updated_at',
        ]);

        if (! $sorted) {
            $query->orderByRaw("case status when 'published' then 0 when 'draft' then 1 when 'paused' then 2 else 3 end")->orderBy('title');
        }

        $packages = $query->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (PilgrimagePackage $package) => $this->packageRow($package));

        return Inertia::render('admin/pilgrimages/Index', [
            'packages' => $packages,
            'filters' => $filters,
            'options' => [
                'statuses' => collect(PilgrimagePackage::STATUSES)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
                'operators' => $this->operatorOptions(),
                'temples' => Temple::query()->whereIn('id', DB::table('pilgrimage_package_temple')->select('temple_id'))->orderBy('name')->get(['id', 'name'])->map(fn (Temple $t) => ['value' => (string) $t->id, 'label' => $t->name])->values(),
                'cities' => City::query()->orderBy('name')->get(['id', 'name'])->map(fn (City $c) => ['value' => (string) $c->id, 'label' => $c->name])->values(),
            ],
            'counts' => [
                'published' => PilgrimagePackage::query()->where('status', 'published')->count(),
                'draft' => PilgrimagePackage::query()->where('status', 'draft')->count(),
                'paused' => PilgrimagePackage::query()->where('status', 'paused')->count(),
                'pending_proposals' => PartnerSubmission::query()->pending()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->count(),
                'open_departures' => PilgrimageDeparture::query()->open()->count(),
            ],
        ]);
    }

    /**
     * New package form.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('admin/pilgrimages/Form', [
            'package' => null,
            'options' => [...$this->packageOptions(), 'operators' => $this->operatorOptions()],
            'departures' => [],
            'operator' => null,
            'stats' => null,
            'presetOperator' => $request->integer('operator') ?: null,
        ]);
    }

    /**
     * Create a package for an operator (saved as a draft).
     */
    public function store(PackageRequest $request): RedirectResponse
    {
        $operator = Provider::query()->where('type', ProviderType::TourOperator)->findOrFail((int) $request->validated('provider_id'));
        $package = $this->packages->save(null, $operator, $request->payload(), $request->user());
        $this->toast('Package saved as a draft. Add departures, then publish it.');

        return to_route('admin.pilgrimages.show', $package);
    }

    /**
     * Package detail and edit form with departures and the operator's verification.
     */
    public function show(PilgrimagePackage $package, PilgrimageDepartures $departures, OperatorCompliance $compliance): Response
    {
        $package->load(['operator.operatorProfile', 'departures.departureCity']);
        $operator = $package->operator;

        return Inertia::render('admin/pilgrimages/Form', [
            'package' => [...$this->packageValues($package), 'visible' => $package->isVisible(), 'operator_ready' => $package->operatorReady(), 'public_url' => '/en/pilgrimages/'.$package->slug],
            'options' => [...$this->packageOptions(), 'operators' => $this->operatorOptions()],
            'departures' => $package->departures->map(fn (PilgrimageDeparture $d) => [
                ...$d->toSummary(),
                'taken' => $departures->committedSeats($d),
                'requests_count' => $d->trips()->count(),
            ])->values()->all(),
            'operator' => $operator ? [
                'id' => $operator->id,
                'name' => $operator->name,
                'verification_label' => $operator->verification_status->label(),
                'bookable' => $operator->isBookable(),
                'compliance' => $compliance->profile($operator)->toSummary(),
            ] : null,
            'stats' => [
                'trips' => PilgrimageTrip::query()->where('pilgrimage_package_id', $package->id)->count(),
                'pending_proposal' => PartnerSubmission::query()->pending()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->where('subject_id', $package->id)->value('id'),
            ],
            'presetOperator' => null,
        ]);
    }

    /**
     * Save admin edits directly.
     */
    public function update(PackageRequest $request, PilgrimagePackage $package): RedirectResponse
    {
        $this->packages->save($package, $package->operator, $request->payload(), $request->user());

        return $this->backWithToast('Package saved.');
    }

    /**
     * Publish, pause or archive.
     */
    public function status(Request $request, PilgrimagePackage $package): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(PilgrimagePackage::STATUSES))],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->packages->setStatus($package, $data['status'], $request->user(), $data['reason'] ?? null);

        return $this->backWithToast('Package is now '.strtolower(PilgrimagePackage::STATUSES[$data['status']]).'.');
    }

    /**
     * Tour operators as select options.
     *
     * @return list<array{value: string, label: string}>
     */
    private function operatorOptions(): array
    {
        return Provider::query()->where('type', ProviderType::TourOperator)->orderBy('name')->get(['id', 'name'])
            ->map(fn (Provider $p) => ['value' => (string) $p->id, 'label' => $p->name])->values()->all();
    }
}
