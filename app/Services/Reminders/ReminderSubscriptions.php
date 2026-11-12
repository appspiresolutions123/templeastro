<?php

namespace App\Services\Reminders;

use App\Enums\ReminderKind;
use App\Enums\ReminderLead;
use App\Exceptions\DomainRuleException;
use App\Models\City;
use App\Models\Consent;
use App\Models\FamilyDate;
use App\Models\Festival;
use App\Models\ReminderSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Optional personal reminders (PRD sections 10 and 30: personal reminders need consent).
 * Every subscription records explicit consent; withdrawing consent pauses all of them and
 * nothing is sent until the devotee opts in again.
 */
class ReminderSubscriptions
{
    /**
     * Consent purpose recorded for reminder emails.
     */
    public const CONSENT_PURPOSE = 'reminders';

    /**
     * Whether the devotee's latest reminder consent decision is a grant.
     */
    public function hasConsent(User $user): bool
    {
        return (bool) Consent::query()
            ->where('user_id', $user->id)
            ->where('purpose', self::CONSENT_PURPOSE)
            ->latest('id')
            ->value('granted');
    }

    /**
     * When the latest reminder consent decision was made.
     */
    public function consentUpdatedAt(User $user): ?string
    {
        return Consent::query()->where('user_id', $user->id)->where('purpose', self::CONSENT_PURPOSE)
            ->latest('id')->first()?->created_at?->toIso8601String();
    }

    /**
     * Subscribe to a festival reminder (re-activates and updates an existing one).
     */
    public function subscribeToFestival(User $user, Festival $festival, ReminderLead $lead): ReminderSubscription
    {
        $this->ensureLeadAllowed(ReminderKind::Festival, $lead);

        return $this->subscribe($user, [
            'kind' => ReminderKind::Festival,
            'subject_type' => $festival->getMorphClass(),
            'subject_id' => $festival->id,
        ], $lead);
    }

    /**
     * Subscribe to the daily Panchangam summary for a city.
     */
    public function subscribeToPanchangam(User $user, City $city): ReminderSubscription
    {
        if (! $city->is_panchangam_supported) {
            throw DomainRuleException::because('REMINDER_CITY', __('Daily Panchangam summaries are only available for supported cities.'));
        }

        return $this->subscribe($user, [
            'kind' => ReminderKind::Panchangam,
            'city_id' => $city->id,
        ], ReminderLead::MorningOf);
    }

    /**
     * Subscribe to a reminder for one of the devotee's own family dates.
     */
    public function subscribeToFamilyDate(User $user, FamilyDate $date, ReminderLead $lead): ReminderSubscription
    {
        if ($date->user_id !== $user->id) {
            throw DomainRuleException::because('NOT_FOUND', __('That family date was not found.'));
        }

        $this->ensureLeadAllowed(ReminderKind::FamilyDate, $lead);

        return $this->subscribe($user, [
            'kind' => ReminderKind::FamilyDate,
            'subject_type' => $date->getMorphClass(),
            'subject_id' => $date->id,
        ], $lead);
    }

    /**
     * Reminder status for each of the devotee's family dates, keyed by family date id.
     *
     * @return array<int, array{id: int, active: bool, lead: string}>
     */
    public function familyDateStatuses(User $user): array
    {
        return ReminderSubscription::query()
            ->where('user_id', $user->id)
            ->where('kind', ReminderKind::FamilyDate)
            ->get()
            ->mapWithKeys(fn (ReminderSubscription $subscription): array => [(int) $subscription->subject_id => [
                'id' => $subscription->id,
                'active' => $subscription->active,
                'lead' => $subscription->lead->value,
            ]])
            ->all();
    }

    /**
     * Remove the reminders that follow a family date (when the date is deleted).
     */
    public function forgetFamilyDate(FamilyDate $date): void
    {
        ReminderSubscription::query()
            ->where('kind', ReminderKind::FamilyDate)
            ->where('subject_type', $date->getMorphClass())
            ->where('subject_id', $date->id)
            ->delete();
    }

    /**
     * Pause or resume a subscription. Resuming needs current consent.
     */
    public function setActive(ReminderSubscription $subscription, bool $active): ReminderSubscription
    {
        if ($active && ! $this->hasConsent($subscription->user)) {
            throw DomainRuleException::because('REMINDER_CONSENT', __('Agree to receive reminder emails before turning a reminder back on.'));
        }

        $subscription->update(['active' => $active]);

        return $subscription;
    }

    /**
     * Record a consent decision. Withdrawing pauses every reminder.
     */
    public function recordConsent(User $user, bool $granted): void
    {
        DB::transaction(function () use ($user, $granted): void {
            Consent::record($user, self::CONSENT_PURPOSE, null, null, $granted);

            if (! $granted) {
                ReminderSubscription::query()->where('user_id', $user->id)->update(['active' => false]);
            }
        });
    }

    /**
     * Reminder status for a public page, or null when the visitor has none.
     *
     * @return array{id: int, active: bool, lead: string}|null
     */
    public function statusFor(?User $user, ReminderKind $kind, ?Festival $festival = null, ?City $city = null): ?array
    {
        if ($user === null) {
            return null;
        }

        $subscription = ReminderSubscription::query()
            ->where('user_id', $user->id)
            ->where('kind', $kind)
            ->when($festival, fn ($query) => $query->where('subject_type', $festival->getMorphClass())->where('subject_id', $festival->id))
            ->when($city, fn ($query) => $query->where('city_id', $city->id))
            ->first();

        return $subscription ? [
            'id' => $subscription->id,
            'active' => $subscription->active,
            'lead' => $subscription->lead->value,
        ] : null;
    }

    /**
     * The devotee's reminders for Account → Preferences.
     *
     * @return list<array<string, mixed>>
     */
    public function listFor(User $user): array
    {
        return ReminderSubscription::query()
            ->where('user_id', $user->id)
            ->whereIn('kind', [ReminderKind::Festival, ReminderKind::Panchangam, ReminderKind::FamilyDate])
            ->with(['city', 'subject'])
            ->latest('id')
            ->get()
            ->map(fn (ReminderSubscription $subscription): array => [
                'id' => $subscription->id,
                'kind' => $subscription->kind->value,
                'title' => $this->title($subscription),
                'lead' => $subscription->lead->value,
                'lead_label' => __($subscription->lead->label()),
                'active' => $subscription->active,
                'last_sent_on' => $subscription->last_sent_on?->toDateString(),
                'created_at' => $subscription->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Create or update a subscription and record its consent.
     *
     * @param  array<string, mixed>  $match
     */
    private function subscribe(User $user, array $match, ReminderLead $lead): ReminderSubscription
    {
        return DB::transaction(function () use ($user, $match, $lead): ReminderSubscription {
            $subscription = ReminderSubscription::query()->updateOrCreate(
                ['user_id' => $user->id, ...$match],
                ['channel' => 'email', 'lead' => $lead, 'active' => true, 'consent_at' => now()],
            );

            Consent::record($user, self::CONSENT_PURPOSE, null, $subscription, true);

            return $subscription;
        });
    }

    /**
     * Refuse a lead time the kind does not offer.
     */
    private function ensureLeadAllowed(ReminderKind $kind, ReminderLead $lead): void
    {
        if (! in_array($lead, $kind->leads(), true)) {
            throw DomainRuleException::because('REMINDER_LEAD', __('Choose when you would like to be reminded.'));
        }
    }

    /**
     * Readable name of what a subscription follows.
     */
    private function title(ReminderSubscription $subscription): string
    {
        return match ($subscription->kind) {
            ReminderKind::Festival => $subscription->subject instanceof Festival
                ? (string) $subscription->subject->translated('name')
                : __('Festival'),
            ReminderKind::Panchangam => __('Daily Panchangam · :city', ['city' => $subscription->city?->translated('name') ?? '—']),
            ReminderKind::Booking => __('Booking reminders'),
            ReminderKind::FamilyDate => $subscription->subject instanceof FamilyDate
                ? (string) $subscription->subject->label
                : __('Family date'),
        };
    }
}
