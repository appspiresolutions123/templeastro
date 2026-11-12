<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PricingType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Http\Requests\Partner\ProposeServiceRequest;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Partners\PartnerPortal;
use App\Services\Partners\PartnerSubmissions;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Services a partner owns (created through the portal) and catalog services they offer.
 * New services and edits are proposals; partners never edit catalog services they do not own.
 */
class ServiceController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PartnerPortal $portal) {}

    /**
     * List owned and offered services with live status and pending changes, filtered by search, status and category.
     */
    public function index(Request $request): Response
    {
        $provider = $this->partner($request);
        $open = $this->openSubmissions($provider);
        $domain = $provider->type->domain();
        $filters = $this->listFilters($request, [
            'q' => ['string', 'max:80'],
            'status' => [Rule::in(['published', 'paused', 'draft', 'archived', 'pending'])],
            'category' => ['integer', 'min:1'],
        ]);

        $narrow = fn ($query) => $query
            ->when($filters['q'] !== '', fn ($q) => $q->where('services.title', 'like', '%'.$filters['q'].'%'))
            ->when($filters['category'] !== '', fn ($q) => $q->where('services.service_category_id', (int) $filters['category']))
            ->when(! in_array($filters['status'], ['', 'pending'], true), fn ($q) => $q->where('services.status', $filters['status']));

        $owned = $narrow($provider->ownedServices()->with('category'))->orderBy('title')->get()
            ->map(fn (Service $service) => [
                ...$this->row($service),
                'pending' => $this->submissionFor($open, PartnerSubmission::SUBJECT_SERVICE, $service->id, 'pending'),
                'rejected' => $this->submissionFor($open, PartnerSubmission::SUBJECT_SERVICE, $service->id, 'rejected'),
            ]);
        $offered = $narrow($provider->services()->with('category'))
            ->where(fn ($query) => $query->whereNull('owner_provider_id')->orWhere('owner_provider_id', '!=', $provider->id))
            ->orderBy('title')->get()
            ->map(fn (Service $service) => [
                ...$this->row($service),
                'personal_price_minor' => $service->pivot?->price_minor,
                'pending' => $this->submissionFor($open, PartnerSubmission::SUBJECT_PRICE, $service->id, 'pending'),
            ]);
        $proposed = $open->where('subject_type', PartnerSubmission::SUBJECT_SERVICE)->whereNull('subject_id')
            ->filter(fn (PartnerSubmission $submission) => in_array($filters['status'], ['', 'pending'], true) && $filters['category'] === ''
                && ($filters['q'] === '' || str_contains(mb_strtolower((string) ($submission->data['title'] ?? '')), mb_strtolower($filters['q']))));

        if ($filters['status'] === 'pending') {
            $owned = $owned->filter(fn (array $row) => $row['pending'] !== null);
            $offered = $offered->filter(fn (array $row) => $row['pending'] !== null);
        }

        return Inertia::render('partner/services/Index', [
            'filters' => $filters,
            'categories' => ServiceCategory::query()->where('domain', $domain->value)->orderBy('sort')->orderBy('name')->get()
                ->map(fn (ServiceCategory $category) => ['value' => $category->id, 'label' => (string) $category->translated('name')])
                ->values()->all(),
            'totals' => [
                'owned' => $provider->ownedServices()->count(),
                'offered' => $provider->services()->where(fn ($query) => $query->whereNull('owner_provider_id')->orWhere('owner_provider_id', '!=', $provider->id))->count(),
            ],
            'owned' => $owned->values()->all(),
            'offered' => $offered->values()->all(),
            'proposed' => $proposed
                ->map(fn (PartnerSubmission $submission) => $this->portal->submissionRow($submission, (string) ($submission->data['title'] ?? '')))
                ->values()->all(),
        ]);
    }

    /**
     * New service form.
     */
    public function create(Request $request): Response
    {
        return $this->form($this->partner($request), null);
    }

    /**
     * Propose a new service.
     */
    public function store(ProposeServiceRequest $request, PartnerSubmissions $submissions): RedirectResponse
    {
        $provider = $this->partner($request);
        $data = $request->proposal();
        $telugu = $request->telugu();

        if (array_filter($telugu) !== []) {
            $data['translations'] = ['te' => [...$telugu, 'approved' => true]];
        }

        $submissions->submit($provider, $request->user(), PartnerSubmission::SUBJECT_SERVICE, null, 'create', $data, 'New service: '.$data['title']);

        return $this->redirectWithToast('/partner/services', __('Service sent for approval. It will appear to devotees once an admin approves it.'));
    }

    /**
     * Edit form for a service the partner owns.
     */
    public function edit(Request $request, Service $service): Response
    {
        $provider = $this->partner($request);
        $this->ensureOwned($provider, $service);

        return $this->form($provider, $service);
    }

    /**
     * Propose changes to an owned service; only changed fields are submitted.
     */
    public function update(ProposeServiceRequest $request, Service $service, PartnerSubmissions $submissions): RedirectResponse
    {
        $provider = $this->partner($request);
        $this->ensureOwned($provider, $service);

        $current = $this->values($service);
        $changes = array_filter($request->proposal(), fn ($value, string $key) => $value != ($current[$key] ?? null), ARRAY_FILTER_USE_BOTH);
        $telugu = $request->telugu();

        if ($telugu != $current['te']) {
            $changes['translations'] = ['te' => [...$telugu, 'approved' => true]];
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['title' => __('Nothing has changed. Edit a field before sending it for approval.')]);
        }

        $submissions->submit($provider, $request->user(), PartnerSubmission::SUBJECT_SERVICE, $service->id, 'update', $changes, 'Service update: '.$service->title);

        return $this->redirectWithToast('/partner/services', __('Changes sent for approval. Devotees keep seeing the current version until an admin approves them.'));
    }

    /**
     * Partners may only edit services they own.
     */
    private function ensureOwned(Provider $provider, Service $service): void
    {
        abort_unless((int) $service->owner_provider_id === $provider->id, 404);
    }

    /**
     * Render the service form.
     */
    private function form(Provider $provider, ?Service $service): Response
    {
        $domain = $provider->type->domain();
        $pending = $service
            ? $provider->submissions()->pending()->where('subject_type', PartnerSubmission::SUBJECT_SERVICE)->where('subject_id', $service->id)->latest('id')->first()
            : null;

        return Inertia::render('partner/services/Form', [
            'service' => $service ? ['id' => $service->id, 'status' => $service->status, ...$this->values($service)] : null,
            'imageUrl' => $service?->image_path ? asset($service->image_path) : null,
            'pending' => $pending ? $this->portal->submissionRow($pending) : null,
            'domain' => $domain->value,
            'categories' => ServiceCategory::query()->where('domain', $domain->value)->orderBy('sort')->orderBy('name')->get()
                ->map(fn (ServiceCategory $category) => ['value' => $category->id, 'label' => (string) $category->translated('name')])
                ->values()->all(),
            'modes' => $this->portal->modeOptions($provider->type),
            'cities' => $this->portal->cityOptions(),
        ]);
    }

    /**
     * Live service values in form/proposal shape.
     *
     * @return array<string, mixed>
     */
    private function values(Service $service): array
    {
        $te = $service->translations['te'] ?? [];
        $values = [
            'title' => $service->title,
            'service_category_id' => $service->service_category_id,
            'summary' => $service->summary,
            'description' => $service->description,
            'limitations' => $service->limitations,
            'delivery_modes' => array_values($service->delivery_modes ?? []),
            'languages' => array_values($service->languages ?? []),
            'tradition' => $service->tradition,
            'duration_minutes' => $service->duration_minutes,
            'lead_time_hours' => $service->lead_time_hours,
            'pricing_type' => $service->pricing_type->value,
            'price_minor' => $service->pricing_type === PricingType::Fixed ? $service->price_minor : null,
            'price_note' => $service->pricing_type === PricingType::Quote ? $service->price_note : null,
            'service_city_ids' => array_map('intval', array_values($service->service_city_ids ?? [])),
            'image_path' => $service->image_path,
            'te' => [
                'title' => ($te['title'] ?? null) ?: null,
                'summary' => ($te['summary'] ?? null) ?: null,
                'description' => ($te['description'] ?? null) ?: null,
            ],
        ];

        foreach (ProposeServiceRequest::LINE_FIELDS as $field) {
            $values[$field] = array_values($service->{$field} ?? []);
        }

        return $values;
    }

    /**
     * Service list row.
     *
     * @return array<string, mixed>
     */
    private function row(Service $service): array
    {
        return [
            'id' => $service->id,
            'title' => $service->title,
            'status' => $service->status,
            'category' => $service->category?->translated('name'),
            'pricing_type' => $service->pricing_type->value,
            'price_minor' => $service->price_minor,
            'price_label' => $service->pricing_type === PricingType::Quote || $service->price_minor === null
                ? ($service->price_note ? __($service->price_note) : __('Quote after review'))
                : Money::format($service->price_minor, $service->currency),
            'delivery_modes' => $service->delivery_modes ?? [],
            'duration_minutes' => $service->duration_minutes,
            'image_url' => $service->image_path ? asset($service->image_path) : null,
        ];
    }

    /**
     * Pending and recently rejected submissions for the provider.
     *
     * @return Collection<int, PartnerSubmission>
     */
    private function openSubmissions(Provider $provider): Collection
    {
        return $provider->submissions()
            ->where(fn ($query) => $query->where('status', 'pending')
                ->orWhere(fn ($query) => $query->where('status', 'rejected')->where('reviewed_at', '>=', now()->subDays(30))))
            ->latest('id')
            ->get();
    }

    /**
     * Latest submission for a subject in a given status.
     *
     * @param  Collection<int, PartnerSubmission>  $submissions
     * @return array<string, mixed>|null
     */
    private function submissionFor(Collection $submissions, string $type, int $subjectId, string $status): ?array
    {
        $submission = $submissions->first(fn (PartnerSubmission $s) => $s->subject_type === $type && (int) $s->subject_id === $subjectId && $s->status === $status);

        return $submission ? $this->portal->submissionRow($submission) : null;
    }
}
