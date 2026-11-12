<?php

namespace App\Services\Reports;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ServiceDomain;
use App\Models\Booking;
use App\Models\PaymentAttempt;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\PilgrimageTrip;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Operations reports over real bookings, quotes, payments, refunds and pilgrimage seats for an
 * IST date range (weeks start on Monday). Aggregation happens in PHP over narrow column sets so
 * the same code works on SQLite and MySQL.
 */
class OperationsReport
{
    /**
     * Timezone used for day and week boundaries.
     */
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * Hours from submission within which a first offer is due (dashboard "overdue" rule).
     */
    public const OFFER_SLA_HOURS = 24;

    /**
     * Longest range a report covers.
     */
    public const MAX_DAYS = 366;

    /**
     * Statuses in which a request is still waiting for an offer.
     *
     * @var list<BookingStatus>
     */
    private const AWAITING_OFFER = [BookingStatus::Submitted, BookingStatus::UnderReview, BookingStatus::AwaitingClarification];

    /**
     * Build every report section. Revenue is only computed for viewers who may see payments.
     *
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to, bool $withRevenue): array
    {
        $start = $from->startOfDay();
        $end = $to->endOfDay();
        $weeks = $this->weeks($start, $end);

        $bookings = Booking::query()
            ->whereNotNull('submitted_at')
            ->whereBetween('submitted_at', [$start->utc(), $end->utc()])
            ->get(['id', 'domain', 'status', 'submitted_at', 'completed_at', 'service_id', 'assigned_provider_id', 'requested_provider_id']);

        $ids = $bookings->pluck('id');
        $firstOffers = $this->firstOfferTimes($ids);
        $paid = $this->paidBookingIds($ids);

        return [
            'weeks' => array_column($weeks, 'label'),
            'summary' => $this->summary($bookings, $firstOffers, $paid),
            'bookingsByWeek' => $this->bookingsByWeek($bookings, $weeks),
            'funnel' => $this->funnel($bookings, $firstOffers, $paid),
            'timeToOffer' => $this->timeToOffer($bookings, $firstOffers),
            'revenue' => $withRevenue ? $this->revenue($start, $end, $weeks) : null,
            'topServices' => $this->topServices($bookings),
            'topProviders' => $this->topProviders($bookings),
            'pilgrimage' => $this->pilgrimage($start, $end, $weeks),
        ];
    }

    /**
     * Monday-start IST weeks overlapping the range.
     *
     * @return list<array{key: string, label: string}>
     */
    public function weeks(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $weeks = [];
        $cursor = $start->startOfWeek(CarbonInterface::MONDAY);

        while ($cursor->lte($end)) {
            $weeks[] = ['key' => $cursor->toDateString(), 'label' => $cursor->format('j M')];
            $cursor = $cursor->addWeek();
        }

        return $weeks;
    }

    /**
     * Headline figures for the range.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  array<string, CarbonImmutable>  $firstOffers
     * @param  array<string, true>  $paid
     * @return array{requests: int, completed: int, paid: int, conversion: float|null}
     */
    private function summary(Collection $bookings, array $firstOffers, array $paid): array
    {
        $requests = $bookings->count();
        $completed = $bookings->filter(fn (Booking $b) => $this->isCompleted($b))->count();

        return [
            'requests' => $requests,
            'completed' => $completed,
            'paid' => count($paid),
            'conversion' => $requests > 0 ? round(count($paid) / $requests * 100, 1) : null,
        ];
    }

    /**
     * Requests submitted per week, split by domain.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  list<array{key: string, label: string}>  $weeks
     * @return list<array{domain: string, label: string, counts: list<int>, total: int}>
     */
    private function bookingsByWeek(Collection $bookings, array $weeks): array
    {
        $index = array_flip(array_column($weeks, 'key'));
        $series = [];

        foreach (ServiceDomain::cases() as $domain) {
            $series[$domain->value] = ['domain' => $domain->value, 'label' => $domain->label(), 'counts' => array_fill(0, count($weeks), 0), 'total' => 0];
        }

        foreach ($bookings as $booking) {
            $key = $this->weekKey($booking->submitted_at);
            $domain = $booking->domain->value;

            if (isset($index[$key], $series[$domain])) {
                $series[$domain]['counts'][$index[$key]]++;
                $series[$domain]['total']++;
            }
        }

        return array_values($series);
    }

    /**
     * Cohort funnel for requests submitted in the range.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  array<string, CarbonImmutable>  $firstOffers
     * @param  array<string, true>  $paid
     * @return list<array{key: string, label: string, count: int, rate: float|null}>
     */
    private function funnel(Collection $bookings, array $firstOffers, array $paid): array
    {
        $requested = $bookings->count();
        $steps = [
            ['key' => 'requested', 'label' => 'Requested', 'count' => $requested],
            ['key' => 'offered', 'label' => 'Offer issued', 'count' => $bookings->filter(fn (Booking $b) => isset($firstOffers[$b->id]))->count()],
            ['key' => 'paid', 'label' => 'Paid', 'count' => $bookings->filter(fn (Booking $b) => isset($paid[$b->id]))->count()],
            ['key' => 'completed', 'label' => 'Completed', 'count' => $bookings->filter(fn (Booking $b) => $this->isCompleted($b))->count()],
        ];

        return array_map(fn (array $step) => $step + ['rate' => $requested > 0 ? round($step['count'] / $requested * 100, 1) : null], $steps);
    }

    /**
     * Average and median hours from submission to the first offer, and offer SLA breaches.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  array<string, CarbonImmutable>  $firstOffers
     * @return array{sla_hours: int, offered: int, average_hours: float|null, median_hours: float|null, within_sla: int, late_offers: int, waiting_overdue: int, sla_rate: float|null, by_domain: list<array{domain: string, label: string, offered: int, average_hours: float|null, breaches: int}>}
     */
    private function timeToOffer(Collection $bookings, array $firstOffers): array
    {
        $now = CarbonImmutable::now();
        $rows = $bookings->map(function (Booking $booking) use ($firstOffers, $now): array {
            $offeredAt = $firstOffers[$booking->id] ?? null;
            $submitted = CarbonImmutable::parse($booking->submitted_at);
            $hours = $offeredAt ? max(0, $submitted->diffInMinutes($offeredAt) / 60) : null;
            $waitingOverdue = $offeredAt === null
                && in_array($booking->status, self::AWAITING_OFFER, true)
                && $submitted->addHours(self::OFFER_SLA_HOURS)->lt($now);

            return [
                'domain' => $booking->domain,
                'hours' => $hours,
                'late' => $hours !== null && $hours > self::OFFER_SLA_HOURS,
                'waiting_overdue' => $waitingOverdue,
            ];
        });

        $offered = $rows->whereNotNull('hours');
        $late = $offered->where('late', true)->count();
        $waiting = $rows->where('waiting_overdue', true)->count();
        $measured = $offered->count() + $waiting;

        return [
            'sla_hours' => self::OFFER_SLA_HOURS,
            'offered' => $offered->count(),
            'average_hours' => $offered->isEmpty() ? null : round((float) $offered->avg('hours'), 2),
            'median_hours' => $offered->isEmpty() ? null : round((float) $offered->median('hours'), 2),
            'within_sla' => $offered->count() - $late,
            'late_offers' => $late,
            'waiting_overdue' => $waiting,
            'sla_rate' => $measured > 0 ? round(($offered->count() - $late) / $measured * 100, 1) : null,
            'by_domain' => collect(ServiceDomain::cases())->map(function (ServiceDomain $domain) use ($rows): array {
                $mine = $rows->filter(fn (array $row) => $row['domain'] === $domain);
                $hours = $mine->whereNotNull('hours');

                return [
                    'domain' => $domain->value,
                    'label' => $domain->label(),
                    'offered' => $hours->count(),
                    'average_hours' => $hours->isEmpty() ? null : round((float) $hours->avg('hours'), 2),
                    'breaches' => $mine->where('late', true)->count() + $mine->where('waiting_overdue', true)->count(),
                ];
            })->filter(fn (array $row) => $row['offered'] > 0 || $row['breaches'] > 0)->values()->all(),
        ];
    }

    /**
     * Payments captured and refunds paid out per week (minor units, INR).
     *
     * @param  list<array{key: string, label: string}>  $weeks
     * @return array{captured: list<int>, refunded: list<int>, total_captured: int, total_refunded: int, net: int, payments: int, refunds: int}
     */
    private function revenue(CarbonImmutable $start, CarbonImmutable $end, array $weeks): array
    {
        $index = array_flip(array_column($weeks, 'key'));
        $captured = array_fill(0, count($weeks), 0);
        $refunded = array_fill(0, count($weeks), 0);

        $payments = PaymentAttempt::query()
            ->where('status', PaymentStatus::Captured)
            ->whereBetween('captured_at', [$start->utc(), $end->utc()])
            ->get(['amount_minor', 'captured_at']);

        foreach ($payments as $payment) {
            $key = $this->weekKey($payment->captured_at);

            if (isset($index[$key])) {
                $captured[$index[$key]] += (int) $payment->amount_minor;
            }
        }

        $refunds = Refund::query()
            ->where('status', RefundStatus::Succeeded)
            ->whereBetween('processed_at', [$start->utc(), $end->utc()])
            ->get(['amount_minor', 'processed_at']);

        foreach ($refunds as $refund) {
            $key = $this->weekKey($refund->processed_at);

            if (isset($index[$key])) {
                $refunded[$index[$key]] += (int) $refund->amount_minor;
            }
        }

        return [
            'captured' => $captured,
            'refunded' => $refunded,
            'total_captured' => array_sum($captured),
            'total_refunded' => array_sum($refunded),
            'net' => array_sum($captured) - array_sum($refunded),
            'payments' => $payments->count(),
            'refunds' => $refunds->count(),
        ];
    }

    /**
     * Services with the most requests in the range.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return list<array{id: int, name: string, requests: int, completed: int}>
     */
    private function topServices(Collection $bookings): array
    {
        return $this->top($bookings, fn (Booking $b) => $b->service_id, fn (array $ids) => Service::query()->whereIn('id', $ids)->pluck('title', 'id'));
    }

    /**
     * Providers (assigned, else requested) with the most requests in the range.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return list<array{id: int, name: string, requests: int, completed: int}>
     */
    private function topProviders(Collection $bookings): array
    {
        return $this->top($bookings, fn (Booking $b) => $b->assigned_provider_id ?? $b->requested_provider_id, fn (array $ids) => Provider::query()->whereIn('id', $ids)->pluck('name', 'id'));
    }

    /**
     * Group, count and name the five busiest records.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  callable(Booking): (int|null)  $key
     * @param  callable(list<int>): Collection<int, string>  $names
     * @return list<array{id: int, name: string, requests: int, completed: int}>
     */
    private function top(Collection $bookings, callable $key, callable $names): array
    {
        $groups = $bookings->filter(fn (Booking $b) => $key($b) !== null)->groupBy(fn (Booking $b) => (int) $key($b))
            ->map(fn (Collection $items, int $id) => [
                'id' => $id,
                'requests' => $items->count(),
                'completed' => $items->filter(fn (Booking $b) => $this->isCompleted($b))->count(),
            ])
            ->sortByDesc(fn (array $row) => [$row['requests'], $row['completed']])
            ->take(5)
            ->values();

        $labels = $names($groups->pluck('id')->all());

        return $groups->map(fn (array $row) => ['id' => $row['id'], 'name' => (string) ($labels[$row['id']] ?? "#{$row['id']}"), 'requests' => $row['requests'], 'completed' => $row['completed']])->all();
    }

    /**
     * Pilgrimage seats committed per week, busiest packages and fill of departures in the range.
     *
     * @param  list<array{key: string, label: string}>  $weeks
     * @return array{seats: list<int>, total_seats: int, trips: int, packages: list<array{id: int, name: string, seats: int}>, departures: int, capacity: int, sold: int, fill_rate: float|null}
     */
    private function pilgrimage(CarbonImmutable $start, CarbonImmutable $end, array $weeks): array
    {
        $index = array_flip(array_column($weeks, 'key'));
        $seats = array_fill(0, count($weeks), 0);

        $trips = PilgrimageTrip::query()
            ->whereNotNull('seats_committed_at')
            ->whereNull('seats_released_at')
            ->whereBetween('seats_committed_at', [$start->utc(), $end->utc()])
            ->get(['pilgrimage_package_id', 'adults', 'children', 'seniors', 'seats_committed_at']);

        $byPackage = [];

        foreach ($trips as $trip) {
            $count = (int) $trip->adults + (int) $trip->children + (int) $trip->seniors;
            $key = $this->weekKey($trip->seats_committed_at);

            if (isset($index[$key])) {
                $seats[$index[$key]] += $count;
            }

            $byPackage[(int) $trip->pilgrimage_package_id] = ($byPackage[(int) $trip->pilgrimage_package_id] ?? 0) + $count;
        }

        arsort($byPackage);
        $top = array_slice($byPackage, 0, 5, true);
        $names = PilgrimagePackage::query()->whereIn('id', array_keys($top))->pluck('title', 'id');

        $departures = PilgrimageDeparture::query()
            ->whereBetween('starts_on', [$start->toDateString(), $end->toDateString()])
            ->where('status', '!=', 'cancelled')
            ->get(['seats_total', 'seats_left']);
        $capacity = (int) $departures->sum('seats_total');
        $sold = (int) $departures->sum(fn (PilgrimageDeparture $d) => max(0, (int) $d->seats_total - (int) $d->seats_left));

        return [
            'seats' => $seats,
            'total_seats' => array_sum($seats),
            'trips' => $trips->count(),
            'packages' => collect($top)->map(fn (int $count, int $id) => ['id' => $id, 'name' => (string) ($names[$id] ?? "#{$id}"), 'seats' => $count])->values()->all(),
            'departures' => $departures->count(),
            'capacity' => $capacity,
            'sold' => $sold,
            'fill_rate' => $capacity > 0 ? round($sold / $capacity * 100, 1) : null,
        ];
    }

    /**
     * Earliest offer per booking.
     *
     * @param  Collection<int, string>  $ids
     * @return array<string, CarbonImmutable>
     */
    private function firstOfferTimes(Collection $ids): array
    {
        $first = [];

        foreach ($ids->chunk(500) as $chunk) {
            Quote::query()->whereIn('booking_id', $chunk->all())
                ->selectRaw('booking_id, min(created_at) as first_at')
                ->groupBy('booking_id')
                ->get()
                ->each(function (Quote $quote) use (&$first): void {
                    $first[(string) $quote->booking_id] = CarbonImmutable::parse($quote->getAttribute('first_at'), 'UTC');
                });
        }

        return $first;
    }

    /**
     * Bookings with a captured payment.
     *
     * @param  Collection<int, string>  $ids
     * @return array<string, true>
     */
    private function paidBookingIds(Collection $ids): array
    {
        $paid = [];

        foreach ($ids->chunk(500) as $chunk) {
            foreach (PaymentAttempt::query()->whereIn('booking_id', $chunk->all())->where('status', PaymentStatus::Captured)->distinct()->pluck('booking_id') as $id) {
                $paid[(string) $id] = true;
            }
        }

        return $paid;
    }

    /**
     * Whether a booking reached completion.
     */
    private function isCompleted(Booking $booking): bool
    {
        return $booking->completed_at !== null || $booking->status === BookingStatus::Completed;
    }

    /**
     * Monday (IST) of the week containing the moment.
     */
    private function weekKey(mixed $moment): string
    {
        return CarbonImmutable::parse($moment)->setTimezone(self::TIMEZONE)->startOfWeek(CarbonInterface::MONDAY)->toDateString();
    }
}
