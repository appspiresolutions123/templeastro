<?php

namespace App\Services\Partners;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Review;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Performance summary for a service partner, computed only from recorded bookings and reviews.
 * Booking value is what devotees pay for the partner's bookings (including fees and taxes); it is
 * not a payout figure and is labelled that way in the portal.
 */
class PartnerPerformance
{
    /** Approved reviews needed before an average rating is shown. */
    public const MIN_REVIEWS_FOR_AVERAGE = 3;

    /** Days of confirmed bookings used for the typical acknowledgement time. */
    public const ACKNOWLEDGEMENT_WINDOW_DAYS = 90;

    /**
     * Statuses that count as a booking the partner was booked for.
     *
     * @var list<BookingStatus>
     */
    public const BOOKED = [
        BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested,
        BookingStatus::Completed, BookingStatus::NoShow, BookingStatus::FulfilmentException,
    ];

    /**
     * Create a new service instance.
     */
    public function __construct(private PartnerBookingPresenter $presenter) {}

    /**
     * Dashboard summary for the current calendar month in the partner's timezone.
     *
     * @return array{month: string, bookings: int, bookings_last_month: int, completed: int, booking_value_minor: int, acknowledgement_minutes: int|null, acknowledgement_sample: int, reviews: array{count: int, average: float|null, minimum: int}}
     */
    public function summary(Provider $provider): array
    {
        $timezone = $provider->timezone ?: 'Asia/Kolkata';
        $monthStart = CarbonImmutable::now($timezone)->startOfMonth();
        $monthEnd = $monthStart->addMonth();
        $lastMonthStart = $monthStart->subMonth();

        $thisMonth = $this->bookedBetween($provider, $monthStart, $monthEnd);

        return [
            'month' => $monthStart->toDateString(),
            'bookings' => (clone $thisMonth)->count(),
            'bookings_last_month' => $this->bookedBetween($provider, $lastMonthStart, $monthStart)->count(),
            'completed' => (clone $thisMonth)->where('status', BookingStatus::Completed)->count(),
            'booking_value_minor' => (int) Quote::query()->whereIn('id', (clone $thisMonth)->whereNotNull('accepted_quote_id')->select('accepted_quote_id'))->sum('total_minor'),
            ...$this->acknowledgement($provider),
            'reviews' => $this->reviewSummary($provider),
        ];
    }

    /**
     * Approved review count and, from three reviews, the average rating.
     *
     * @return array{count: int, average: float|null, minimum: int}
     */
    public function reviewSummary(Provider $provider): array
    {
        $approved = Review::query()->approved()->where('provider_id', $provider->id);
        $count = (clone $approved)->count();

        return [
            'count' => $count,
            'average' => $count >= self::MIN_REVIEWS_FOR_AVERAGE ? round((float) (clone $approved)->avg('rating'), 1) : null,
            'minimum' => self::MIN_REVIEWS_FOR_AVERAGE,
        ];
    }

    /**
     * Booked appointments scheduled in a local date range.
     *
     * @return Builder<Booking>
     */
    private function bookedBetween(Provider $provider, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->presenter->assigned($provider)
            ->whereIn('status', array_map(fn (BookingStatus $status) => $status->value, self::BOOKED))
            ->where('scheduled_start', '>=', $from->utc()->toDateTimeString())
            ->where('scheduled_start', '<', $to->utc()->toDateTimeString());
    }

    /**
     * Median minutes from confirmation to the partner's acknowledgement over recent bookings.
     *
     * @return array{acknowledgement_minutes: int|null, acknowledgement_sample: int}
     */
    private function acknowledgement(Provider $provider): array
    {
        $minutes = $this->presenter->assigned($provider)
            ->whereNotNull('confirmed_at')
            ->whereNotNull('provider_acknowledged_at')
            ->where('confirmed_at', '>=', now()->subDays(self::ACKNOWLEDGEMENT_WINDOW_DAYS))
            ->get(['confirmed_at', 'provider_acknowledged_at'])
            ->map(fn ($booking) => max(0, (int) $booking->confirmed_at->diffInMinutes($booking->provider_acknowledged_at)))
            ->sort()
            ->values();

        $count = $minutes->count();

        if ($count === 0) {
            return ['acknowledgement_minutes' => null, 'acknowledgement_sample' => 0];
        }

        $middle = intdiv($count, 2);
        $median = $count % 2 === 1 ? $minutes[$middle] : intdiv($minutes[$middle - 1] + $minutes[$middle], 2);

        return ['acknowledgement_minutes' => (int) $median, 'acknowledgement_sample' => $count];
    }
}
