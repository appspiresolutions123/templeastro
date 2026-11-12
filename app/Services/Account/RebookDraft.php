<?php

namespace App\Services\Account;

use App\Enums\BookingStatus;
use App\Enums\ServiceDomain;
use App\Http\Controllers\Booking\Support\BookingDraftStore;
use App\Models\Booking;
use App\Models\Participant;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/**
 * Starts a new booking wizard draft from what the devotee already told us: "Book again" copies
 * the details of an earlier booking, and "Book for this day" picks a date for a family
 * observance. The devotee still checks every step and submits as usual; nothing is sent.
 */
class RebookDraft
{
    /**
     * Statuses after which the same service can be booked again.
     *
     * @var list<BookingStatus>
     */
    public const REBOOKABLE = [BookingStatus::Completed, BookingStatus::Cancelled, BookingStatus::Withdrawn, BookingStatus::Expired];

    /**
     * Gotra stored when the devotee chose "unknown" in the wizard.
     */
    private const UNKNOWN_GOTRA = 'Unknown / prefer not to say';

    /**
     * Days ahead the wizard's date strip covers (the wizard rejects later dates).
     */
    private const WIZARD_DAYS = 21;

    /**
     * Create a new instance.
     */
    public function __construct(private BookingDraftStore $drafts) {}

    /**
     * Whether "Book again" is offered for a booking.
     */
    public function canRebook(Booking $booking): bool
    {
        return in_array($booking->status, self::REBOOKABLE, true)
            && $booking->domain !== ServiceDomain::Pilgrimage
            && $booking->service !== null
            && $booking->service->acceptsRequests();
    }

    /**
     * Copy an earlier booking's details into a fresh draft. Returns the wizard query string
     * values (provider to preselect when still bookable).
     *
     * @return array<string, int>
     */
    public function fromBooking(Booking $booking): array
    {
        $service = $booking->service;
        $provider = $booking->assigned_provider_id ?? $booking->requested_provider_id;
        $bookable = $provider !== null && $service->providers()->bookable()->whereKey($provider)->exists();

        $this->drafts->forget($service);
        $this->drafts->update($service, [
            'details' => $this->details($booking, $service),
            'preselect_provider_id' => $bookable ? (int) $provider : null,
        ]);

        return $bookable ? ['provider' => (int) $provider] : [];
    }

    /**
     * Start a draft for a service on a chosen day (kept only when the wizard can offer that day),
     * optionally for a family member. Returns the wizard query string values.
     *
     * @return array{query: array<string, int>, date_kept: bool}
     */
    public function forDay(User $user, Service $service, string $date, ?Participant $participant = null): array
    {
        $day = CarbonImmutable::parse($date, 'Asia/Kolkata')->startOfDay();
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $earliest = CarbonImmutable::now('Asia/Kolkata')->addHours((int) $service->lead_time_hours)->startOfDay();
        $kept = $day->gte($earliest) && $day->gte($today) && $day->lte($today->addDays(self::WIZARD_DAYS - 1));

        $draft = $this->drafts->get($service);

        $this->drafts->update($service, [
            'schedule' => $kept ? [
                'preferred_date' => $day->toDateString(),
                'preferred_window' => $draft['schedule']['preferred_window'] ?? null,
                'requested_provider_id' => $draft['schedule']['requested_provider_id'] ?? null,
            ] : $draft['schedule'],
        ]);

        $query = $participant !== null && $participant->user_id === $user->id && $service->domain !== ServiceDomain::Vastu
            ? ['for' => $participant->id]
            : [];

        return ['query' => $query, 'date_kept' => $kept];
    }

    /**
     * Wizard details rebuilt from a stored booking (the same shape the details step saves).
     *
     * @return array<string, mixed>
     */
    private function details(Booking $booking, Service $service): array
    {
        $intake = (array) ($booking->intake ?? []);
        $modes = (array) ($service->delivery_modes ?? []);
        $mode = in_array($booking->mode, $modes, true) ? $booking->mode : ($modes[0] ?? $booking->mode);
        $needsAddress = in_array($mode, ['home', 'on_site'], true);

        $details = [
            'mode' => $mode,
            'contact_name' => (string) $booking->contact_name,
            'contact_phone' => (string) $booking->contact_phone,
            'language' => in_array($booking->language, (array) ($service->languages ?? []), true) ? $booking->language : null,
            'notes' => $intake['notes'] ?? null,
            'city_id' => $needsAddress || $service->domain === ServiceDomain::Pooja ? $booking->city_id : null,
            'postcode' => $needsAddress ? $booking->postcode : null,
            'address' => $needsAddress ? $booking->address : null,
            'answers' => array_map('strval', array_filter((array) ($intake['answers'] ?? []), 'is_scalar')),
        ];

        $participants = array_values(array_filter((array) ($booking->participants ?? []), 'is_array'));

        return [...$details, ...match ($service->domain) {
            ServiceDomain::Pooja => [
                'participants' => collect($participants)->map(fn (array $person) => [
                    'name' => (string) ($person['name'] ?? ''),
                    'relation' => $person['relation'] ?? null,
                    'gotra_unknown' => ($person['gotra'] ?? null) === null || $person['gotra'] === self::UNKNOWN_GOTRA,
                    'gotra' => ($person['gotra'] ?? null) === self::UNKNOWN_GOTRA ? null : ($person['gotra'] ?? null),
                ])->filter(fn (array $person) => $person['name'] !== '')->values()->all(),
                'tradition' => $service->tradition ? ($intake['tradition'] ?? null) : null,
                'purpose' => $intake['purpose'] ?? null,
            ],
            ServiceDomain::Astrology => [
                'goal' => (string) ($intake['goal'] ?? ''),
                'questions' => array_values(array_filter((array) ($intake['questions'] ?? []), 'is_string')),
                'participant' => $this->astrologyParticipant($participants[0] ?? []),
                'for_another_adult' => (bool) ($intake['for_another_adult'] ?? false),
            ],
            default => Arr::only($intake, ['property_type', 'broad_location', 'goal', 'entrance_facing', 'plan_north']),
        }];
    }

    /**
     * The astrology participant in the wizard's shape.
     *
     * @param  array<string, mixed>  $person
     * @return array<string, mixed>
     */
    private function astrologyParticipant(array $person): array
    {
        $cityId = $person['birth_place_city_id'] ?? null;

        return [
            'name' => (string) ($person['name'] ?? ''),
            'relation' => $person['relation'] ?? null,
            'birth_date' => $person['birth_date'] ?? null,
            'birth_time_certainty' => $person['birth_time_certainty'] ?? 'known',
            'birth_time' => isset($person['birth_time']) ? substr((string) $person['birth_time'], 0, 5) : null,
            'birth_place_city_id' => $cityId,
            'birth_place_text' => $cityId ? null : ($person['birth_place'] ?? null),
        ];
    }
}
