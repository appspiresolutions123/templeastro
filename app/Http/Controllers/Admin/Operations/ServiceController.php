<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\DeliveryMode;
use App\Enums\ServiceDomain;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Services\ServiceRequest;
use App\Http\Requests\Admin\Operations\Services\ServiceStatusRequest;
use App\Models\Article;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\City;
use App\Models\Festival;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceVersion;
use App\Models\Temple;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Service catalog and editor (AD S08–S09). Commercial edits create a new immutable ServiceVersion.
 */
class ServiceController extends Controller
{
    use FlashesToasts, PaginatesLists, StreamsCsv;

    /**
     * Sort keys accepted by the catalog list.
     *
     * @var list<string>
     */
    private const SORTS = ['title', 'price', 'version', 'providers', 'updated'];

    /**
     * Catalog list with shareable filters.
     */
    public function index(Request $request): Response
    {
        $filters = $this->listFilters($request);

        $services = $this->sortedList($this->filteredList($filters), $filters['sort'])
            ->with('category')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (Service $service) => [
                'id' => $service->id,
                'title' => $service->title,
                'slug' => $service->slug,
                'domain' => $service->domain->value,
                'domain_label' => $service->domain->label(),
                'category' => $service->category?->name,
                'status' => $service->status,
                'pricing_type' => $service->pricing_type->value,
                'price_label' => $service->priceLabel(),
                'current_version' => $service->current_version,
                'providers_count' => $service->providers_count ?? 0,
                'is_featured' => $service->is_featured,
                'updated_at' => $service->updated_at?->toIso8601String(),
            ]);

        $catalog = Service::query()->where('domain', '!=', ServiceDomain::Pilgrimage);

        return Inertia::render('admin/services/Index', [
            'services' => $services,
            'filters' => $filters,
            'catalogEmpty' => ! (clone $catalog)->exists(),
            'counts' => [
                ...(clone $catalog)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all(),
                'no_providers' => (clone $catalog)->whereDoesntHave('providers')->count(),
            ],
            'domains' => $this->domainOptions(),
            'categories' => ServiceCategory::query()->orderBy('domain')->orderBy('sort')->orderBy('name')->get()
                ->map(fn (ServiceCategory $category) => ['value' => (string) $category->id, 'label' => "{$category->name} · {$category->domain->label()}"])->all(),
            'cities' => City::query()->where('is_service_zone', true)->orderBy('sort')->orderBy('name')->get()
                ->map(fn (City $city) => ['value' => (string) $city->id, 'label' => $city->name])->all(),
        ]);
    }

    /**
     * CSV of the filtered catalog (titles, prices, statuses; no personal data). Audited.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->listFilters($request);
        $query = $this->sortedList($this->filteredList($filters), $filters['sort']);

        AuditEvent::record('services.exported', null, null, [
            'filters' => array_filter($filters),
            'rows' => (clone $query)->count(),
        ], $request->user());

        return $this->streamCsv('services-'.now()->format('Ymd-His').'.csv', [
            'id', 'title', 'slug', 'domain', 'category', 'status', 'pricing_type', 'price', 'version', 'providers', 'featured', 'updated_at',
        ], function (callable $write) use ($query): void {
            $query->with('category')->chunk(500, function ($services) use ($write): void {
                foreach ($services as $service) {
                    $write([
                        $service->id,
                        $service->title,
                        $service->slug,
                        $service->domain->label(),
                        $service->category?->name,
                        $service->status,
                        $service->pricing_type->value,
                        $service->price_minor !== null ? number_format($service->price_minor / 100, 2, '.', '') : null,
                        $service->current_version,
                        $service->providers_count ?? 0,
                        $service->is_featured ? 'yes' : 'no',
                        $service->updated_at?->toIso8601String(),
                    ]);
                }
            });
        });
    }

    /**
     * Validated catalog filters from the query string.
     *
     * @return array{domain: string, status: string, category: string, city: string, providers: string, featured: string, sort: string, q: string}
     */
    private function listFilters(Request $request): array
    {
        $digits = fn (string $key): string => is_string($request->query($key)) && ctype_digit($request->query($key)) ? $request->query($key) : '';
        $domain = ServiceDomain::tryFrom((string) $request->query('domain'));

        return [
            'domain' => $domain && $domain !== ServiceDomain::Pilgrimage ? $domain->value : '',
            'status' => in_array($request->query('status'), ['published', 'paused', 'draft'], true) ? (string) $request->query('status') : '',
            'category' => $digits('category'),
            'city' => $digits('city'),
            'providers' => in_array($request->query('providers'), ['none', 'linked'], true) ? (string) $request->query('providers') : '',
            'featured' => $request->query('featured') === 'yes' ? 'yes' : '',
            'sort' => $this->sortValue($request, self::SORTS),
            'q' => is_string($request->query('q')) ? Str::limit(trim($request->query('q')), 80, '') : '',
        ];
    }

    /**
     * Catalog query for the given filters (pilgrimage packages live under /admin/pilgrimages).
     *
     * @param  array<string, string>  $filters
     * @return Builder<Service>
     */
    private function filteredList(array $filters): Builder
    {
        $term = '%'.$filters['q'].'%';

        return Service::query()
            ->where('domain', '!=', ServiceDomain::Pilgrimage)
            ->withCount('providers')
            ->when($filters['domain'] !== '', fn (Builder $q) => $q->where('domain', $filters['domain']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['category'] !== '', fn (Builder $q) => $q->where('service_category_id', (int) $filters['category']))
            ->when($filters['city'] !== '', fn (Builder $q) => $q->whereJsonContains('service_city_ids', (int) $filters['city']))
            ->when($filters['providers'] === 'none', fn (Builder $q) => $q->whereDoesntHave('providers'))
            ->when($filters['providers'] === 'linked', fn (Builder $q) => $q->whereHas('providers'))
            ->when($filters['featured'] === 'yes', fn (Builder $q) => $q->where('is_featured', true))
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('title', 'like', $term)->orWhere('slug', 'like', $term)));
    }

    /**
     * Apply the chosen column sort, or the default domain / title order.
     *
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    private function sortedList(Builder $query, string $sort): Builder
    {
        $sorted = $this->applySort($query, $sort, [
            'title' => 'title',
            'price' => fn (Builder $q, string $direction) => $q->orderByRaw('price_minor is null')->orderBy('price_minor', $direction),
            'version' => 'current_version',
            'providers' => 'providers_count',
            'updated' => 'updated_at',
        ]);

        if (! $sorted) {
            $query->orderBy('domain')->orderBy('title');
        }

        return $query->orderBy('id');
    }

    /**
     * Blank service form.
     */
    public function create(): Response
    {
        return Inertia::render('admin/services/Edit', [
            'service' => null,
            'versions' => [],
            'history' => [],
            'activeBookings' => 0,
            'options' => $this->formOptions(),
        ]);
    }

    /**
     * Create a draft service with version 1.
     */
    public function store(ServiceRequest $request): RedirectResponse
    {
        $service = DB::transaction(function () use ($request) {
            $service = new Service(['status' => 'draft', 'current_version' => 1, 'currency' => 'INR']);
            $this->fill($service, $request);
            $service->save();

            $this->snapshot($service, $request->user());
            $this->syncProviders($service, $request);
            AuditEvent::record('service.created', $service, null, ['version' => 1], $request->user());

            return $service;
        });

        $this->toast('Service created as a draft (version 1). Publish it when providers and policy are ready.');

        return to_route('admin.services.show', $service);
    }

    /**
     * Editor with linked providers and version history.
     */
    public function show(Service $service): Response
    {
        $service->load(['category', 'providers:id,name,type,verification_status,is_published,verification_expires_at', 'policy']);

        return Inertia::render('admin/services/Edit', [
            'service' => $this->detail($service),
            'versions' => $service->versions()->with('author:id,name')->orderByDesc('version')->get()
                ->map(fn (ServiceVersion $version) => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'author' => $version->author?->name,
                    'created_at' => $version->created_at?->toIso8601String(),
                    'pricing_type' => $version->snapshot['pricing_type'] ?? null,
                    'price_label' => isset($version->snapshot['price_minor']) ? Money::format((int) $version->snapshot['price_minor'], $version->snapshot['currency'] ?? 'INR') : 'Quote after review',
                    'duration_minutes' => $version->snapshot['duration_minutes'] ?? null,
                    'policy_version_id' => $version->snapshot['policy_version_id'] ?? null,
                ])->all(),
            'history' => AuditEvent::query()->with('actor:id,name')
                ->where('subject_type', 'Service')->where('subject_id', (string) $service->id)
                ->latest('id')->limit(20)->get()
                ->map(fn (AuditEvent $event) => [
                    'id' => $event->id,
                    'action' => $event->action,
                    'reason' => $event->reason,
                    'actor' => $event->actor?->name,
                    'created_at' => $event->created_at?->toIso8601String(),
                ])->all(),
            'activeBookings' => Booking::query()->where('service_id', $service->id)
                ->whereNotIn('status', ['completed', 'cancelled', 'rejected', 'withdrawn', 'expired', 'no_show', 'draft'])->count(),
            'options' => $this->formOptions(),
        ]);
    }

    /**
     * Save edits; commercial changes create a new version snapshot.
     */
    public function update(ServiceRequest $request, Service $service): RedirectResponse
    {
        $versioned = DB::transaction(function () use ($request, $service) {
            $before = $service->snapshot();
            $this->fill($service, $request);
            $changed = array_keys($service->getDirty());
            $versioned = $this->commercialChanged($before, $service->snapshot());

            if ($versioned) {
                $service->current_version = $service->current_version + 1;
            }

            $service->save();

            if ($versioned) {
                $this->snapshot($service, $request->user());
            }

            $this->syncProviders($service, $request);
            AuditEvent::record('service.updated', $service, null, ['fields' => $changed, 'version' => $service->current_version, 'versioned' => $versioned], $request->user());

            if (in_array('translations', $changed, true)) {
                AuditEvent::record('service.translation_saved', $service, null, ['locale' => 'te', 'approved' => isset($service->translations['te'])], $request->user());
            }

            return $versioned;
        });

        return $this->backWithToast($versioned
            ? "Saved as version {$service->current_version}. Accepted offers keep their original terms."
            : 'Service saved. Commercial terms unchanged, so the version stays the same.');
    }

    /**
     * Publish, pause or return to draft with a reason.
     */
    public function updateStatus(ServiceStatusRequest $request, Service $service): RedirectResponse
    {
        $status = $request->validated('status');

        if ($status === $service->status) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'The service already has this status.');
        }

        if ($status === 'published' && $service->policy_version_id === null) {
            throw DomainRuleException::because('POLICY_REQUIRED', 'Select an approved cancellation policy before publishing.');
        }

        $from = $service->status;
        $service->update(['status' => $status]);

        AuditEvent::record(match ($status) {
            'published' => 'service.published',
            'paused' => 'service.paused',
            default => 'service.drafted',
        }, $service, $request->validated('reason'), ['from' => $from], $request->user());

        return $this->backWithToast(match ($status) {
            'published' => 'Service published. New requests are open.',
            'paused' => 'Service paused. New requests are stopped; existing bookings and history stay intact.',
            default => 'Service returned to draft and hidden from new requests.',
        }, $status === 'published' ? 'success' : 'info');
    }

    /**
     * Apply validated fields.
     */
    private function fill(Service $service, ServiceRequest $request): void
    {
        $data = $request->validated();
        $lists = [];

        foreach (ServiceRequest::LISTS as $list) {
            $lists[$list] = array_values($data[$list] ?? []);
        }

        $service->fill([
            'domain' => $data['domain'],
            'service_category_id' => isset($data['service_category_id']) ? (int) $data['service_category_id'] : null,
            'title' => $data['title'],
            'slug' => $data['slug'],
            'summary' => $data['summary'] ?? null,
            'description' => $data['description'] ?? null,
            'limitations' => $data['limitations'] ?? null,
            'delivery_modes' => array_values($data['delivery_modes']),
            'languages' => array_values($data['languages'] ?? []),
            'tradition' => $data['tradition'] ?? null,
            'property_type' => $data['property_type'] ?? null,
            'duration_minutes' => (int) $data['duration_minutes'],
            'capacity' => (int) $data['capacity'],
            'lead_time_hours' => (int) $data['lead_time_hours'],
            'pricing_type' => $data['pricing_type'],
            'price_minor' => $request->priceMinor(),
            'price_note' => $data['price_note'] ?? null,
            'assignment_model' => $data['assignment_model'],
            'service_city_ids' => array_map('intval', $data['service_city_ids'] ?? []),
            'policy_version_id' => isset($data['policy_version_id']) ? (int) $data['policy_version_id'] : null,
            'accepts_attachments' => (bool) ($data['accepts_attachments'] ?? false),
            'requires_birth_details' => (bool) ($data['requires_birth_details'] ?? false),
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'accent' => $data['accent'] ?? null,
            'image_path' => $data['image_path'] ?? null,
            'tax_percent' => round((float) ($data['tax_percent'] ?? 0), 2),
            'platform_fee_minor' => $request->rupeesToMinor('platform_fee_rupees') ?? 0,
            'materials_fee_minor' => $request->rupeesToMinor('materials_fee_rupees'),
            'intake_questions' => $request->intakeQuestions() ?: null,
            'eligibility' => $request->eligibility(),
            ...$lists,
        ]);

        foreach (['related_festival_ids', 'related_temple_ids', 'related_article_ids'] as $field) {
            if ($request->has($field)) {
                $service->setAttribute($field, array_values(array_map('intval', $data[$field] ?? [])) ?: null);
            }
        }

        $this->fillTeluguTranslation($service, (array) ($data['translation_te'] ?? []));
    }

    /**
     * Store the Telugu title, summary, description and preparation as an approved variant.
     * Staff enter it directly, so it is approved on save; the change is audited with the update.
     *
     * @param  array{title?: string|null, summary?: string|null, description?: string|null, preparation?: list<string>}  $variant
     */
    private function fillTeluguTranslation(Service $service, array $variant): void
    {
        $fields = array_filter([
            'title' => filled($variant['title'] ?? null) ? trim((string) $variant['title']) : null,
            'summary' => filled($variant['summary'] ?? null) ? trim((string) $variant['summary']) : null,
            'description' => filled($variant['description'] ?? null) ? trim((string) $variant['description']) : null,
            'preparation' => array_values($variant['preparation'] ?? []) ?: null,
        ]);

        $translations = $service->translations ?? [];

        if ($fields === []) {
            unset($translations['te']);
        } else {
            $translations['te'] = [...$fields, 'approved' => true];
        }

        $service->translations = $translations === [] ? null : $translations;
    }

    /**
     * Whether commercial terms (the snapshot) changed.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function commercialChanged(array $before, array $after): bool
    {
        $normalise = fn (array $snapshot) => json_encode(collect($snapshot)
            ->map(fn ($value) => match (true) {
                $value instanceof BackedEnum => $value->value,
                $value === [] => null,
                default => $value,
            })
            ->sortKeys()
            ->all());

        return $normalise($before) !== $normalise($after);
    }

    /**
     * Store an immutable snapshot for the current version.
     */
    private function snapshot(Service $service, User $author): void
    {
        $service->versions()->create([
            'version' => $service->current_version,
            'snapshot' => $service->snapshot(),
            'created_by' => $author->id,
        ]);
    }

    /**
     * Link providers whose type serves the service domain.
     */
    private function syncProviders(Service $service, ServiceRequest $request): void
    {
        $ids = Provider::query()
            ->whereIn('id', $request->validated('provider_ids', []))
            ->where('type', $service->domain->providerType())
            ->pluck('id')
            ->all();

        $service->providers()->sync($ids);
    }

    /**
     * Admin projection of all editable fields.
     *
     * @return array<string, mixed>
     */
    private function detail(Service $service): array
    {
        return [
            'id' => $service->id,
            'domain' => $service->domain->value,
            'domain_label' => $service->domain->label(),
            'service_category_id' => $service->service_category_id,
            'title' => $service->title,
            'slug' => $service->slug,
            'summary' => $service->summary,
            'description' => $service->description,
            'steps' => $service->steps ?? [],
            'preparation' => $service->preparation ?? [],
            'inclusions' => $service->inclusions ?? [],
            'exclusions' => $service->exclusions ?? [],
            'materials' => $service->materials ?? [],
            'deliverables' => $service->deliverables ?? [],
            'limitations' => $service->limitations,
            'delivery_modes' => $service->delivery_modes ?? [],
            'languages' => $service->languages ?? [],
            'tradition' => $service->tradition,
            'property_type' => $service->property_type,
            'duration_minutes' => $service->duration_minutes,
            'capacity' => $service->capacity,
            'lead_time_hours' => $service->lead_time_hours,
            'pricing_type' => $service->pricing_type->value,
            'price_rupees' => $service->price_minor !== null ? $service->price_minor / 100 : null,
            'price_label' => $service->priceLabel(),
            'price_note' => $service->price_note,
            'assignment_model' => $service->assignment_model,
            'service_city_ids' => $service->service_city_ids ?? [],
            'related_festival_ids' => $service->related_festival_ids ?? [],
            'related_temple_ids' => $service->related_temple_ids ?? [],
            'related_article_ids' => $service->related_article_ids ?? [],
            'policy_version_id' => $service->policy_version_id,
            'policy_label' => $service->policy ? "{$service->policy->title} v{$service->policy->version}" : null,
            'accepts_attachments' => $service->accepts_attachments,
            'requires_birth_details' => $service->requires_birth_details,
            'is_featured' => $service->is_featured,
            'accent' => $service->accent,
            'image_path' => $service->image_path,
            'tax_percent' => (float) $service->tax_percent,
            'platform_fee_rupees' => $service->platform_fee_minor ? $service->platform_fee_minor / 100 : null,
            'materials_fee_rupees' => $service->materials_fee_minor !== null ? $service->materials_fee_minor / 100 : null,
            'intake_questions' => collect($service->intake_questions ?? [])->map(fn (array $question) => [
                'key' => $question['key'] ?? '',
                'label' => $question['label'] ?? '',
                'label_te' => $question['label_te'] ?? '',
                'type' => $question['type'] ?? 'text',
                'options' => $question['options'] ?? [],
                'required' => (bool) ($question['required'] ?? false),
                'help' => $question['help'] ?? '',
            ])->values()->all(),
            'eligibility' => [
                'min_participants' => $service->eligibility['min_participants'] ?? null,
                'max_participants' => $service->eligibility['max_participants'] ?? null,
                'adults_only' => (bool) ($service->eligibility['adults_only'] ?? false),
                'notes' => $service->eligibility['notes'] ?? '',
            ],
            'translation_te' => [
                'title' => $service->translations['te']['title'] ?? '',
                'summary' => $service->translations['te']['summary'] ?? '',
                'description' => $service->translations['te']['description'] ?? '',
                'preparation' => $service->translations['te']['preparation'] ?? [],
            ],
            'status' => $service->status,
            'current_version' => $service->current_version,
            'provider_ids' => $service->providers->pluck('id')->all(),
            'providers' => $service->providers->map(fn (Provider $provider) => [
                'id' => $provider->id,
                'name' => $provider->name,
                'verification_label' => $provider->verification_status->label(),
                'bookable' => $provider->isBookable(),
            ])->values()->all(),
            'updated_at' => $service->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Options for the editor.
     *
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'domains' => $this->domainOptions(),
            'categories' => ServiceCategory::query()->orderBy('sort')->orderBy('name')->get()
                ->map(fn (ServiceCategory $category) => ['value' => $category->id, 'label' => $category->name, 'domain' => $category->domain->value])->all(),
            'cities' => City::query()->where('is_service_zone', true)->orderBy('sort')->orderBy('name')->get()
                ->map(fn (City $city) => ['value' => $city->id, 'label' => $city->name])->all(),
            'policies' => PolicyVersion::query()->where('slug', 'cancellation-refunds')->where('status', 'published')->orderByDesc('version')->get()
                ->map(fn (PolicyVersion $policy) => ['value' => $policy->id, 'label' => "{$policy->title} · v{$policy->version}"])->all(),
            'providers' => Provider::query()->orderBy('name')->get()
                ->map(fn (Provider $provider) => [
                    'value' => $provider->id,
                    'label' => $provider->name,
                    'domain' => $provider->type->domain()->value,
                    'bookable' => $provider->isBookable(),
                ])->all(),
            'related' => [
                'festivals' => Festival::query()->orderBy('name')->get(['id', 'name', 'status'])
                    ->map(fn (Festival $festival) => ['value' => $festival->id, 'label' => $festival->name, 'hint' => $festival->status === 'published' ? null : 'not live'])->all(),
                'temples' => Temple::query()->with('city:id,name')->orderBy('name')->get(['id', 'name', 'status', 'city_id'])
                    ->map(fn (Temple $temple) => ['value' => $temple->id, 'label' => $temple->name, 'hint' => $temple->status === 'published' ? $temple->city?->name : 'not live'])->all(),
                'articles' => Article::query()->orderBy('title')->get(['id', 'title', 'status'])
                    ->map(fn (Article $article) => ['value' => $article->id, 'label' => $article->title, 'hint' => $article->status === 'published' ? null : 'not live'])->all(),
            ],
            'modes' => collect(DeliveryMode::cases())->map(fn (DeliveryMode $mode) => ['value' => $mode->value, 'label' => $mode->label()])->all(),
        ];
    }

    /**
     * Domain options.
     *
     * @return list<array{value: string, label: string}>
     */
    private function domainOptions(): array
    {
        return collect(ServiceDomain::catalog())->map(fn (ServiceDomain $domain) => ['value' => $domain->value, 'label' => $domain->label()])->all();
    }
}
