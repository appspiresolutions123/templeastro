<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMode;
use App\Enums\Permission;
use App\Enums\ProviderType;
use App\Enums\QuoteStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\PresentsBookings;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Providers\ExportProvidersRequest;
use App\Http\Requests\Admin\Operations\Providers\ProviderRequest;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\City;
use App\Models\Provider;
use App\Models\Service;
use App\Services\Partners\PartnerAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Provider directory and records (AD S05–S06, REQ AD01).
 */
class ProviderController extends Controller
{
    use FlashesToasts, PaginatesLists, PresentsBookings, StreamsCsv;

    /**
     * Sort keys accepted by the directory (column headers use `key` / `-key`).
     *
     * @var list<string>
     */
    private const SORTS = ['name', 'verification', 'services', 'expires', 'updated'];

    /**
     * Provider directory with shareable filters.
     */
    public function index(Request $request): Response
    {
        $filters = $this->directoryFilters($request);

        $providers = $this->sortedDirectory($this->filteredDirectory($filters), $filters['sort'])
            ->with('city')
            ->withCount('services')
            ->paginate($this->perPage($request))
            ->withQueryString()
            ->through(fn (Provider $provider) => $this->row($provider));

        return Inertia::render('admin/providers/Index', [
            'providers' => $providers,
            'filters' => $filters,
            'options' => [
                'types' => $this->typeOptions(),
                'verification' => [
                    ...collect(VerificationStatus::cases())->map(fn (VerificationStatus $s) => ['value' => $s->value, 'label' => $s->label()])->all(),
                    ['value' => 'expiring', 'label' => 'Evidence expiring ≤ 30 days'],
                ],
                'cities' => City::query()->orderBy('sort')->orderBy('name')->get()->map(fn (City $city) => ['value' => $city->id, 'label' => $city->name])->all(),
                'languages' => $this->languageOptions(),
            ],
            'counts' => [
                'total' => Provider::count(),
                'draft' => Provider::where('verification_status', VerificationStatus::Draft)->count(),
                'in_review' => Provider::where('verification_status', VerificationStatus::InReview)->count(),
                'expiring' => Provider::whereNotNull('verification_expires_at')->where('verification_expires_at', '<=', now()->addDays(30))->count(),
                'suspended' => Provider::where('verification_status', VerificationStatus::Suspended)->count(),
            ],
            'canApprove' => $request->user()->hasPermission(Permission::ApproveProviders),
            'canManagePartners' => $request->user()->hasPermission(Permission::ManagePartners),
        ]);
    }

    /**
     * Streamed CSV of the filtered directory. Purpose is audited; no contact details,
     * private notes or evidence are included.
     */
    public function export(ExportProvidersRequest $request): StreamedResponse
    {
        $filters = $this->directoryFilters($request);
        $query = $this->sortedDirectory($this->filteredDirectory($filters), $filters['sort']);

        AuditEvent::record('providers.exported', null, $request->validated('purpose'), [
            'filters' => array_filter($filters),
            'rows' => (clone $query)->count(),
        ], $request->user());

        return $this->streamCsv('providers-'.now()->format('Ymd-His').'.csv', [
            'id', 'name', 'type', 'base_city', 'verification_status', 'verification_expires_on',
            'published', 'bookable', 'services', 'portal_login', 'languages', 'updated_at_ist',
        ], function (callable $write) use ($query): void {
            $query->with('city:id,name')->withCount('services')->chunk(500, function ($providers) use ($write): void {
                foreach ($providers as $provider) {
                    $write([
                        $provider->id,
                        $provider->name,
                        $provider->type->label(),
                        $provider->city?->name,
                        $provider->verification_status->label(),
                        $provider->verification_expires_at?->toDateString(),
                        $provider->is_published ? 'yes' : 'no',
                        $provider->isBookable() ? 'yes' : 'no',
                        $provider->services_count,
                        $provider->user_id !== null ? ($provider->portal_enabled ? 'enabled' : 'disabled') : 'none',
                        implode('; ', $provider->languages ?? []),
                        $provider->updated_at?->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i'),
                    ]);
                }
            });
        });
    }

    /**
     * Validated, shareable directory filters from the query string.
     *
     * @return array<string, string>
     */
    private function directoryFilters(Request $request): array
    {
        $string = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $verification = $string('verification');

        return [
            'type' => ProviderType::tryFrom($string('type')) ? $string('type') : '',
            'verification' => VerificationStatus::tryFrom($verification) || $verification === 'expiring' ? $verification : '',
            'city' => ctype_digit($string('city')) ? $string('city') : '',
            'published' => in_array($string('published'), ['yes', 'no'], true) ? $string('published') : '',
            'language' => mb_substr($string('language'), 0, 40),
            'portal' => in_array($string('portal'), ['yes', 'no'], true) ? $string('portal') : '',
            'sort' => $this->sortValue($request, self::SORTS),
            'q' => mb_substr($string('q'), 0, 80),
        ];
    }

    /**
     * Directory query for the given filters.
     *
     * @param  array<string, string>  $filters
     * @return Builder<Provider>
     */
    private function filteredDirectory(array $filters): Builder
    {
        return Provider::query()
            ->when(ProviderType::tryFrom($filters['type']), fn (Builder $q, ProviderType $type) => $q->where('type', $type))
            ->when($filters['verification'], fn (Builder $q, string $verification) => match ($verification) {
                'expiring' => $q->whereNotNull('verification_expires_at')->where('verification_expires_at', '<=', now()->addDays(30)),
                'expired' => $q->where(fn (Builder $q) => $q->where('verification_status', VerificationStatus::Expired)
                    ->orWhere(fn (Builder $q) => $q->whereNotNull('verification_expires_at')->where('verification_expires_at', '<', now()))),
                default => $q->where('verification_status', $verification),
            })
            ->when($filters['city'] !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('city_id', (int) $filters['city'])
                ->orWhereJsonContains('service_city_ids', (int) $filters['city'])))
            ->when($filters['published'] !== '', fn (Builder $q) => $q->where('is_published', $filters['published'] === 'yes'))
            ->when($filters['language'] !== '', fn (Builder $q) => $q->whereJsonContains('languages', $filters['language']))
            ->when($filters['portal'] === 'yes', fn (Builder $q) => $q->whereNotNull('user_id'))
            ->when($filters['portal'] === 'no', fn (Builder $q) => $q->whereNull('user_id'))
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%'));
    }

    /**
     * Apply the chosen sort (default: name), with a stable id tiebreaker.
     *
     * @param  Builder<Provider>  $query
     * @return Builder<Provider>
     */
    private function sortedDirectory(Builder $query, string $sort): Builder
    {
        $sorted = $this->applySort($query, $sort, [
            'name' => 'name',
            'verification' => 'verification_status',
            'services' => fn (Builder $q, string $direction) => $q->orderBy(
                DB::table('provider_service')->selectRaw('count(*)')->whereColumn('provider_service.provider_id', 'providers.id'),
                $direction,
            ),
            'expires' => fn (Builder $q, string $direction) => $q->orderByRaw('verification_expires_at is null')->orderBy('verification_expires_at', $direction),
            'updated' => 'updated_at',
        ]);

        if (! $sorted) {
            $query->orderBy('name');
        }

        return $query->orderBy('providers.id');
    }

    /**
     * Blank provider draft form.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('admin/providers/Edit', [
            'provider' => null,
            'upcomingBookings' => [],
            'history' => [],
            'options' => $this->formOptions(),
            'canApprove' => $request->user()->hasPermission(Permission::ApproveProviders),
            'isOwnSubmission' => false,
            'partnerAccess' => null,
        ]);
    }

    /**
     * Create a provider draft (unpublished, unverified).
     */
    public function store(ProviderRequest $request): RedirectResponse
    {
        $provider = DB::transaction(function () use ($request) {
            $provider = new Provider;
            $this->fill($provider, $request);
            $provider->verification_status = VerificationStatus::Draft;
            $provider->is_published = false;
            $provider->save();

            $this->syncServices($provider, $request);
            AuditEvent::record('provider.created', $provider, null, ['type' => $provider->type->value], $request->user());

            return $provider;
        });

        $this->toast('Provider draft created. Collect evidence and consent, then submit it for verification.');

        return to_route('admin.providers.show', $provider);
    }

    /**
     * Provider record with lifecycle, private evidence and upcoming assignments.
     */
    public function show(Request $request, Provider $provider, PartnerAccounts $accounts): Response
    {
        $provider->load(['city', 'verifier', 'submitter:id,name', 'services:id,title,domain,status']);

        return Inertia::render('admin/providers/Edit', [
            'provider' => $this->detail($provider),
            'upcomingBookings' => $this->upcomingBookings($provider)->map(fn (Booking $booking) => $this->bookingRow($booking, $request->user()))->values()->all(),
            'history' => AuditEvent::query()
                ->with('actor:id,name')
                ->where('subject_type', 'Provider')
                ->where('subject_id', (string) $provider->id)
                ->latest('id')
                ->limit(25)
                ->get()
                ->map(fn (AuditEvent $event) => [
                    'id' => $event->id,
                    'action' => $event->action,
                    'reason' => $event->reason,
                    'actor' => $event->actor?->name,
                    'created_at' => $event->created_at?->toIso8601String(),
                ])
                ->all(),
            'options' => $this->formOptions(),
            'canApprove' => $request->user()->hasPermission(Permission::ApproveProviders),
            'isOwnSubmission' => ProviderLifecycleController::submitterId($provider) === $request->user()->id,
            'partnerAccess' => $request->user()->hasPermission(Permission::ManagePartners) ? $accounts->summary($provider) : null,
        ]);
    }

    /**
     * Update the provider record. Verification fields change only through the lifecycle actions.
     */
    public function update(ProviderRequest $request, Provider $provider): RedirectResponse
    {
        DB::transaction(function () use ($request, $provider) {
            $this->fill($provider, $request);
            $changed = array_keys($provider->getDirty());
            $provider->save();

            $this->syncServices($provider, $request);
            AuditEvent::record('provider.updated', $provider, null, ['fields' => $changed], $request->user());
        });

        return $this->backWithToast('Provider record saved.');
    }

    /**
     * Upcoming bookings tied to the provider that would need reassignment if they stop taking work.
     *
     * @return Collection<int, Booking>
     */
    public static function upcomingBookings(Provider $provider): Collection
    {
        return Booking::query()
            ->with(['user', 'service', 'city', 'assignedProvider', 'requestedProvider', 'operator', 'quotes'])
            ->where(fn (Builder $q) => $q->where('assigned_provider_id', $provider->id)
                ->orWhereHas('quotes', fn (Builder $q) => $q->where('provider_id', $provider->id)->where('status', QuoteStatus::Issued)))
            ->whereIn('status', [
                BookingStatus::OfferIssued, BookingStatus::AwaitingPayment, BookingStatus::Confirmed,
                BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested,
            ])
            ->where(fn (Builder $q) => $q->whereNull('scheduled_start')->orWhere('scheduled_start', '>=', now()))
            ->orderBy('scheduled_start')
            ->limit(50)
            ->get();
    }

    /**
     * Apply validated form fields to the model.
     */
    private function fill(Provider $provider, ProviderRequest $request): void
    {
        $data = $request->validated();

        $provider->fill([
            'type' => $data['type'],
            'name' => $data['name'],
            'slug' => $data['slug'],
            'headline' => $data['headline'] ?? null,
            'bio' => $data['bio'] ?? null,
            'languages' => array_values($data['languages'] ?? []),
            'specializations' => array_values($data['specializations'] ?? []),
            'traditions' => array_values($data['traditions'] ?? []),
            'credentials' => collect($data['credentials'] ?? [])->map(fn (array $row) => [
                'title' => $row['title'],
                'issuer' => $row['issuer'] ?? null,
                'year' => isset($row['year']) ? (int) $row['year'] : null,
            ])->values()->all(),
            'experience_years' => $data['experience_years'] ?? null,
            'city_id' => $data['city_id'] ?? null,
            'service_city_ids' => array_map('intval', $data['service_city_ids'] ?? []),
            'delivery_modes' => array_values($data['delivery_modes']),
            'timezone' => $data['timezone'],
            'accent' => $data['accent'] ?? null,
            'photo_path' => $data['photo_path'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'evidence_notes' => $data['evidence_notes'] ?? null,
            'private_notes' => $data['private_notes'] ?? null,
        ]);

        $this->fillTeluguTranslation($provider, $data['translation_te'] ?? []);

        $consent = (bool) ($data['consent_recorded'] ?? false);
        $provider->consent_recorded_at = $consent ? ($provider->consent_recorded_at ?? now()) : null;
    }

    /**
     * Store the Telugu name, headline and bio as an approved variant (entered by staff).
     * Blank values fall back to English on public pages.
     *
     * @param  array{name?: string|null, headline?: string|null, bio?: string|null}  $variant
     */
    private function fillTeluguTranslation(Provider $provider, array $variant): void
    {
        $fields = collect(['name', 'headline', 'bio'])
            ->mapWithKeys(fn (string $field) => [$field => filled($variant[$field] ?? null) ? trim((string) $variant[$field]) : null])
            ->filter()
            ->all();

        $translations = $provider->translations ?? [];

        if ($fields === []) {
            unset($translations['te']);
        } else {
            $translations['te'] = [...$fields, 'approved' => true];
        }

        $provider->translations = $translations === [] ? null : $translations;
    }

    /**
     * Link services from the provider's own domain only.
     */
    private function syncServices(Provider $provider, ProviderRequest $request): void
    {
        $ids = Service::query()
            ->whereIn('id', $request->validated('service_ids', []))
            ->where('domain', $provider->type->domain())
            ->pluck('id')
            ->all();

        $provider->services()->sync($ids);
    }

    /**
     * Directory row.
     *
     * @return array<string, mixed>
     */
    private function row(Provider $provider): array
    {
        return [
            'id' => $provider->id,
            'name' => $provider->name,
            'type' => $provider->type->value,
            'type_label' => $provider->type->label(),
            'verification_status' => $provider->verification_status->value,
            'verification_label' => $provider->verification_status->label(),
            'verification_tone' => $this->verificationTone($provider->verification_status),
            'city' => $provider->city?->name,
            'services_count' => $provider->services_count ?? 0,
            'is_published' => $provider->is_published,
            'has_portal_login' => $provider->user_id !== null,
            'portal_enabled' => (bool) $provider->portal_enabled,
            'bookable' => $provider->isBookable(),
            'verification_expires_at' => $provider->verification_expires_at?->toIso8601String(),
            'evidence_flag' => $this->evidenceFlag($provider),
            'updated_at' => $provider->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Full admin projection including private fields.
     *
     * @return array<string, mixed>
     */
    private function detail(Provider $provider): array
    {
        return [
            ...$this->row($provider),
            'slug' => $provider->slug,
            'headline' => $provider->headline,
            'bio' => $provider->bio,
            'languages' => $provider->languages ?? [],
            'specializations' => $provider->specializations ?? [],
            'traditions' => $provider->traditions ?? [],
            'credentials' => $provider->credentials ?? [],
            'experience_years' => $provider->experience_years,
            'city_id' => $provider->city_id,
            'service_city_ids' => $provider->service_city_ids ?? [],
            'delivery_modes' => $provider->delivery_modes ?? [],
            'timezone' => $provider->timezone,
            'accent' => $provider->accent,
            'photo_path' => $provider->photo_path,
            'photo_url' => $provider->photo_path ? asset($provider->photo_path) : null,
            'contact_email' => $provider->contact_email,
            'contact_phone' => $provider->contact_phone,
            'consent_recorded_at' => $provider->consent_recorded_at?->toIso8601String(),
            'evidence_notes' => $provider->evidence_notes,
            'private_notes' => $provider->private_notes,
            'verification_scope' => $provider->verification_scope,
            'verification_method' => $provider->verification_method,
            'verified_at' => $provider->verified_at?->toIso8601String(),
            'verifier' => $provider->verifier?->name,
            'submitted_by' => $provider->submitter?->name,
            'submitted_at' => $provider->submitted_at?->toIso8601String(),
            'translation_te' => [
                'name' => $provider->translations['te']['name'] ?? '',
                'headline' => $provider->translations['te']['headline'] ?? '',
                'bio' => $provider->translations['te']['bio'] ?? '',
            ],
            'service_ids' => $provider->services->pluck('id')->all(),
            'services' => $provider->services->map(fn (Service $service) => ['id' => $service->id, 'title' => $service->title, 'status' => $service->status])->values()->all(),
            'created_at' => $provider->created_at?->toIso8601String(),
        ];
    }

    /**
     * Options for the create/edit form.
     *
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'types' => $this->typeOptions(),
            'cities' => City::query()->orderBy('sort')->orderBy('name')->get()
                ->map(fn (City $city) => ['value' => $city->id, 'label' => $city->name, 'service_zone' => $city->is_service_zone])->all(),
            'modes' => collect(DeliveryMode::cases())->map(fn (DeliveryMode $mode) => ['value' => $mode->value, 'label' => $mode->label()])->all(),
            'services' => Service::query()->orderBy('title')->get(['id', 'title', 'domain', 'status'])
                ->map(fn (Service $service) => ['value' => $service->id, 'label' => $service->title, 'domain' => $service->domain->value, 'status' => $service->status])->all(),
            'timezones' => ['Asia/Kolkata', 'Asia/Dubai', 'Asia/Singapore', 'Europe/London', 'America/New_York', 'America/Los_Angeles', 'Australia/Sydney'],
        ];
    }

    /**
     * Languages recorded on any provider, for the directory filter.
     *
     * @return list<array{value: string, label: string}>
     */
    private function languageOptions(): array
    {
        return Provider::query()->whereNotNull('languages')->pluck('languages')
            ->flatten()
            ->filter(fn ($language) => is_string($language) && $language !== '')
            ->unique()
            ->sort()
            ->map(fn (string $language) => ['value' => $language, 'label' => $language])
            ->values()
            ->all();
    }

    /**
     * Provider type options with their service domain.
     *
     * @return list<array{value: string, label: string, domain: string}>
     */
    private function typeOptions(): array
    {
        return collect(ProviderType::cases())
            ->map(fn (ProviderType $type) => ['value' => $type->value, 'label' => $type->label(), 'domain' => $type->domain()->value])
            ->all();
    }

    /**
     * Badge tone for a verification status.
     */
    private function verificationTone(VerificationStatus $status): string
    {
        return match ($status) {
            VerificationStatus::Approved => 'success',
            VerificationStatus::InReview => 'info',
            VerificationStatus::Suspended, VerificationStatus::Expired => 'danger',
            default => 'muted',
        };
    }

    /**
     * Evidence freshness flag: expired, expiring (≤ 30 days) or null.
     */
    private function evidenceFlag(Provider $provider): ?string
    {
        if ($provider->verification_status === VerificationStatus::Expired) {
            return 'expired';
        }

        $expires = $provider->verification_expires_at;

        return match (true) {
            $expires === null => null,
            $expires->isPast() => 'expired',
            $expires->lte(now()->addDays(30)) => 'expiring',
            default => null,
        };
    }
}
