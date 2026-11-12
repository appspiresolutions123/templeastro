<?php

namespace App\Services\Account;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMode;
use App\Enums\QuoteStatus;
use App\Http\Requests\Account\CancelBookingRequest;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\Setting;
use App\Services\Bookings\AttachmentService;
use App\Services\Bookings\CancellationService;
use App\Services\Pilgrimage\TripPresenter;

/**
 * Owner-only projections of a booking for the devotee account (U S03, S07, S08).
 * Never used for staff or public responses.
 */
class BookingPresenter
{
    /**
     * Statuses during which meeting access may be shown.
     *
     * @var list<BookingStatus>
     */
    private const MEETING_STATUSES = [
        BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested,
    ];

    /**
     * Create a new presenter instance.
     */
    public function __construct(
        private AttachmentService $attachments,
        private CancellationService $cancellations,
    ) {}

    /**
     * Compact row for lists and dashboard cards.
     *
     * @return array<string, mixed>
     */
    public function listItem(Booking $booking): array
    {
        $service = $booking->service;
        $mode = $booking->mode ? DeliveryMode::tryFrom($booking->mode) : null;

        return [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'status_label' => __($booking->status->label()),
            'tone' => $booking->status->tone(),
            'needs_action' => $this->needsAction($booking),
            'is_terminal' => $booking->status->isTerminal(),
            'domain' => $booking->domain->value,
            'domain_label' => __($booking->domain->label()),
            'service' => [
                'id' => $service?->id,
                'title' => $service?->translated('title') ?? __('Service'),
                'slug' => $service?->slug,
                'domain' => $booking->domain->value,
            ],
            'mode' => $booking->mode,
            'mode_label' => $mode ? __($mode->label()) : null,
            'timezone' => $booking->timezone,
            'scheduled_start' => $booking->scheduled_start?->toIso8601String(),
            'scheduled_end' => $booking->scheduled_end?->toIso8601String(),
            'preferred_date' => $booking->preferred_date?->toDateString(),
            'preferred_window' => $booking->preferred_window,
            'provider_name' => $booking->assignedProvider?->translated('name'),
            'next_action' => $this->nextAction($booking),
            'can_rebook' => $booking->status === BookingStatus::Completed && app(RebookDraft::class)->canRebook($booking),
            'updated_at' => $booking->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Full owner detail for U S08.
     *
     * @return array<string, mixed>
     */
    public function detail(Booking $booking): array
    {
        $booking->loadMissing(['service.category', 'assignedProvider.city', 'requestedProvider.city', 'city', 'policy', 'acceptedQuote.provider.city']);

        $openQuote = $booking->openQuote();
        $estimate = $this->cancellations->estimate($booking);
        $policy = $booking->policy;
        $service = $booking->service;

        return [
            'booking' => [
                ...$this->listItem($booking),
                'version' => $booking->version,
                'language' => $booking->language,
                'city' => $booking->city?->translated('name'),
                'postcode' => $booking->postcode,
                'address' => $booking->address,
                'contact_name' => $booking->contact_name,
                'contact_phone' => $booking->contact_phone,
                'intake' => $this->intakeRows($booking->intake ?? []),
                'participants' => array_values(array_map(fn ($p) => is_array($p) ? $this->intakeRows($p) : [], $booking->participants ?? [])),
                'clarification_request' => $booking->status === BookingStatus::AwaitingClarification ? $booking->clarification_request : null,
                'cancellation_reason' => $this->cancellationReason($booking->cancellation_reason),
                'cancelled_by' => $booking->cancelled_by,
                'cancelled_at' => $booking->cancelled_at?->toIso8601String(),
                'exception_reason' => $booking->status === BookingStatus::PaidNeedsResolution || $booking->status === BookingStatus::FulfilmentException ? $booking->exception_reason : null,
                'submitted_at' => $booking->submitted_at?->toIso8601String(),
                'confirmed_at' => $booking->confirmed_at?->toIso8601String(),
                'completed_at' => $booking->completed_at?->toIso8601String(),
            ],
            'service' => [
                'id' => $service?->id,
                'title' => $service?->translated('title'),
                'slug' => $service?->slug,
                'domain' => $booking->domain->value,
                'duration_minutes' => $service?->duration_minutes,
                'preparation' => array_values($service?->preparation ?? []),
                'materials' => array_values($service?->materials ?? []),
                'deliverables' => array_values($service?->deliverables ?? []),
            ],
            'policy' => $policy ? [
                'title' => $policy->title,
                'version' => $policy->version,
                'slug' => $policy->slug,
                'tiers' => $policy->cancellationTiers(),
            ] : null,
            'provider' => $booking->assignedProvider?->toCard(),
            'requestedProvider' => $booking->assignedProvider ? null : $booking->requestedProvider?->toCard(),
            'timeline' => $booking->events()->where('visibility', 'public')->get()
                ->map(fn (BookingEvent $event) => $event->toTimeline(false))
                ->values(),
            'offer' => in_array($booking->status, [BookingStatus::OfferIssued, BookingStatus::AwaitingPayment], true) ? $openQuote?->toSummary() : null,
            'rescheduleProposal' => $booking->status === BookingStatus::RescheduleRequested ? $openQuote?->toSummary() : null,
            'acceptedQuote' => $booking->acceptedQuote?->toSummary(),
            'meeting' => $this->meeting($booking),
            'attachments' => $this->files($booking, 'floor_plan'),
            'deliverables' => $this->files($booking, 'deliverable'),
            'payments' => $booking->payments()->get()->map->toSummary()->values(),
            'refunds' => $booking->refunds()->get()->map->toSummary()->values(),
            'actions' => [
                'can_reschedule' => $this->canReschedule($booking),
                'can_cancel' => $estimate['eligible'],
                'cancel_mode' => $estimate['mode'],
                'has_receipt' => $booking->capturedPayment() !== null,
                'can_pay' => in_array($booking->status, [BookingStatus::OfferIssued, BookingStatus::AwaitingPayment], true) && $openQuote !== null && ! $openQuote->expires_at->isPast(),
                'can_rebook' => app(RebookDraft::class)->canRebook($booking),
            ],
            'trip' => app(TripPresenter::class)->forOwner($booking),
        ];
    }

    /**
     * Whether a devotee may ask to move this booking (confirmed and more than 24 hours away).
     */
    public function canReschedule(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Confirmed
            && $booking->scheduled_start !== null
            && $booking->scheduled_start->gt(now()->addHours(24));
    }

    /**
     * Whether the devotee should act next (includes paid exceptions and pending reschedule offers).
     */
    public function needsAction(Booking $booking): bool
    {
        if ($booking->status->needsUserAction() || $booking->status === BookingStatus::PaidNeedsResolution) {
            return true;
        }

        return $booking->status === BookingStatus::RescheduleRequested
            && $booking->quotes()->where('status', QuoteStatus::Issued)->exists();
    }

    /**
     * Minutes before the start when meeting access opens.
     */
    public static function meetingLeadMinutes(): int
    {
        return (int) Setting::get('operations.meeting_link_lead_minutes', 120);
    }

    /**
     * Meeting access shown only to the owner inside the configured window.
     *
     * @return array<string, mixed>|null
     */
    public function meeting(Booking $booking): ?array
    {
        $remote = in_array($booking->mode, [DeliveryMode::Online->value, DeliveryMode::Phone->value], true);

        if (! $remote || ! in_array($booking->status, self::MEETING_STATUSES, true) || $booking->scheduled_start === null) {
            return null;
        }

        $opensAt = $booking->scheduled_start->copy()->subMinutes(self::meetingLeadMinutes());
        $endsAt = $booking->scheduled_end ?? $booking->scheduled_start->copy()->addMinutes($booking->service?->duration_minutes ?? 60);
        $state = match (true) {
            now()->lt($opensAt) => 'not_yet',
            now()->gt($endsAt) => 'ended',
            default => 'open',
        };

        return [
            'state' => $state,
            'opens_at' => $opensAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
            'lead_minutes' => self::meetingLeadMinutes(),
            'url' => $state === 'open' ? $booking->meeting_url : null,
            'instructions' => $state === 'open' ? $booking->meeting_instructions : null,
            'missing' => $state === 'open' && blank($booking->meeting_url),
        ];
    }

    /**
     * The single most important next step for the devotee.
     *
     * @return array{kind: string, label: string}|null
     */
    private function nextAction(Booking $booking): ?array
    {
        return match ($booking->status) {
            BookingStatus::OfferIssued => ['kind' => 'checkout', 'label' => __('Review offer and pay')],
            BookingStatus::AwaitingPayment => ['kind' => 'checkout', 'label' => __('Complete payment')],
            BookingStatus::AwaitingClarification => ['kind' => 'clarification', 'label' => __('Add the requested details')],
            BookingStatus::PaidNeedsResolution => ['kind' => 'resolution', 'label' => __('See how we are resolving this')],
            BookingStatus::RescheduleRequested => $this->needsAction($booking) ? ['kind' => 'reschedule', 'label' => __('Review the proposed time')] : null,
            default => null,
        };
    }

    /**
     * Owner-visible files of a kind with short-lived download links for clean files.
     *
     * @return list<array<string, mixed>>
     */
    private function files(Booking $booking, string $kind): array
    {
        return $booking->attachments()
            ->where('kind', $kind)
            ->where('visible_to_owner', true)
            ->whereNull('removed_at')
            ->when($kind === 'deliverable', fn ($query) => $query->where('scan_status', 'clean'))
            ->orderBy('created_at')
            ->get()
            ->map(fn (Attachment $file) => [...$file->toSummary(), 'download_url' => $this->attachments->temporaryUrl($file)])
            ->values()
            ->all();
    }

    /**
     * Turn an intake array into labelled rows for display.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, label: string, value: string}>
     */
    private function intakeRows(array $data): array
    {
        $rows = [];

        foreach ($data as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if (is_bool($value)) {
                $value = $value ? __('Yes') : __('No');
            } elseif (is_array($value)) {
                $value = collect($value)->flatten()->filter(fn ($v) => is_scalar($v))->implode(', ');
            }

            $rows[] = [
                'key' => (string) $key,
                'label' => __(ucfirst(str_replace('_', ' ', (string) $key))),
                'value' => (string) $value,
            ];
        }

        return $rows;
    }

    /**
     * The devotee's chosen cancellation reason in the current language (any typed note stays as written).
     */
    private function cancellationReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        foreach (CancelBookingRequest::REASONS as $label) {
            if ($reason === $label || str_starts_with($reason, $label.': ')) {
                return __($label).substr($reason, strlen($label));
            }
        }

        return $reason;
    }
}
