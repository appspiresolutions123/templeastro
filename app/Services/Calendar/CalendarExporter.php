<?php

namespace App\Services\Calendar;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMode;
use App\Models\Booking;
use App\Models\FamilyDate;
use App\Models\FestivalOccurrence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * Calendar exports for confirmed bookings, family dates and festival dates. Booking events carry
 * the service, time, reference and city or remote mode only — never intake answers, participants,
 * address, phone numbers or meeting links. Family date events carry only the devotee's own label
 * (no member, birth details, year or notes).
 */
class CalendarExporter
{
    /**
     * Statuses exported as calendar events.
     *
     * @var list<BookingStatus>
     */
    public const EXPORTABLE = [
        BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested,
    ];

    /**
     * Whether a booking can be added to a calendar.
     */
    public function canExport(Booking $booking): bool
    {
        return in_array($booking->status, self::EXPORTABLE, true) && $booking->scheduled_start !== null;
    }

    /**
     * Feed of a devotee's confirmed bookings from 30 days ago onwards.
     */
    public function bookingsFeed(User $user): IcsCalendar
    {
        $calendar = new IcsCalendar(__('Temple Astro bookings'));

        Booking::query()
            ->where('user_id', $user->id)
            ->whereIn('status', array_map(fn (BookingStatus $status) => $status->value, self::EXPORTABLE))
            ->whereNotNull('scheduled_start')
            ->where('scheduled_start', '>=', now()->subDays(30))
            ->with(['service', 'city'])
            ->orderBy('scheduled_start')
            ->get()
            ->each(fn (Booking $booking) => $this->addBooking($calendar, $booking, (string) ($user->preferred_locale ?: 'en')));

        return $calendar;
    }

    /**
     * The private subscription feed: confirmed bookings plus the devotee's family dates as all-day
     * events over the next year (lunar dates use their calculated civil date).
     */
    public function personalFeed(User $user): IcsCalendar
    {
        $calendar = $this->bookingsFeed($user);
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $until = $today->addDays(400);

        FamilyDate::query()->where('user_id', $user->id)->with('user.city')->orderBy('id')->get()
            ->each(function (FamilyDate $date) use ($calendar, $today, $until): void {
                for ($on = $date->nextOccurrence($today), $count = 0; $on->lte($until) && $count < 2; $on = $date->nextOccurrence($on->addDay()), $count++) {
                    $calendar->addAllDayEvent(
                        'family-date-'.$date->id.'-'.$on->format('Ymd').'@'.$this->host(),
                        (string) $date->label,
                        $on,
                    );
                }
            });

        return $calendar;
    }

    /**
     * Single-event calendar for one booking.
     */
    public function booking(Booking $booking, string $locale): IcsCalendar
    {
        $booking->loadMissing(['service', 'city']);

        return $this->addBooking(new IcsCalendar(__('Temple Astro bookings')), $booking, $locale);
    }

    /**
     * All-day event for a festival occurrence with its region and convention.
     */
    public function festivalOccurrence(FestivalOccurrence $occurrence, string $locale): IcsCalendar
    {
        $occurrence->loadMissing('festival');
        $festival = $occurrence->festival;
        $name = (string) $festival->translated('name');

        $description = collect([
            __('Region: :region', ['region' => __($occurrence->region)]),
            $occurrence->convention ? __('Convention: :convention', ['convention' => __($occurrence->convention)]) : null,
            $occurrence->timing_note,
            __('Dates are reviewed for this region and convention; customs vary by family and tradition.'),
            url('/'.$locale.'/festivals/'.$occurrence->year.'/'.$festival->slug),
        ])->filter()->implode("\n");

        return (new IcsCalendar($name.' '.$occurrence->year))->addAllDayEvent(
            'festival-occurrence-'.$occurrence->id.'@'.$this->host(),
            $name.' ('.__($occurrence->region).')',
            $occurrence->starts_on,
            $occurrence->ends_on,
            $description,
            null,
            url('/'.$locale.'/festivals/'.$occurrence->year.'/'.$festival->slug),
        );
    }

    /**
     * Wrap a calendar in a download or subscription response.
     */
    public function response(IcsCalendar $calendar, string $filename, bool $attachment = true): Response
    {
        return response($calendar->render(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => ($attachment ? 'attachment' : 'inline').'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * Add one booking event to a calendar.
     */
    private function addBooking(IcsCalendar $calendar, Booking $booking, string $locale): IcsCalendar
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

        $description = collect([
            __('Booking reference: :reference', ['reference' => $booking->reference]),
            __('Time: :time IST', ['time' => $start->copy()->setTimezone('Asia/Kolkata')->format('D j M Y, g:i A')]),
            $mode ? __('Mode: :mode', ['mode' => __($mode->label())]) : null,
            __('Joining, arrival and preparation details are in your account.'),
            url('/'.$locale.'/account/bookings/'.$booking->id),
        ])->filter()->implode("\n");

        return $calendar->addTimedEvent(
            'booking-'.$booking->id.'@'.$this->host(),
            $title,
            $start,
            $end,
            $description,
            $location,
            url('/'.$locale.'/account/bookings/'.$booking->id),
        );
    }

    /**
     * Host used to make event UIDs globally unique.
     */
    private function host(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'templeastro');
    }
}
