<?php

namespace App\Services\Partners;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMode;
use App\Enums\QuoteStatus;
use App\Enums\ServiceDomain;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\Provider;
use App\Services\Bookings\AttachmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Least-data projection of bookings for the assigned expert (PRD: the assigned provider gets only
 * what is needed to deliver the service). Never exposes payments, devotee phone or email, or
 * other providers' bookings. Personal details appear only once the booking is confirmed.
 */
class PartnerBookingPresenter
{
    /** Hours before the start when a home or on-site venue address becomes visible. */
    public const ADDRESS_WINDOW_HOURS = 72;

    /**
     * Create a new presenter instance.
     */
    public function __construct(private AttachmentService $attachments) {}

    /**
     * Bookings assigned to the provider (never drafts).
     *
     * @return Builder<Booking>
     */
    public function assigned(Provider $provider): Builder
    {
        return Booking::query()
            ->where('assigned_provider_id', $provider->id)
            ->where('status', '!=', BookingStatus::Draft);
    }

    /**
     * List row.
     *
     * @return array<string, mixed>
     */
    public function row(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'service' => $booking->service?->translated('title'),
            'domain' => $booking->domain->value,
            'status' => $booking->status->value,
            'status_label' => __($booking->status->label()),
            'tone' => $booking->status->tone(),
            'scheduled_start' => $booking->scheduled_start?->toIso8601String(),
            'scheduled_end' => $booking->scheduled_end?->toIso8601String(),
            'preferred_date' => $booking->preferred_date?->toDateString(),
            ...$this->offeredTime($booking),
            'timezone' => $booking->timezone ?: 'Asia/Kolkata',
            'mode' => $booking->mode,
            'mode_label' => $this->modeLabel($booking->mode),
            'city' => $booking->city?->translated('name'),
            'acknowledged' => $booking->provider_acknowledged_at !== null,
            'confirmed' => $booking->status->isConfirmedBooking(),
            'can_acknowledge' => $this->canAcknowledge($booking),
        ];
    }

    /**
     * The time on the devotee's offer while the booking is not yet confirmed: the accepted offer
     * while payment is pending, or the latest offer to this partner awaiting the devotee's answer.
     * `time_state` tells the partner how firm the time is.
     *
     * @return array{offer_start: string|null, offer_end: string|null, time_state: 'scheduled'|'awaiting_payment'|'offered'|'requested'|'none'}
     */
    public function offeredTime(Booking $booking): array
    {
        if ($booking->scheduled_start !== null) {
            return ['offer_start' => null, 'offer_end' => null, 'time_state' => 'scheduled'];
        }

        $quote = match ($booking->status) {
            BookingStatus::AwaitingPayment, BookingStatus::PaidNeedsResolution => $booking->acceptedQuote,
            BookingStatus::OfferIssued => $booking->quotes()
                ->where('status', QuoteStatus::Issued)
                ->where('provider_id', $booking->assigned_provider_id)
                ->first(),
            default => null,
        };

        if ($quote?->starts_at !== null) {
            return [
                'offer_start' => $quote->starts_at->toIso8601String(),
                'offer_end' => $quote->ends_at?->toIso8601String(),
                'time_state' => $booking->status === BookingStatus::OfferIssued ? 'offered' : 'awaiting_payment',
            ];
        }

        return ['offer_start' => null, 'offer_end' => null, 'time_state' => $booking->preferred_date !== null ? 'requested' : 'none'];
    }

    /**
     * Partner-facing label for a booking's delivery mode.
     */
    private function modeLabel(?string $mode): ?string
    {
        if ($mode === null) {
            return null;
        }

        $known = DeliveryMode::tryFrom($mode);

        return $known ? app(PartnerPortal::class)->modeLabel($known) : $mode;
    }

    /**
     * Detail with the least data required for fulfilment.
     *
     * @return array<string, mixed>
     */
    public function detail(Booking $booking): array
    {
        $confirmed = $booking->status->isConfirmedBooking();

        return [
            ...$this->row($booking),
            'language' => $booking->language,
            'preferred_window' => $booking->preferred_window,
            'acknowledged_at' => $booking->provider_acknowledged_at?->toIso8601String(),
            'details_shared' => $confirmed,
            'contact_first_name' => $confirmed ? $this->firstName($booking->contact_name) : null,
            'address' => $confirmed && $this->addressVisible($booking) ? $booking->address : null,
            'address_hidden_reason' => $confirmed ? $this->addressHiddenReason($booking) : null,
            'postcode' => $confirmed && $this->addressVisible($booking) ? $booking->postcode : null,
            'meeting_url' => $confirmed && $booking->mode === DeliveryMode::Online->value ? $booking->meeting_url : null,
            'meeting_instructions' => $confirmed && in_array($booking->mode, [DeliveryMode::Online->value, DeliveryMode::Phone->value], true) ? $booking->meeting_instructions : null,
            'participants' => $confirmed ? $this->participants($booking) : [],
            'birth_details' => $confirmed && $booking->domain === ServiceDomain::Astrology ? $this->birthDetails($booking) : null,
            'intake' => $confirmed ? $this->intake($booking) : [],
            'questions' => $confirmed && $booking->domain === ServiceDomain::Astrology ? array_values(array_filter((array) ($booking->intake['questions'] ?? []), 'is_string')) : [],
            'answers' => $confirmed ? $this->answers($booking) : [],
            'floor_plans' => $confirmed && $booking->domain === ServiceDomain::Vastu ? $this->floorPlans($booking) : [],
        ];
    }

    /**
     * Whether the assigned provider may acknowledge the appointment now.
     */
    public function canAcknowledge(Booking $booking): bool
    {
        return $booking->provider_acknowledged_at === null
            && in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested], true);
    }

    /**
     * Venue address is shared for home or on-site bookings from 72 hours before the start until the day ends.
     */
    public function addressVisible(Booking $booking): bool
    {
        if (! DeliveryMode::tryFrom((string) $booking->mode)?->needsAddress() || $booking->scheduled_start === null) {
            return false;
        }

        $opensAt = $booking->scheduled_start->copy()->subHours(self::ADDRESS_WINDOW_HOURS);
        $closesAt = ($booking->scheduled_end ?? $booking->scheduled_start)->copy()->addHours(12);

        return now()->between($opensAt, $closesAt);
    }

    /**
     * Why the address is not shown yet (null when shown or not applicable).
     */
    private function addressHiddenReason(Booking $booking): ?string
    {
        if (! DeliveryMode::tryFrom((string) $booking->mode)?->needsAddress() || $this->addressVisible($booking)) {
            return null;
        }

        return __('The venue address is shared 72 hours before the start time.');
    }

    /**
     * First name only.
     */
    private function firstName(?string $name): ?string
    {
        $first = Str::of((string) $name)->trim()->explode(' ')->first();

        return filled($first) ? (string) $first : null;
    }

    /**
     * Ritual participants: names and gotra only.
     *
     * @return list<array{name: string, gotra: string|null}>
     */
    private function participants(Booking $booking): array
    {
        if ($booking->domain !== ServiceDomain::Pooja) {
            return [];
        }

        return collect($booking->participants ?? [])
            ->filter(fn ($participant) => is_array($participant) && filled($participant['name'] ?? null))
            ->map(fn (array $participant) => [
                'name' => (string) $participant['name'],
                'gotra' => isset($participant['gotra']) && $participant['gotra'] !== '' ? (string) $participant['gotra'] : null,
            ])
            ->values()->all();
    }

    /**
     * Birth details for an astrology consultation.
     *
     * @return array{name: string|null, birth_date: string|null, birth_time: string|null, birth_time_certainty: string|null, birth_place: string|null, birth_timezone: string|null}|null
     */
    private function birthDetails(Booking $booking): ?array
    {
        $participant = collect($booking->participants ?? [])->first(fn ($p) => is_array($p));

        if (! is_array($participant)) {
            return null;
        }

        return [
            'name' => $participant['name'] ?? null,
            'birth_date' => $participant['birth_date'] ?? null,
            'birth_time' => $participant['birth_time'] ?? null,
            'birth_time_certainty' => $participant['birth_time_certainty'] ?? null,
            'birth_place' => $participant['birth_place'] ?? null,
            'birth_timezone' => $participant['birth_timezone'] ?? null,
        ];
    }

    /**
     * Service-relevant intake (purpose, goal, property details); never contact data.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    private function intake(Booking $booking): array
    {
        $keys = match ($booking->domain) {
            ServiceDomain::Pooja => ['purpose', 'tradition', 'notes'],
            ServiceDomain::Astrology => ['goal', 'for_another_adult', 'notes'],
            ServiceDomain::Vastu => ['property_type', 'broad_location', 'goal', 'entrance_facing', 'plan_north', 'notes'],
            ServiceDomain::Pilgrimage => ['adults', 'children', 'notes'],
        };

        return $this->rows(array_intersect_key((array) ($booking->intake ?? []), array_flip($keys)));
    }

    /**
     * Answers to the service's own intake questions, labelled from the service definition.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    private function answers(Booking $booking): array
    {
        $answers = $booking->intake['answers'] ?? [];

        if (! is_array($answers)) {
            return [];
        }

        $labels = collect($booking->service?->intake_questions ?? [])->pluck('label', 'key');

        return array_map(
            fn (array $row) => [...$row, 'label' => (string) ($labels[$row['key']] ?? $row['label'])],
            $this->rows($answers),
        );
    }

    /**
     * Clean floor plans with short-lived signed download links.
     *
     * @return list<array{id: string, name: string, mime: string, size: int, url: string|null}>
     */
    private function floorPlans(Booking $booking): array
    {
        return $booking->attachments()
            ->where('kind', 'floor_plan')
            ->whereNull('removed_at')
            ->where('scan_status', 'clean')
            ->get()
            ->map(fn (Attachment $attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => (int) $attachment->size,
                'url' => $this->attachments->temporaryUrl($attachment),
            ])
            ->values()->all();
    }

    /**
     * Key/value display rows, skipping empty values.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, label: string, value: string}>
     */
    private function rows(array $data): array
    {
        return collect($data)
            ->map(fn ($value, $key) => [
                'key' => (string) $key,
                'label' => __(Str::headline((string) $key)),
                'value' => match (true) {
                    is_bool($value) => $value ? __('Yes') : __('No'),
                    is_array($value) => implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : (string) json_encode($v), $value)),
                    default => (string) $value,
                },
            ])
            ->filter(fn (array $row) => $row['value'] !== '')
            ->values()->all();
    }
}
