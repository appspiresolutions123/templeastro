<?php

namespace App\Services\Partners;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMode;
use App\Models\Booking;
use App\Models\Provider;
use App\Services\Calendar\IcsCalendar;
use Carbon\CarbonImmutable;

/**
 * The partner's booking calendar: a month or week grid of assigned bookings for the portal and a
 * private .ics subscription of confirmed bookings. Calendar events carry the service, time,
 * reference and city or remote mode only — never the devotee's name, contact details, address,
 * participants, intake answers or meeting links.
 */
class PartnerCalendar
{
    /**
     * Statuses exported to the partner's calendar app.
     *
     * @var list<BookingStatus>
     */
    public const EXPORTABLE = [
        BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested,
    ];

    /**
     * Statuses shown in the portal calendar (confirmed work, finished work and offered times).
     *
     * @var list<BookingStatus>
     */
    public const VISIBLE = [
        BookingStatus::OfferIssued, BookingStatus::AwaitingPayment, BookingStatus::PaidNeedsResolution,
        BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested,
        BookingStatus::Completed, BookingStatus::NoShow, BookingStatus::FulfilmentException,
    ];

    /**
     * Create a new service instance.
     */
    public function __construct(private PartnerBookingPresenter $presenter) {}

    /**
     * Month or week grid for the portal. The range covers whole Monday-first weeks.
     *
     * @return array{view: 'month'|'week', anchor: string, label_date: string, today: string, timezone: string, start: string, end: string, previous: string, next: string, days: list<string>, bookings: list<array<string, mixed>>}
     */
    public function grid(Provider $provider, string $view, ?string $anchor): array
    {
        $timezone = $provider->timezone ?: 'Asia/Kolkata';
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $date = $anchor !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $anchor) === 1
            ? CarbonImmutable::parse($anchor, $timezone)->startOfDay()
            : $today;

        if ($view === 'week') {
            $start = $date->startOfWeek(CarbonImmutable::MONDAY);
            $end = $start->addDays(7);
            $previous = $start->subWeek();
            $next = $start->addWeek();
        } else {
            $monthStart = $date->startOfMonth();
            $start = $monthStart->startOfWeek(CarbonImmutable::MONDAY);
            $end = $monthStart->endOfMonth()->startOfDay()->endOfWeek(CarbonImmutable::SUNDAY)->addDay()->startOfDay();
            $previous = $monthStart->subMonth();
            $next = $monthStart->addMonth();
        }

        $from = $start->utc()->toDateTimeString();
        $to = $end->utc()->toDateTimeString();

        $bookings = $this->presenter->assigned($provider)
            ->whereIn('status', array_map(fn (BookingStatus $status) => $status->value, self::VISIBLE))
            ->where(fn ($query) => $query
                ->whereBetween('scheduled_start', [$from, $to])
                ->orWhere(fn ($query) => $query->whereNull('scheduled_start')
                    ->whereHas('acceptedQuote', fn ($quote) => $quote->whereBetween('starts_at', [$from, $to])))
                ->orWhere(fn ($query) => $query->whereNull('scheduled_start')->where('status', BookingStatus::OfferIssued)
                    ->whereHas('quotes', fn ($quote) => $quote->where('status', 'issued')->whereBetween('starts_at', [$from, $to]))))
            ->with(['service', 'city', 'acceptedQuote'])
            ->limit(500)
            ->get()
            ->map(fn (Booking $booking) => $this->presenter->row($booking))
            ->filter(fn (array $row) => ($row['scheduled_start'] ?? $row['offer_start']) !== null)
            ->sortBy(fn (array $row) => $row['scheduled_start'] ?? $row['offer_start'])
            ->values()->all();

        $days = [];

        for ($day = $start; $day->lt($end); $day = $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return [
            'view' => $view === 'week' ? 'week' : 'month',
            'anchor' => $date->toDateString(),
            'label_date' => ($view === 'week' ? $start : $date->startOfMonth())->toDateString(),
            'today' => $today->toDateString(),
            'timezone' => $timezone,
            'start' => $start->toDateString(),
            'end' => $end->subDay()->toDateString(),
            'previous' => $previous->toDateString(),
            'next' => $next->toDateString(),
            'days' => $days,
            'bookings' => $bookings,
        ];
    }

    /**
     * Subscription feed of the partner's confirmed bookings from 30 days ago onwards.
     */
    public function feed(Provider $provider): IcsCalendar
    {
        $calendar = new IcsCalendar(__('Temple Astro · :name', ['name' => $provider->name]));

        $this->presenter->assigned($provider)
            ->whereIn('status', array_map(fn (BookingStatus $status) => $status->value, self::EXPORTABLE))
            ->whereNotNull('scheduled_start')
            ->where('scheduled_start', '>=', now()->subDays(30))
            ->with(['service', 'city'])
            ->orderBy('scheduled_start')
            ->limit(1000)
            ->get()
            ->each(fn (Booking $booking) => $this->addBooking($calendar, $booking));

        return $calendar;
    }

    /**
     * Add one booking event: service, time, reference and city or remote mode only.
     */
    private function addBooking(IcsCalendar $calendar, Booking $booking): void
    {
        $start = $booking->scheduled_start;
        $end = $booking->scheduled_end ?? $start->copy()->addMinutes($booking->service?->duration_minutes ?? 60);
        $mode = $booking->mode ? DeliveryMode::tryFrom($booking->mode) : null;
        $title = (string) ($booking->service?->translated('title') ?? __('Temple Astro booking'));
        $location = match ($mode) {
            DeliveryMode::Online => __('Online'),
            DeliveryMode::Phone => __('Phone call'),
            default => $booking->city?->translated('name'),
        };
        $link = url('/partner/bookings/'.$booking->id);

        $description = collect([
            __('Booking reference: :reference', ['reference' => $booking->reference]),
            __('Time: :time IST', ['time' => $start->copy()->setTimezone('Asia/Kolkata')->format('D j M Y, g:i A')]),
            $mode ? __('Mode: :mode', ['mode' => __($mode->label())]) : null,
            __('Venue, joining and devotee details are in your partner portal.'),
            $link,
        ])->filter()->implode("\n");

        $calendar->addTimedEvent(
            'partner-booking-'.$booking->id.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'templeastro'),
            $title,
            $start,
            $end,
            $description,
            $location,
            $link,
        );
    }
}
