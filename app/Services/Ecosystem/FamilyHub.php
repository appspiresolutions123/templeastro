<?php

namespace App\Services\Ecosystem;

use App\Enums\BookingStatus;
use App\Enums\FamilyDateKind;
use App\Enums\ReminderKind;
use App\Models\Booking;
use App\Models\City;
use App\Models\FamilyDate;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Models\Participant;
use App\Models\ReminderSubscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read model for the devotee's family hub and the account "Today" panel: family members,
 * recurring family dates (civil, or lunar with a calculated next date), one timeline across
 * bookings, festivals, reminders and family dates.
 * Everything is scoped to the signed-in owner; family details are decrypted only for them.
 */
class FamilyHub
{
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * Create a new hub instance.
     */
    public function __construct(private CrossLinks $links, private LunarDates $lunar) {}

    /**
     * Family members (saved participants) with their linked dates.
     *
     * @return list<array<string, mixed>>
     */
    public function members(User $user): array
    {
        return $user->savedParticipants()->orderBy('display_name')->get()->map(fn (Participant $participant): array => [
            'id' => $participant->id,
            'display_name' => $participant->display_name,
            'relation' => $participant->relation,
            'birth_date' => $participant->birth_date,
            'birth_time' => $participant->birth_time,
            'birth_time_certainty' => $participant->birth_time_certainty?->value,
            'birth_place' => $participant->birth_place,
            'gotra' => $participant->gotra,
            'nakshatra' => $participant->nakshatra,
            'rashi' => $participant->rashi,
            'has_birth_details' => filled($participant->birth_date),
        ])->values()->all();
    }

    /**
     * Saved family dates with their next occurrence.
     *
     * @return list<array<string, mixed>>
     */
    public function dates(User $user): array
    {
        $today = $this->startOfToday();

        return $user->familyDates()->with(['participant:id,display_name', 'user.city'])->get()
            ->map(fn (FamilyDate $date): array => [
                'id' => $date->id,
                'kind' => $date->kind->value,
                'kind_label' => __($date->kind->label()),
                'label' => $date->label,
                'participant_id' => $date->participant_id,
                'member' => $date->participant?->display_name,
                'month' => $date->month,
                'day' => $date->day,
                'year' => $date->year,
                'tithi_note' => $date->tithi_note,
                'follows_tithi' => $date->isLunar(),
                'lunar_masa' => $date->lunar_masa,
                'lunar_paksha' => $date->lunar_paksha,
                'lunar_tithi' => $date->lunar_tithi,
                'lunar_label' => $this->lunar->label($date),
                'next_on' => $date->nextOccurrence($today)->toDateString(),
            ])
            ->sortBy('next_on')
            ->values()
            ->all();
    }

    /**
     * Family dates (saved ones plus members' birthdays) falling within a window.
     *
     * @return Collection<int, array{date: string, kind: string, kind_label: string, label: string, tithi_note: string|null, participant_id: int|null}>
     */
    public function upcomingDates(User $user, int $days, ?CarbonImmutable $from = null): Collection
    {
        $from = ($from ?? $this->startOfToday())->startOfDay();
        $until = $from->addDays($days);
        $items = collect();

        foreach ($user->familyDates()->with('user.city')->get() as $date) {
            $next = $date->nextOccurrence($from);

            if ($next->lte($until)) {
                $items->push(['date' => $next->toDateString(), 'kind' => $date->kind->value, 'kind_label' => __($date->kind->label()), 'label' => (string) $date->label, 'tithi_note' => $this->lunar->label($date) ?? $date->tithi_note, 'participant_id' => $date->participant_id]);
            }
        }

        $covered = $user->familyDates()->where('kind', FamilyDateKind::Birthday)->whereNotNull('participant_id')->pluck('participant_id')->all();

        foreach ($user->savedParticipants()->get() as $participant) {
            if (blank($participant->birth_date) || in_array($participant->id, $covered, true)) {
                continue;
            }

            $birth = CarbonImmutable::parse((string) $participant->birth_date, self::TIMEZONE);
            $next = FamilyDate::nextFor($birth->month, $birth->day, $from);

            if ($next->lte($until)) {
                $items->push(['date' => $next->toDateString(), 'kind' => FamilyDateKind::Birthday->value, 'kind_label' => __(FamilyDateKind::Birthday->label()), 'label' => __(':name’s birthday', ['name' => $participant->display_name]), 'tithi_note' => null, 'participant_id' => $participant->id]);
            }
        }

        return $items->sortBy('date')->values();
    }

    /**
     * One chronological view of what is coming up for the family.
     *
     * Family dates and festivals carry `bookable` so the hub can offer "Book a pooja for this day",
     * and family dates linked to a member carry that member's id for the booking prefill.
     *
     * @return list<array{date: string, kind: string, title: string, meta: string|null, href: string|null, bookable: bool, participant_id: int|null}>
     */
    public function timeline(User $user, int $days = 60): array
    {
        $from = $this->startOfToday();
        $until = $from->addDays($days);
        $locale = app()->getLocale();
        $items = collect();

        foreach ($this->activeBookings($user) as $booking) {
            $on = $booking->scheduled_start?->setTimezone(self::TIMEZONE) ?? $booking->preferred_date;

            if ($on === null || $on->toDateString() < $from->toDateString() || $on->toDateString() > $until->toDateString()) {
                continue;
            }

            $items->push([
                'date' => $on->toDateString(),
                'kind' => 'booking',
                'title' => (string) ($booking->service?->translated('title') ?? __('Booking')),
                'meta' => __($booking->status->label()).' · '.$booking->reference,
                'href' => '/'.$locale.'/account/bookings/'.$booking->id,
                'bookable' => false,
                'participant_id' => null,
            ]);
        }

        $remindedFestivalIds = ReminderSubscription::query()->where('user_id', $user->id)->where('kind', ReminderKind::Festival)
            ->where('active', true)->pluck('subject_id')->map(fn ($id) => (int) $id)->all();

        foreach ($this->upcomingFestivals($from, $until, 8) as $occurrence) {
            $reminded = in_array($occurrence->festival_id, $remindedFestivalIds, true);

            $items->push([
                'date' => $occurrence->starts_on->toDateString(),
                'kind' => $reminded ? 'reminder' : 'festival',
                'title' => (string) $occurrence->festival->translated('name'),
                'meta' => $reminded ? __('Reminder set') : __($occurrence->region),
                'href' => '/'.$locale.'/festivals/'.$occurrence->year.'/'.$occurrence->festival->slug,
                'bookable' => true,
                'participant_id' => null,
            ]);
        }

        foreach ($this->upcomingDates($user, $days, $from) as $date) {
            $items->push([
                'date' => $date['date'],
                'kind' => 'family',
                'title' => $date['label'],
                'meta' => $date['tithi_note'] ? $date['kind_label'].' · '.$date['tithi_note'] : $date['kind_label'],
                'href' => null,
                'bookable' => true,
                'participant_id' => $date['participant_id'],
            ]);
        }

        return $items->sortBy([['date', 'asc'], ['kind', 'asc']])->values()->all();
    }

    /**
     * "Today" panel for the account dashboard.
     *
     * @return array<string, mixed>
     */
    public function today(User $user): array
    {
        $locale = app()->getLocale();
        $city = $this->links->panchangamCity($user->city ?? City::query()->where('slug', config('temple.default_city'))->first());
        $cityToday = $city ? CarbonImmutable::now($city->timezone) : $this->startOfToday();
        $day = $city ? PanchangamDay::query()->where('city_id', $city->id)->whereDate('date', $cityToday->toDateString())->where('status', 'published')->first() : null;
        $from = $this->startOfToday();

        $next = $this->activeBookings($user)->first(fn (Booking $booking) => ($booking->scheduled_start ?? $booking->preferred_date) !== null);

        return [
            'date' => $cityToday->toDateString(),
            'panchangam' => $city ? [
                'city' => $city->toSummary(),
                'href' => '/'.$locale.'/panchangam/'.$city->slug.'/'.$cityToday->toDateString(),
                'available' => $day !== null,
                'tithi' => $day?->tithi['name'] ?? null,
                'nakshatra' => $day?->nakshatra['name'] ?? null,
                'sunrise' => $day?->sunrise,
                'sunset' => $day?->sunset,
                'paksha' => $day?->paksha,
                'masa' => $day?->masa,
            ] : null,
            'festivals' => $this->upcomingFestivals($from, $from->addDays(7), 3)->map(fn (FestivalOccurrence $o) => [
                'name' => (string) $o->festival->translated('name'),
                'starts_on' => $o->starts_on->toDateString(),
                'href' => '/'.$locale.'/festivals/'.$o->year.'/'.$o->festival->slug,
            ])->values()->all(),
            'next_booking' => $next ? [
                'id' => $next->id,
                'title' => (string) ($next->service?->translated('title') ?? __('Booking')),
                'status_label' => __($next->status->label()),
                'scheduled_start' => $next->scheduled_start?->toIso8601String(),
                'preferred_date' => $next->preferred_date?->toDateString(),
                'href' => '/'.$locale.'/account/bookings/'.$next->id,
            ] : null,
            'family' => $this->upcomingDates($user, $from->daysInMonth - $from->day, $from)->all(),
        ];
    }

    /**
     * Open bookings, soonest first.
     *
     * @return Collection<int, Booking>
     */
    private function activeBookings(User $user): Collection
    {
        return $user->bookings()
            ->submitted()
            ->whereNotIn('status', collect(BookingStatus::cases())->filter->isTerminal()->map->value->all())
            ->with('service')
            ->orderByRaw('scheduled_start is null')
            ->orderBy('scheduled_start')
            ->orderBy('preferred_date')
            ->get();
    }

    /**
     * Published primary festival dates in a window.
     *
     * @return Collection<int, FestivalOccurrence>
     */
    private function upcomingFestivals(CarbonImmutable $from, CarbonImmutable $until, int $limit): Collection
    {
        return FestivalOccurrence::query()->published()->where('is_primary', true)
            ->whereHas('festival', fn (Builder $q) => $q->where('status', 'published'))
            ->whereDate('starts_on', '>=', $from->toDateString())
            ->whereDate('starts_on', '<=', $until->toDateString())
            ->with('festival')
            ->orderBy('starts_on')
            ->limit($limit)
            ->get();
    }

    private function startOfToday(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }
}
