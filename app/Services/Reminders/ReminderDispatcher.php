<?php

namespace App\Services\Reminders;

use App\Enums\ReminderKind;
use App\Enums\ReminderLead;
use App\Models\FamilyDate;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Models\ReminderSubscription;
use App\Models\Setting;
use App\Services\Ecosystem\LunarDates;
use App\Services\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\App;

/**
 * Sends due personal reminders once per subscription per IST day. Festival reminders go out the
 * day before or on the morning of the festival's next reviewed date; Panchangam summaries go out
 * each morning only when a published record exists (nothing is ever calculated on the fly).
 * Family date reminders go out before the date's next occurrence (lunar dates are calculated)
 * and carry only the devotee's own label, never birth details. Every reminder is delivered by
 * email and on the phone channels the devotee opted in to.
 */
class ReminderDispatcher
{
    /**
     * Template key for festival reminders.
     */
    public const FESTIVAL_TEMPLATE = 'reminder_festival';

    /**
     * Template key for the daily Panchangam summary.
     */
    public const PANCHANGAM_TEMPLATE = 'reminder_panchangam';

    /**
     * Template key for family date reminders.
     */
    public const FAMILY_DATE_TEMPLATE = 'reminder_family_date';

    /**
     * Create a new dispatcher.
     */
    public function __construct(private Notifier $notifier, private LunarDates $lunar) {}

    /**
     * Send everything due on the IST civil day of the given moment.
     *
     * @return array{sent: int, skipped: int}
     */
    public function dispatch(?CarbonInterface $moment = null): array
    {
        $today = CarbonImmutable::instance($moment ?? now())->setTimezone('Asia/Kolkata')->startOfDay();
        $sent = 0;
        $skipped = 0;
        $originalLocale = App::getLocale();

        ReminderSubscription::query()
            ->deliverable()
            ->whereIn('kind', [ReminderKind::Festival, ReminderKind::Panchangam, ReminderKind::FamilyDate])
            ->where(fn ($query) => $query->whereNull('last_sent_on')->orWhereDate('last_sent_on', '<', $today->toDateString()))
            ->whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->with(['user', 'city', 'subject'])
            ->chunkById(200, function ($subscriptions) use ($today, &$sent, &$skipped): void {
                foreach ($subscriptions as $subscription) {
                    App::setLocale((string) ($subscription->user->preferred_locale ?: 'en'));

                    $delivered = match ($subscription->kind) {
                        ReminderKind::Festival => $this->festival($subscription, $today),
                        ReminderKind::Panchangam => $this->panchangam($subscription, $today),
                        ReminderKind::FamilyDate => $this->familyDate($subscription, $today),
                        default => false,
                    };

                    if ($delivered) {
                        $subscription->forceFill(['last_sent_on' => $today->toDateString()])->save();
                        $sent++;
                    } else {
                        $skipped++;
                    }
                }
            });

        App::setLocale($originalLocale);

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /**
     * Send a festival reminder when today matches the chosen lead before its next date.
     */
    private function festival(ReminderSubscription $subscription, CarbonImmutable $today): bool
    {
        $festival = $subscription->subject;

        if (! $festival instanceof Festival || $festival->status !== 'published') {
            return false;
        }

        $occurrence = $this->nextOccurrence($festival, $today);

        if ($occurrence === null) {
            return false;
        }

        $target = $subscription->lead === ReminderLead::DayBefore ? $today->addDay() : $today;

        if ($occurrence->starts_on->toDateString() !== $target->toDateString()) {
            return false;
        }

        $user = $subscription->user;
        $locale = (string) ($user->preferred_locale ?: 'en');

        $this->notifier->send($user, self::FESTIVAL_TEMPLATE, [
            'name' => (string) $user->name,
            'festival' => (string) $festival->translated('name'),
            'date' => $occurrence->starts_on->translatedFormat('l, j F Y'),
            'when' => $subscription->lead === ReminderLead::DayBefore ? __('tomorrow') : __('today'),
            'region' => __($occurrence->region),
            'convention' => $occurrence->convention ? __($occurrence->convention) : '—',
            'link' => url('/'.$locale.'/festivals/'.$occurrence->year.'/'.$festival->slug),
            'manage' => url('/'.$locale.'/account/preferences#reminders'),
        ]);

        return true;
    }

    /**
     * Send the daily summary when a published record exists for the city today.
     */
    private function panchangam(ReminderSubscription $subscription, CarbonImmutable $today): bool
    {
        $city = $subscription->city;

        if ($city === null || ! $city->is_panchangam_supported) {
            return false;
        }

        $civilDate = $today->setTimezone($city->timezone ?: 'Asia/Kolkata')->toDateString();

        $day = PanchangamDay::query()
            ->where('city_id', $city->id)
            ->whereDate('date', $civilDate)
            ->where('status', 'published')
            ->first();

        if ($day === null) {
            return false;
        }

        $user = $subscription->user;
        $locale = (string) ($user->preferred_locale ?: 'en');
        $rahu = collect($day->windows ?? [])->first(fn ($window) => is_array($window) && str_starts_with(strtolower((string) ($window['name'] ?? '')), 'rahu'));

        $this->notifier->send($user, self::PANCHANGAM_TEMPLATE, [
            'name' => (string) $user->name,
            'city' => (string) $city->translated('name'),
            'date' => $day->date->translatedFormat('l, j F Y'),
            'tithi' => (string) ($day->tithi['name'] ?? '—'),
            'nakshatra' => (string) ($day->nakshatra['name'] ?? '—'),
            'sunrise' => $this->clock($day->sunrise),
            'sunset' => $this->clock($day->sunset),
            'rahu_kalam' => $rahu ? $this->clock($rahu['starts'] ?? null).' – '.$this->clock($rahu['ends'] ?? null) : '—',
            'timezone' => (string) ($day->timezone ?: 'Asia/Kolkata'),
            'demo_notice' => (bool) Setting::get('data.demo_mode', true)
                ? __('Demo data: these timings are sample values for the pilot build and must not be used for religious observance.')
                : '',
            'link' => url('/'.$locale.'/panchangam/'.$city->slug.'/'.$civilDate),
            'manage' => url('/'.$locale.'/account/preferences#reminders'),
        ]);

        return true;
    }

    /**
     * Send a family date reminder when today matches the chosen lead before its next occurrence.
     */
    private function familyDate(ReminderSubscription $subscription, CarbonImmutable $today): bool
    {
        $date = $subscription->subject;
        $user = $subscription->user;

        if (! $date instanceof FamilyDate || $date->user_id !== $user->id) {
            return false;
        }

        $target = $subscription->lead === ReminderLead::DayBefore ? $today->addDay() : $today;
        $next = $date->nextOccurrence($today);

        if ($next->toDateString() !== $target->toDateString()) {
            return false;
        }

        $locale = (string) ($user->preferred_locale ?: 'en');
        $rule = $this->lunar->label($date);

        $this->notifier->send($user, self::FAMILY_DATE_TEMPLATE, [
            'name' => (string) $user->name,
            'label' => (string) $date->label,
            'kind' => __($date->kind->label()),
            'date' => $next->translatedFormat('l, j F Y'),
            'when' => $subscription->lead === ReminderLead::DayBefore ? __('tomorrow') : __('today'),
            'rule' => $rule ? __('Follows the tithi :rule (calculated demo date; please confirm with your priest).', ['rule' => $rule]) : '',
            'link' => url('/'.$locale.'/account/family'),
            'manage' => url('/'.$locale.'/account/preferences#reminders'),
        ]);

        return true;
    }

    /**
     * The festival's next reviewed date: the primary occurrence of the nearest upcoming year,
     * or the earliest upcoming occurrence when that year has no primary date.
     */
    private function nextOccurrence(Festival $festival, CarbonImmutable $today): ?FestivalOccurrence
    {
        $upcoming = $festival->occurrences()->published()
            ->whereDate('starts_on', '>=', $today->toDateString())
            ->orderBy('starts_on')
            ->get();

        $first = $upcoming->first();

        if ($first === null) {
            return null;
        }

        return $upcoming->where('year', $first->year)->firstWhere('is_primary', true) ?? $first;
    }

    /**
     * Format a stored HH:MM[:SS] time as a 12-hour clock.
     */
    private function clock(?string $time): string
    {
        if (blank($time)) {
            return '—';
        }

        return CarbonImmutable::createFromFormat('H:i', substr((string) $time, 0, 5))->format('g:i A');
    }
}
