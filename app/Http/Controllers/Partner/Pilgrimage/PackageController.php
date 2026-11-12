<?php

namespace App\Http\Controllers\Partner\Pilgrimage;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Http\Controllers\Partner\Pilgrimage\Concerns\PresentsPackages;
use App\Http\Requests\Pilgrimage\PackageRequest;
use App\Models\PartnerSubmission;
use App\Models\PilgrimagePackage;
use App\Models\Provider;
use App\Models\Temple;
use App\Services\Partners\PartnerPortal;
use App\Services\Partners\PartnerSubmissions;
use App\Services\Pilgrimage\OperatorCompliance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A tour operator's pilgrimage packages. New packages and edits are proposals that an admin
 * approves (PartnerSubmissions); the live package stays unchanged until then.
 */
class PackageController extends Controller
{
    use InteractsWithPartner, PresentsPackages, ReadsListFilters;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PartnerPortal $portal) {}

    /**
     * Packages (filtered by search, status and temple), proposals awaiting review and the compliance record.
     */
    public function index(Request $request, OperatorCompliance $compliance): Response
    {
        $provider = $this->partner($request);
        $open = $this->openSubmissions($provider);
        $filters = $this->listFilters($request, [
            'q' => ['string', 'max:80'],
            'status' => [Rule::in([...array_keys(PilgrimagePackage::STATUSES), 'pending'])],
            'temple' => ['integer', 'min:1'],
        ]);

        $packages = $provider->packages()
            ->with(['temples', 'operator.operatorProfile', 'departures' => fn ($q) => $q->open()])
            ->withCount('departures')
            ->when($filters['q'] !== '', fn ($q) => $q->where('title', 'like', '%'.$filters['q'].'%'))
            ->when($filters['temple'] !== '', fn ($q) => $q->whereHas('temples', fn ($q) => $q->whereKey((int) $filters['temple'])))
            ->when(! in_array($filters['status'], ['', 'pending'], true), fn ($q) => $q->where('status', $filters['status']))
            ->orderBy('title')->get()
            ->map(fn (PilgrimagePackage $package) => [
                ...$this->packageRow($package),
                'pending' => ($s = $open->first(fn (PartnerSubmission $s) => (int) $s->subject_id === $package->id && $s->status === 'pending')) ? $this->portal->submissionRow($s) : null,
                'rejected' => ($s = $open->first(fn (PartnerSubmission $s) => (int) $s->subject_id === $package->id && $s->status === 'rejected')) ? $this->portal->submissionRow($s) : null,
            ])
            ->when($filters['status'] === 'pending', fn ($rows) => $rows->filter(fn (array $row) => $row['pending'] !== null));

        return Inertia::render('partner/pilgrimage/Packages', [
            'filters' => $filters,
            'total' => $provider->packages()->count(),
            'temples' => Temple::query()->whereIn('id', DB::table('pilgrimage_package_temple')->whereIn('pilgrimage_package_id', $provider->packages()->select('id'))->select('temple_id'))->orderBy('name')->get()
                ->map(fn (Temple $temple) => ['value' => $temple->id, 'label' => (string) $temple->translated('name')])
                ->values()->all(),
            'packages' => $packages->values()->all(),
            'proposed' => $open->whereNull('subject_id')
                ->filter(fn (PartnerSubmission $submission) => in_array($filters['status'], ['', 'pending'], true) && $filters['temple'] === ''
                    && ($filters['q'] === '' || str_contains(mb_strtolower((string) ($submission->data['title'] ?? '')), mb_strtolower($filters['q']))))
                ->map(fn (PartnerSubmission $submission) => $this->portal->submissionRow($submission, (string) ($submission->data['title'] ?? '')))
                ->values()->all(),
            'compliance' => $compliance->profile($provider)->toSummary(),
        ]);
    }

    /**
     * New package form.
     */
    public function create(Request $request): Response
    {
        return $this->form(null, null);
    }

    /**
     * Propose a new package.
     */
    public function store(PackageRequest $request, PartnerSubmissions $submissions): RedirectResponse
    {
        $data = $request->payload();
        $submissions->submit($this->partner($request), $request->user(), PartnerSubmission::SUBJECT_PACKAGE, null, 'create', $data, 'New package: '.$data['title']);

        return $this->redirectWithToast('/partner/packages', __('Package sent for approval. Devotees see it once an admin approves it and your operator details are verified.'));
    }

    /**
     * Edit form for one of the operator's packages.
     */
    public function edit(Request $request, PilgrimagePackage $package): Response
    {
        $provider = $this->partner($request);
        $this->ensureOwned($provider, $package);
        $pending = $provider->submissions()->pending()->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->where('subject_id', $package->id)->latest('id')->first();

        return $this->form($package, $pending);
    }

    /**
     * Propose changes; only changed fields are sent.
     */
    public function update(PackageRequest $request, PilgrimagePackage $package, PartnerSubmissions $submissions): RedirectResponse
    {
        $provider = $this->partner($request);
        $this->ensureOwned($provider, $package);

        $current = $this->packageValues($package);
        $currentPayload = [
            ...$current,
            'price_adult_minor' => $package->price_adult_minor,
            'price_child_minor' => $package->price_child_minor,
            'itinerary' => $package->itinerary ?? [],
        ];
        $proposal = $request->payload();
        $translations = $proposal['translations'] ?? null;
        unset($proposal['translations']);

        $changes = array_filter($proposal, fn ($value, string $key) => $value != ($currentPayload[$key] ?? null), ARRAY_FILTER_USE_BOTH);

        if ($request->telugu() != array_map(fn ($v) => $v ?: null, $current['te'])) {
            $changes['translations'] = $translations ?? ['te' => [...$request->telugu(), 'approved' => true]];
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['title' => __('Nothing has changed. Edit a field before sending it for approval.')]);
        }

        $submissions->submit($provider, $request->user(), PartnerSubmission::SUBJECT_PACKAGE, $package->id, 'update', $changes, 'Package update: '.$package->title);

        return $this->redirectWithToast('/partner/packages', __('Changes sent for approval. Devotees keep seeing the current version until an admin approves them.'));
    }

    /**
     * Render the package form.
     */
    private function form(?PilgrimagePackage $package, ?PartnerSubmission $pending): Response
    {
        return Inertia::render('partner/pilgrimage/PackageForm', [
            'package' => $package ? $this->packageValues($package) : null,
            'pending' => $pending ? $this->portal->submissionRow($pending) : null,
            'options' => $this->packageOptions(),
        ]);
    }

    /**
     * Operators edit only their own packages.
     */
    private function ensureOwned(Provider $provider, PilgrimagePackage $package): void
    {
        abort_unless((int) $package->provider_id === $provider->id, 404);
    }

    /**
     * Pending and recently returned package proposals.
     *
     * @return Collection<int, PartnerSubmission>
     */
    private function openSubmissions(Provider $provider): Collection
    {
        return $provider->submissions()
            ->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)
            ->where(fn ($query) => $query->where('status', 'pending')
                ->orWhere(fn ($query) => $query->where('status', 'rejected')->where('reviewed_at', '>=', now()->subDays(30))))
            ->latest('id')
            ->get();
    }
}
