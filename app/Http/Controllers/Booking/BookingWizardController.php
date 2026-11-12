<?php

namespace App\Http\Controllers\Booking;

use App\Enums\HoldStatus;
use App\Enums\ServiceDomain;
use App\Enums\SlotStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Booking\Support\BookingDraftStore;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Services\Concerns\PresentsCatalog;
use App\Http\Requests\Booking\StoreBookingDetailsRequest;
use App\Http\Requests\Booking\StoreBookingScheduleRequest;
use App\Http\Requests\Booking\SubmitBookingRequest;
use App\Models\Attachment;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\City;
use App\Models\Participant;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Bookings\BookingRequestService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shared booking wizard: Details → Schedule → Review → Submit (P/A/V S06–S08, F01–F03).
 */
class BookingWizardController extends Controller
{
    use PresentsCatalog;

    public const TIMEZONE = 'Asia/Kolkata';

    public const STRIP_DAYS = 21;

    /**
     * Create a new controller instance.
     */
    public function __construct(private BookingDraftStore $drafts) {}

    /**
     * Step 1: service-specific intake.
     */
    public function details(Request $request, string $locale, int $serviceId): Response
    {
        $service = $this->findService($serviceId);
        $draft = $this->drafts->get($service);

        $preselect = $request->integer('provider') ?: null;

        if ($preselect && $this->bookableProviderIds($service)->contains($preselect)) {
            $draft = [...$this->drafts->update($service, ['preselect_provider_id' => $preselect]), 'expired' => $draft['expired']];
        }

        /** @var User|null $user */
        $user = $request->user();

        return Inertia::render('booking/Details', [
            ...$this->wizardProps($service, $draft),
            'details' => $draft['details'],
            'initialMode' => $this->allowedValue($request, 'mode', $service->delivery_modes ?? []),
            'serviceCities' => City::query()->whereIn('id', $service->service_city_ids ?? [])->orderBy('sort')->get()
                ->map->toSummary()->values(),
            'savedParticipants' => $user && $service->domain !== ServiceDomain::Vastu
                ? $user->savedParticipants()->orderBy('display_name')->get()->map(fn (Participant $p) => [
                    'id' => $p->id,
                    'name' => $p->display_name,
                    'relation' => $p->relation,
                    'gotra' => $p->gotra,
                    'birth_date' => $p->birth_date,
                    'birth_time' => $p->birth_time ? substr((string) $p->birth_time, 0, 5) : null,
                    'birth_time_certainty' => $p->birth_time_certainty?->value,
                    'birth_place' => $p->birth_place,
                ])->values()
                : [],
            'prefillParticipantId' => $this->prefillParticipantId($request, $service, $user),
            'attachments' => $this->draftAttachments($draft, $user),
            'attachmentPolicy' => [
                'max_files' => Attachment::MAX_PER_BOOKING,
                'max_bytes' => Attachment::MAX_BYTES,
                'types' => ['PDF', 'JPG', 'PNG'],
            ],
            'propertyTypes' => StoreBookingDetailsRequest::PROPERTY_TYPES,
        ]);
    }

    /**
     * Family member chosen from the family hub (`?for=`), only when it is the user's own profile.
     */
    private function prefillParticipantId(Request $request, Service $service, ?User $user): ?int
    {
        $id = $request->integer('for');

        if ($user === null || $id < 1 || $service->domain === ServiceDomain::Vastu) {
            return null;
        }

        return $user->savedParticipants()->whereKey($id)->exists() ? $id : null;
    }

    /**
     * Save the intake into the server-side draft.
     */
    public function storeDetails(StoreBookingDetailsRequest $request, string $locale, int $serviceId): RedirectResponse
    {
        $service = $request->service();

        if (! $this->acceptsNewRequests($service)) {
            return back()->withErrors(['domain' => __('This service is paused for new requests. Your details were not submitted.')]);
        }

        $details = $this->normaliseDetails($service, $request->validated(), $request->needsAddress());

        $this->drafts->update($service, ['details' => $details]);

        if ($request->input('after') === 'later') {
            return $this->savedForLater($service);
        }

        // "Save and sign in to upload": keep the details in the draft and come back to this step.
        if ($request->input('after') === 'sign-in' && $request->user() === null) {
            return redirect()->route('sign-in', [
                'return' => $this->pathForRoute('booking.details', [
                    'locale' => $locale,
                    'serviceId' => $service->id,
                ]),
            ]);
        }

        return to_route('booking.schedule', ['serviceId' => $service->id]);
    }

    /**
     * Step 2: preferred date and time window with availability hints.
     */
    public function schedule(Request $request, string $locale, int $serviceId): Response|RedirectResponse
    {
        $service = $this->findService($serviceId);
        $draft = $this->drafts->get($service);

        if ($draft['details'] === null) {
            return $this->backToDetails($service);
        }

        $earliest = $this->earliestDate($service);
        $start = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $days = collect(range(0, self::STRIP_DAYS - 1))->map(fn (int $offset) => $start->addDays($offset))
            ->map(fn (CarbonImmutable $day) => [
                'date' => $day->toDateString(),
                'disabled' => $day->lt($earliest),
            ])->values();

        $providers = $service->providers()->bookable()->with('city')->orderBy('name')->get();

        return Inertia::render('booking/Schedule', [
            ...$this->wizardProps($service, $draft),
            'schedule' => $draft['schedule'] ?? [
                'preferred_date' => null,
                'preferred_window' => null,
                'requested_provider_id' => $draft['preselect_provider_id'],
            ],
            'days' => $days,
            'earliestDate' => $earliest->toDateString(),
            'availability' => $this->availability($service, $providers->pluck('id')->all(), (string) $draft['details']['mode'], $start, $start->addDays(self::STRIP_DAYS)),
            'providers' => $providers->map->toCard()->values(),
            'mode' => $draft['details']['mode'],
        ]);
    }

    /**
     * Save the preferred window; guests are sent to sign in and return to review.
     */
    public function storeSchedule(StoreBookingScheduleRequest $request, string $locale, int $serviceId): RedirectResponse
    {
        $service = $this->findService($serviceId);
        $draft = $this->drafts->get($service);

        if ($draft['details'] === null) {
            return $this->backToDetails($service);
        }

        $date = CarbonImmutable::parse($request->validated('preferred_date'), self::TIMEZONE)->startOfDay();
        $earliest = $this->earliestDate($service);
        $latest = CarbonImmutable::now(self::TIMEZONE)->startOfDay()->addDays(self::STRIP_DAYS - 1);

        if ($date->lt($earliest)) {
            throw ValidationException::withMessages(['preferred_date' => $this->leadTimeMessage($service)]);
        }

        if ($date->gt($latest)) {
            throw ValidationException::withMessages(['preferred_date' => __('Choose a date within the next three weeks.')]);
        }

        $providerId = $request->validated('requested_provider_id');

        if ($providerId !== null && ! $this->bookableProviderIds($service)->contains((int) $providerId)) {
            throw ValidationException::withMessages(['requested_provider_id' => __('That provider is not available for this service. Choose another or let operations assign one.')]);
        }

        $this->drafts->update($service, ['schedule' => [
            'preferred_date' => $date->toDateString(),
            'preferred_window' => $request->validated('preferred_window'),
            'requested_provider_id' => $providerId !== null ? (int) $providerId : null,
        ]]);

        if ($request->input('after') === 'later') {
            return $this->savedForLater($service);
        }

        if ($request->user() === null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('Sign in to submit your request. Your draft is kept for :hours hours.', ['hours' => $this->drafts->ttlHours()])]);

            return redirect()->route('sign-in', [
                'return' => $this->pathForRoute('booking.review', [
                    'locale' => $locale,
                    'serviceId' => $service->id,
                ]),
            ]);
        }

        return to_route('booking.review', ['serviceId' => $service->id]);
    }

    /**
     * Step 3: summary, disclosures, policy and consent.
     */
    public function review(Request $request, string $locale, int $serviceId): Response|RedirectResponse
    {
        $service = $this->findService($serviceId);
        $draft = $this->drafts->get($service);

        if ($draft['details'] === null) {
            return $this->backToDetails($service);
        }

        if ($draft['schedule'] === null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => __('Choose a preferred date and time first.')]);

            return to_route('booking.schedule', ['serviceId' => $service->id]);
        }

        $details = $draft['details'];
        $providerId = $draft['schedule']['requested_provider_id'] ?? null;
        $birthPlaceCityId = Arr::get($details, 'participant.birth_place_city_id');

        return Inertia::render('booking/Review', [
            ...$this->wizardProps($service, $draft),
            'details' => $details,
            'schedule' => $draft['schedule'],
            'resolved' => [
                'city' => isset($details['city_id']) ? City::find($details['city_id'])?->toSummary() : null,
                'birth_place_city' => $birthPlaceCityId ? City::find($birthPlaceCityId)?->translated('name') : null,
                'provider' => $providerId ? Provider::query()->bookable()->with('city')->find($providerId)?->toCard() : null,
            ],
            'attachments' => $this->draftAttachments($draft, $request->user()),
            'submissionKey' => $draft['submission_key'],
            'needsParticipantPermission' => $this->needsParticipantPermission($service, $details),
            'leadTimeHours' => $service->lead_time_hours,
        ]);
    }

    /**
     * Submit the request exactly once per submission key (AC 02).
     */
    public function submit(SubmitBookingRequest $request, string $locale, int $serviceId, BookingRequestService $requests): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $key = (string) $request->validated('submission_key');
        $service = $this->findService($serviceId);

        if ($existing = Booking::query()->where('submission_key', $key)->where('user_id', $user->id)->first()) {
            return $this->submitted($service, $existing, __('We already received this request.'));
        }

        $draft = $this->drafts->get($service);

        if ($draft['details'] === null || $draft['schedule'] === null) {
            return $this->backToDetails($service);
        }

        if (! hash_equals($draft['submission_key'], $key)) {
            throw ValidationException::withMessages(['submission_key' => __('This form is out of date. Please reload the page and try again.')]);
        }

        if ($this->needsParticipantPermission($service, $draft['details']) && ! $request->boolean('participant_permission')) {
            throw ValidationException::withMessages(['participant_permission' => __('Confirm you have permission to share the details of everyone named in this request.')]);
        }

        if (! $this->acceptsNewRequests($service)) {
            throw DomainRuleException::because('SERVICE_PAUSED', __('This service is paused for new requests. Your details were not submitted.'));
        }

        try {
            $booking = $requests->submit($user, $service, $this->toRequestDraft($service, $draft, $user), $key);
        } catch (DomainRuleException $exception) {
            if ($exception->errorCode !== 'LEAD_TIME') {
                throw $exception;
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return to_route('booking.schedule', ['serviceId' => $service->id])
                ->withErrors(['preferred_date' => $exception->getMessage()]);
        } catch (UniqueConstraintViolationException) {
            $booking = Booking::query()->where('submission_key', $key)->where('user_id', $user->id)->firstOrFail();
        }

        return $this->submitted($service, $booking, __('Request :reference submitted. We will review it and send an exact offer before any payment.', ['reference' => $booking->reference]));
    }

    /**
     * "Save and finish later": the draft stays in this visitor's session; the offer page shows a
     * "Continue where you left off" link until it expires.
     */
    private function savedForLater(Service $service): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft saved. Continue from this page any time in the next :hours hours on this device.', ['hours' => $this->drafts->ttlHours()])]);

        return redirect()->to($this->detailUrl($service));
    }

    /**
     * Clear the draft and go to the booking in the account area.
     */
    private function submitted(Service $service, Booking $booking, string $message): RedirectResponse
    {
        $this->drafts->forget($service);

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('account.bookings.show', ['booking' => $booking->id]);
    }

    /**
     * A bookable (or paused, shown as unavailable) service.
     */
    private function findService(int $serviceId): Service
    {
        return Service::query()->with(['category', 'policy'])->whereIn('status', ['published', 'paused'])->findOrFail($serviceId);
    }

    /**
     * Props shared by every wizard step.
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function wizardProps(Service $service, array $draft): array
    {
        return [
            'service' => [
                ...$service->toCard(),
                // Stored (English) values: the form submits them and translates only the labels.
                'languages' => array_values($service->languages ?? []),
                'tradition' => $service->tradition,
                'lead_time_hours' => $service->lead_time_hours,
                'accepts_attachments' => $service->accepts_attachments,
                'requires_birth_details' => $service->requires_birth_details,
                'intake_questions' => $this->intakeQuestions($service),
                'eligibility' => $this->eligibility($service),
                'accepting_requests' => $this->acceptsNewRequests($service),
                'detail_url' => $this->detailUrl($service),
                'policy' => $this->policySummary($service->policy ?? PolicyVersion::current('cancellation-refunds')),
            ],
            'draftMeta' => [
                'saved_at' => $draft['saved_at'],
                'expires_at' => $this->drafts->expiresAt($draft['saved_at']),
                'expired' => $draft['expired'] ?? false,
                'ttl_hours' => $this->drafts->ttlHours(),
            ],
            'timezone' => self::TIMEZONE,
        ];
    }

    /**
     * Public detail URL for the offer.
     */
    private function detailUrl(Service $service): string
    {
        return match ($service->domain) {
            ServiceDomain::Pooja => route('poojas.show', ['serviceSlug' => $service->slug]),
            ServiceDomain::Astrology => route('astrology.service', ['serviceSlug' => $service->slug]),
            ServiceDomain::Vastu => route('vastu.service', ['serviceSlug' => $service->slug]),
        };
    }

    /**
     * Get a same-site route path, including any deployment folder.
     *
     * @param  array<string, int|string>  $parameters
     */
    private function pathForRoute(string $name, array $parameters): string
    {
        $path = parse_url(route($name, $parameters), PHP_URL_PATH);

        if (! is_string($path)) {
            throw new \LogicException("Route [{$name}] did not generate a path.");
        }

        return $path;
    }

    /**
     * Redirect to the first step with a notice.
     */
    private function backToDetails(Service $service): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'info', 'message' => __('Start with your details — your draft may have expired.')]);

        return to_route('booking.details', ['serviceId' => $service->id]);
    }

    /**
     * Ids of approved providers that perform the service.
     *
     * @return Collection<int, int>
     */
    private function bookableProviderIds(Service $service): Collection
    {
        return $service->providers()->bookable()->pluck('providers.id')->map(fn ($id) => (int) $id);
    }

    /**
     * First date that satisfies the service lead time, in IST (mirrors BookingRequestService).
     */
    private function earliestDate(Service $service): CarbonImmutable
    {
        $threshold = CarbonImmutable::now()->addHours($service->lead_time_hours);
        $day = CarbonImmutable::now(self::TIMEZONE)->startOfDay();

        while ($day->endOfDay()->lt($threshold)) {
            $day = $day->addDay();
        }

        return $day;
    }

    /**
     * Lead-time explanation.
     */
    private function leadTimeMessage(Service $service): string
    {
        return __('This service needs at least :hours hours notice. Please choose a later date.', ['hours' => $service->lead_time_hours]);
    }

    /**
     * Open, uncommitted provider slots grouped for availability hints. Hints never confirm a time.
     *
     * @param  list<int>  $providerIds
     * @return list<array{date: string, window: string, provider_id: int}>
     */
    private function availability(Service $service, array $providerIds, string $mode, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($providerIds === []) {
            return [];
        }

        $notBefore = CarbonImmutable::now()->addHours($service->lead_time_hours);

        return AvailabilitySlot::query()
            ->whereIn('provider_id', $providerIds)
            ->where('status', SlotStatus::Open)
            ->where('starts_at', '>=', $from->utc()->max($notBefore->utc()))
            ->where('starts_at', '<', $to->utc())
            ->where(fn ($q) => $q->whereNull('mode')->orWhere('mode', $mode))
            ->withCount(['holds as used_count' => fn ($q) => $q->where(fn ($q) => $q->where('status', HoldStatus::Committed)
                ->orWhere(fn ($q) => $q->where('status', HoldStatus::Active)->where('expires_at', '>', now())))])
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (AvailabilitySlot $slot) => $slot->used_count < $slot->capacity)
            ->map(function (AvailabilitySlot $slot): array {
                $local = $slot->starts_at->setTimezone(self::TIMEZONE);

                return [
                    'date' => $local->toDateString(),
                    'window' => $local->hour < 12 ? 'morning' : ($local->hour < 16 ? 'afternoon' : 'evening'),
                    'provider_id' => $slot->provider_id,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Draft attachments owned by the signed-in user.
     *
     * @param  array<string, mixed>  $draft
     * @return list<array<string, mixed>>
     */
    private function draftAttachments(array $draft, ?User $user): array
    {
        if ($user === null || ($draft['attachment_ids'] ?? []) === []) {
            return [];
        }

        return Attachment::query()
            ->whereIn('id', $draft['attachment_ids'])
            ->where('user_id', $user->id)
            ->whereNull('booking_id')
            ->whereNull('removed_at')
            ->orderBy('created_at')
            ->get()
            ->map->toSummary()
            ->values()
            ->all();
    }

    /**
     * Whether the review must confirm permission to share other people's details.
     *
     * @param  array<string, mixed>  $details
     */
    private function needsParticipantPermission(Service $service, array $details): bool
    {
        return match ($service->domain) {
            ServiceDomain::Pooja => count($details['participants'] ?? []) > 0,
            ServiceDomain::Astrology => (bool) ($details['for_another_adult'] ?? false),
            ServiceDomain::Vastu => false,
        };
    }

    /**
     * Keep only what the chosen mode and domain need (data minimisation, REQ N11).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normaliseDetails(Service $service, array $validated, bool $needsAddress): array
    {
        $details = [
            'mode' => $validated['mode'],
            'contact_name' => trim((string) $validated['contact_name']),
            'contact_phone' => trim((string) $validated['contact_phone']),
            'language' => $validated['language'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'city_id' => $needsAddress || $service->domain === ServiceDomain::Pooja ? ($validated['city_id'] ?? null) : null,
            'postcode' => $needsAddress ? ($validated['postcode'] ?? null) : null,
            'address' => $needsAddress ? ($validated['address'] ?? null) : null,
            'answers' => $this->normaliseAnswers($service, (array) ($validated['answers'] ?? [])),
        ];

        return [...$details, ...match ($service->domain) {
            ServiceDomain::Pooja => [
                'participants' => collect($validated['participants'] ?? [])->map(fn (array $p) => [
                    'name' => trim((string) $p['name']),
                    'relation' => $p['relation'] ?? null,
                    'gotra_unknown' => (bool) ($p['gotra_unknown'] ?? false),
                    'gotra' => ($p['gotra_unknown'] ?? false) ? null : ($p['gotra'] ?? null),
                ])->values()->all(),
                'tradition' => $service->tradition ? ($validated['tradition'] ?? null) : null,
                'purpose' => $validated['purpose'] ?? null,
            ],
            ServiceDomain::Astrology => [
                'goal' => $validated['goal'],
                'questions' => collect($validated['questions'] ?? [])->filter(fn ($q) => filled($q))->values()->all(),
                'participant' => [
                    'name' => trim((string) $validated['participant']['name']),
                    'relation' => $validated['participant']['relation'] ?? null,
                    'birth_date' => $validated['participant']['birth_date'] ?? null,
                    'birth_time_certainty' => $validated['participant']['birth_time_certainty'],
                    'birth_time' => $validated['participant']['birth_time_certainty'] === 'unknown' ? null : ($validated['participant']['birth_time'] ?? null),
                    'birth_place_city_id' => $validated['participant']['birth_place_city_id'] ?? null,
                    'birth_place_text' => empty($validated['participant']['birth_place_city_id']) ? ($validated['participant']['birth_place_text'] ?? null) : null,
                ],
                'for_another_adult' => (bool) ($validated['for_another_adult'] ?? false),
            ],
            ServiceDomain::Vastu => [
                'property_type' => $validated['property_type'],
                'broad_location' => $validated['broad_location'],
                'goal' => $validated['goal'],
                'entrance_facing' => $validated['entrance_facing'] ?? null,
                'plan_north' => $validated['plan_north'] ?? null,
            ],
        }];
    }

    /**
     * The service's own intake questions in the current locale (labels fall back to English).
     *
     * @return list<array{key: string, label: string, type: string, options: list<string>, required: bool, help: string|null}>
     */
    private function intakeQuestions(Service $service): array
    {
        $telugu = app()->getLocale() === 'te';

        return collect($service->intake_questions ?? [])
            ->map(fn (array $question) => [
                'key' => (string) $question['key'],
                'label' => $telugu && filled($question['label_te'] ?? null) ? (string) $question['label_te'] : (string) $question['label'],
                'type' => (string) ($question['type'] ?? 'text'),
                'options' => array_values($question['options'] ?? []),
                'required' => (bool) ($question['required'] ?? false),
                'help' => $question['help'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Eligibility shown before the intake (participant limits, adults only, notes).
     *
     * @return array{min_participants: int|null, max_participants: int|null, adults_only: bool, notes: string|null}|null
     */
    private function eligibility(Service $service): ?array
    {
        $eligibility = $service->eligibility;

        if (! is_array($eligibility) || $eligibility === []) {
            return null;
        }

        return [
            'min_participants' => isset($eligibility['min_participants']) ? (int) $eligibility['min_participants'] : null,
            'max_participants' => isset($eligibility['max_participants']) ? (int) $eligibility['max_participants'] : null,
            'adults_only' => (bool) ($eligibility['adults_only'] ?? false),
            'notes' => $eligibility['notes'] ?? null,
        ];
    }

    /**
     * Keep answers only for the service's current questions, trimmed, with blanks dropped.
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, string>
     */
    private function normaliseAnswers(Service $service, array $answers): array
    {
        return collect($service->intake_questions ?? [])
            ->mapWithKeys(fn (array $question) => [(string) $question['key'] => trim((string) ($answers[$question['key']] ?? ''))])
            ->filter(fn (string $answer) => $answer !== '')
            ->all();
    }

    /**
     * Shape the wizard draft for BookingRequestService::submit().
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function toRequestDraft(Service $service, array $draft, User $user): array
    {
        $details = $draft['details'];
        $schedule = $draft['schedule'];

        [$intake, $participants] = match ($service->domain) {
            ServiceDomain::Pooja => [
                ['purpose' => $details['purpose'] ?? null, 'tradition' => $details['tradition'] ?? null, 'notes' => $details['notes'] ?? null],
                collect($details['participants'] ?? [])->map(fn (array $p) => [
                    'name' => $p['name'],
                    'relation' => $p['relation'] ?? null,
                    'gotra' => $p['gotra_unknown'] ? 'Unknown / prefer not to say' : ($p['gotra'] ?: 'Unknown / prefer not to say'),
                ])->values()->all(),
            ],
            ServiceDomain::Astrology => [
                [
                    'goal' => $details['goal'],
                    'questions' => $details['questions'] ?? [],
                    'for_another_adult' => $details['for_another_adult'] ?? false,
                    'notes' => $details['notes'] ?? null,
                ],
                [$this->astrologyParticipant($details['participant'])],
            ],
            ServiceDomain::Vastu => [
                Arr::only($details, ['property_type', 'broad_location', 'goal', 'entrance_facing', 'plan_north', 'notes']),
                [],
            ],
        };

        if (($details['answers'] ?? []) !== []) {
            $intake['answers'] = $details['answers'];
        }

        $attachmentIds = $service->accepts_attachments
            ? Attachment::query()->whereIn('id', $draft['attachment_ids'] ?? [])->where('user_id', $user->id)
                ->whereNull('booking_id')->whereNull('removed_at')->where('scan_status', 'clean')->pluck('id')->all()
            : [];

        return [
            'mode' => $details['mode'],
            'city_id' => $details['city_id'] ?? null,
            'postcode' => $details['postcode'] ?? null,
            'address' => $details['address'] ?? null,
            'language' => $details['language'] ?? null,
            'preferred_date' => $schedule['preferred_date'],
            'preferred_window' => $schedule['preferred_window'],
            'requested_provider_id' => $schedule['requested_provider_id'] ?? null,
            'contact_name' => $details['contact_name'],
            'contact_phone' => $details['contact_phone'],
            'intake' => $intake,
            'participants' => $participants,
            'attachment_ids' => $attachmentIds,
            'participant_consent' => $this->needsParticipantPermission($service, $details),
        ];
    }

    /**
     * Birth details for an astrology participant, keeping the birthplace timezone separate.
     *
     * @param  array<string, mixed>  $participant
     * @return array<string, mixed>
     */
    private function astrologyParticipant(array $participant): array
    {
        $city = ! empty($participant['birth_place_city_id']) ? City::find($participant['birth_place_city_id']) : null;

        return [
            'name' => $participant['name'],
            'relation' => $participant['relation'] ?? null,
            'birth_date' => $participant['birth_date'] ?? null,
            'birth_time' => $participant['birth_time'] ?? null,
            'birth_time_certainty' => $participant['birth_time_certainty'],
            'birth_place' => $city?->name ?? $participant['birth_place_text'] ?? null,
            'birth_place_city_id' => $city?->id,
            'birth_place_status' => $city ? 'matched' : 'awaiting_clarification',
            'birth_timezone' => $city?->timezone,
        ];
    }
}
