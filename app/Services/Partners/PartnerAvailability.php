<?php

namespace App\Services\Partners;

use App\Enums\BookingStatus;
use App\Enums\HoldStatus;
use App\Enums\SlotStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\ProviderBlackout;
use App\Models\Quote;
use App\Models\SlotHold;
use App\Models\User;
use App\Services\Bookings\CapacityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Partner self-service availability. Changes take effect immediately (no approval) but follow the
 * same rules as operators: no overlaps, no slots inside provider blackouts, and reserved capacity
 * is never edited or removed. Partners may add their own time off (blackouts) for future dates as
 * long as it does not cover a confirmed booking. Every change is audited.
 */
class PartnerAvailability
{
    /**
     * Create a new service instance.
     */
    public function __construct(private CapacityService $capacity) {}

    /**
     * Create one slot.
     *
     * @param  array{date: string, start_time: string, duration_minutes: int|string, buffer_minutes: int|string, mode?: string|null, note?: string|null}  $data
     */
    public function createSlot(Provider $provider, User $user, array $data): AvailabilitySlot
    {
        [$start, $end] = $this->window($provider, $data['date'], $data['start_time'], (int) $data['duration_minutes']);

        if ($start->lte(now())) {
            throw ValidationException::withMessages(['start_time' => __('Slots must start in the future.')]);
        }

        $this->ensureOutsideBlackout($provider, $start, $end);

        return DB::transaction(function () use ($provider, $user, $data, $start, $end) {
            Provider::query()->whereKey($provider->id)->lockForUpdate()->first();

            if ($this->overlaps($provider, $start, $end, (int) $data['buffer_minutes'])) {
                throw DomainRuleException::because('SLOT_OVERLAP', __('This time overlaps another of your slots (including the buffer). Choose a different time.'));
            }

            $slot = $provider->slots()->create($this->attributes($data, $provider, $start, $end) + ['created_by' => $user->id]);
            AuditEvent::record('partner.slot_created', $slot, null, ['provider_id' => $provider->id, 'starts_at' => $start->toIso8601String()], $user);

            return $slot;
        });
    }

    /**
     * Create a weekly pattern, skipping past, blacked-out and overlapping occurrences.
     *
     * @param  array{start_date: string, weeks: int|string, days: list<int|string>, times: list<string>, duration_minutes: int|string, buffer_minutes: int|string, mode?: string|null, note?: string|null}  $data
     * @return array{created: int, skipped: int}
     */
    public function createPattern(Provider $provider, User $user, array $data): array
    {
        $days = array_map('intval', $data['days']);
        $first = CarbonImmutable::parse($data['start_date'], $provider->timezone)->startOfDay();
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($provider, $user, $data, $days, $first, &$created, &$skipped): void {
            Provider::query()->whereKey($provider->id)->lockForUpdate()->first();

            for ($offset = 0; $offset < (int) $data['weeks'] * 7; $offset++) {
                $date = $first->addDays($offset);

                if (! in_array($date->dayOfWeekIso, $days, true)) {
                    continue;
                }

                foreach ($data['times'] as $time) {
                    [$start, $end] = $this->window($provider, $date->toDateString(), $time, (int) $data['duration_minutes']);

                    if ($start->lte(now()) || $this->blackoutAt($provider, $start, $end) !== null || $this->overlaps($provider, $start, $end, (int) $data['buffer_minutes'])) {
                        $skipped++;

                        continue;
                    }

                    $provider->slots()->create($this->attributes($data, $provider, $start, $end) + ['created_by' => $user->id]);
                    $created++;
                }
            }

            AuditEvent::record('partner.slot_pattern_created', $provider, null, ['created' => $created, 'skipped' => $skipped], $user);
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Copy the slot times of one week (Monday to Sunday) to each of the following weeks, with the
     * same duration, break and mode. Blocked slots are not copied; copies that would be in the
     * past, inside time off or overlapping another slot (including its break) are skipped.
     *
     * @return array{created: int, skipped: int, source: int}
     */
    public function copyWeek(Provider $provider, User $user, string $week, int $weeks): array
    {
        $timezone = $provider->timezone ?: 'Asia/Kolkata';
        $weekStart = CarbonImmutable::parse($week, $timezone)->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $created = 0;
        $skipped = 0;

        $source = AvailabilitySlot::query()
            ->where('provider_id', $provider->id)
            ->where('status', '!=', SlotStatus::Blocked)
            ->where('starts_at', '>=', $weekStart->utc()->toDateTimeString())
            ->where('starts_at', '<', $weekStart->addWeek()->utc()->toDateTimeString())
            ->orderBy('starts_at')
            ->get();

        if ($source->isEmpty()) {
            throw DomainRuleException::because('NOTHING_TO_COPY', __('This week has no open or booked slots to copy. Add slots first, or choose a week that has them.'));
        }

        DB::transaction(function () use ($provider, $user, $source, $weeks, $timezone, $weekStart, &$created, &$skipped): void {
            Provider::query()->whereKey($provider->id)->lockForUpdate()->first();

            for ($offset = 1; $offset <= $weeks; $offset++) {
                foreach ($source as $slot) {
                    $localStart = CarbonImmutable::instance($slot->starts_at)->setTimezone($timezone)->addWeeks($offset);
                    $minutes = (int) $slot->starts_at->diffInMinutes($slot->ends_at);
                    [$start, $end] = $this->window($provider, $localStart->toDateString(), $localStart->format('H:i'), $minutes);

                    if ($start->lte(now()) || $this->blackoutAt($provider, $start, $end) !== null || $this->overlaps($provider, $start, $end, (int) $slot->buffer_minutes)) {
                        $skipped++;

                        continue;
                    }

                    $provider->slots()->create($this->attributes([
                        'buffer_minutes' => $slot->buffer_minutes,
                        'mode' => $slot->mode,
                        'note' => null,
                    ], $provider, $start, $end) + ['created_by' => $user->id]);
                    $created++;
                }
            }

            AuditEvent::record('partner.slot_week_copied', $provider, null, [
                'week' => $weekStart->toDateString(),
                'weeks' => $weeks,
                'created' => $created,
                'skipped' => $skipped,
            ], $user);
        });

        return ['created' => $created, 'skipped' => $skipped, 'source' => $source->count()];
    }

    /**
     * Move an open slot or change its note. Only slots that were never held, quoted or booked can
     * change, and the new time follows the same future, blackout, overlap and buffer rules.
     *
     * @param  array{date: string, start_time: string, end_time: string, note?: string|null, version: int|string}  $data
     */
    public function updateSlot(AvailabilitySlot $slot, User $user, array $data): AvailabilitySlot
    {
        return DB::transaction(function () use ($slot, $user, $data) {
            Provider::query()->whereKey($slot->provider_id)->lockForUpdate()->first();

            /** @var AvailabilitySlot $locked */
            $locked = AvailabilitySlot::query()->with('provider')->lockForUpdate()->findOrFail($slot->id);

            if ($locked->version !== (int) $data['version']) {
                throw DomainRuleException::because('VERSION_CONFLICT', __('This slot changed while you were editing. Reload to see the latest version.'));
            }

            if ($locked->starts_at->isPast()) {
                throw DomainRuleException::because('SLOT_LOCKED', __('Past slots cannot be changed.'));
            }

            if (! $this->deletable($locked)) {
                throw DomainRuleException::because('SLOT_LOCKED', __('Only open slots that were never reserved or offered to a devotee can be edited. Block it instead.'));
            }

            $provider = $locked->provider;
            [$start] = $this->window($provider, $data['date'], $data['start_time'], 0);
            [$end] = $this->window($provider, $data['date'], $data['end_time'], 0);
            $minutes = (int) $start->diffInMinutes($end, false);

            if ($minutes <= 0) {
                throw ValidationException::withMessages(['end_time' => __('The slot must end after it starts.')]);
            }

            if ($minutes < 15 || $minutes > 600) {
                throw ValidationException::withMessages(['end_time' => __('A slot must last between 15 minutes and 10 hours.')]);
            }

            if ($start->lte(now())) {
                throw ValidationException::withMessages(['start_time' => __('Slots must start in the future.')]);
            }

            $this->ensureOutsideBlackout($provider, $start, $end);

            if ($this->overlaps($provider, $start, $end, (int) $locked->buffer_minutes, $locked->id)) {
                throw DomainRuleException::because('SLOT_OVERLAP', __('This time overlaps another of your slots (including the buffer). Choose a different time.'));
            }

            $before = ['starts_at' => $locked->starts_at->toIso8601String(), 'ends_at' => $locked->ends_at->toIso8601String(), 'note' => $locked->note];

            $locked->update([
                'starts_at' => $start,
                'ends_at' => $end,
                'note' => ($data['note'] ?? null) ?: null,
                'version' => $locked->version + 1,
            ]);

            AuditEvent::record('partner.slot_updated', $locked, null, [
                'provider_id' => $locked->provider_id,
                'before' => $before,
                'after' => ['starts_at' => $start->toIso8601String(), 'ends_at' => $end->toIso8601String(), 'note' => $locked->note],
            ], $user);

            return $locked;
        });
    }

    /**
     * Add the partner's own time off (leave, travel) for a future period. Open slots inside it are
     * blocked; a period that covers a confirmed booking or a slot being booked is refused.
     *
     * @return array{blackout: ProviderBlackout, blocked: int}
     */
    public function addBlackout(Provider $provider, User $user, CarbonImmutable $start, CarbonImmutable $end, string $reason): array
    {
        if ($start->lte(now())) {
            throw ValidationException::withMessages(['starts_time' => __('Time off must start in the future.')]);
        }

        return DB::transaction(function () use ($provider, $user, $start, $end, $reason) {
            Provider::query()->whereKey($provider->id)->lockForUpdate()->first();

            $from = $start->toDateTimeString();
            $to = $end->toDateTimeString();

            $booked = Booking::query()
                ->where('assigned_provider_id', $provider->id)
                ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested])
                ->where('scheduled_start', '<', $to)
                ->where(fn (Builder $q) => $q->where('scheduled_end', '>', $from)
                    ->orWhere(fn (Builder $q) => $q->whereNull('scheduled_end')->where('scheduled_start', '>=', $from)))
                ->orderBy('scheduled_start')
                ->value('reference');

            if ($booked !== null) {
                throw DomainRuleException::because('BLACKOUT_CONFLICT', __('You have a confirmed booking (:reference) in this period. Contact the Temple Astro team to reassign it before taking time off.', ['reference' => $booked]));
            }

            $slots = AvailabilitySlot::query()
                ->where('provider_id', $provider->id)
                ->where('starts_at', '<', $to)
                ->where('ends_at', '>', $from)
                ->lockForUpdate()
                ->get();

            if ($slots->contains(fn (AvailabilitySlot $slot) => $this->liveHolds($slot) > 0)) {
                throw DomainRuleException::because('BLACKOUT_CONFLICT', __('A devotee has reserved one of your slots in this period. Contact the Temple Astro team before taking time off.'));
            }

            $blackout = $provider->blackouts()->create([
                'starts_at' => $start,
                'ends_at' => $end,
                'timezone' => $provider->timezone ?: 'Asia/Kolkata',
                'reason' => $reason,
                'created_by' => $user->id,
            ]);

            $blocked = 0;

            foreach ($slots->where('status', SlotStatus::Open) as $slot) {
                $slot->update([
                    'status' => SlotStatus::Blocked,
                    'provider_blackout_id' => $blackout->id,
                    'note' => 'Blackout: '.$reason,
                    'version' => $slot->version + 1,
                ]);
                $blocked++;
            }

            AuditEvent::record('partner.blackout_added', $provider, $reason, [
                'blackout_id' => $blackout->id,
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end->toIso8601String(),
                'blocked_slots' => $blocked,
            ], $user);

            return ['blackout' => $blackout, 'blocked' => $blocked];
        });
    }

    /**
     * Remove time off the partner added themselves and re-open the future slots it blocked.
     * Periods added by the Temple Astro team stay until the team removes them.
     */
    public function removeBlackout(ProviderBlackout $blackout, User $user): int
    {
        if ($blackout->created_by !== $user->id) {
            throw DomainRuleException::because('BLACKOUT_LOCKED', __('Only time off you added yourself can be removed here. Ask the Temple Astro team to remove this one.'));
        }

        return DB::transaction(function () use ($blackout, $user) {
            $reopened = 0;

            foreach ($blackout->slots()->where('status', SlotStatus::Blocked)->lockForUpdate()->get() as $slot) {
                $attributes = ['provider_blackout_id' => null, 'version' => $slot->version + 1];

                if ($slot->starts_at->isFuture()) {
                    $attributes += ['status' => SlotStatus::Open, 'note' => null];
                    $reopened++;
                }

                $slot->update($attributes);
            }

            AuditEvent::record('partner.blackout_removed', $blackout->provider, $blackout->reason, [
                'blackout_id' => $blackout->id,
                'reopened_slots' => $reopened,
            ], $user);

            $blackout->delete();

            return $reopened;
        });
    }

    /**
     * Block a slot that has no live or committed reservation.
     */
    public function block(AvailabilitySlot $slot, User $user, string $note): void
    {
        DB::transaction(function () use ($slot, $user, $note): void {
            $locked = AvailabilitySlot::query()->lockForUpdate()->findOrFail($slot->id);

            if ($this->liveHolds($locked) > 0) {
                throw DomainRuleException::because('SLOT_LOCKED', __('This slot has a reservation and cannot be changed. Contact the Temple Astro team if you cannot attend.'));
            }

            if ($locked->status === SlotStatus::Blocked) {
                throw DomainRuleException::because('INVALID_TRANSITION', __('This slot is already blocked.'));
            }

            $locked->update(['status' => SlotStatus::Blocked, 'note' => $note, 'version' => $locked->version + 1]);
            AuditEvent::record('partner.slot_blocked', $locked, $note, ['provider_id' => $locked->provider_id, 'starts_at' => $locked->starts_at->toIso8601String()], $user);
        });
    }

    /**
     * Re-open a blocked slot unless it falls inside a provider blackout.
     */
    public function unblock(AvailabilitySlot $slot, User $user, ?string $note): void
    {
        DB::transaction(function () use ($slot, $user, $note): void {
            $locked = AvailabilitySlot::query()->with('provider')->lockForUpdate()->findOrFail($slot->id);

            if ($locked->status !== SlotStatus::Blocked) {
                throw DomainRuleException::because('INVALID_TRANSITION', __('This slot is not blocked.'));
            }

            if ($locked->starts_at->isPast()) {
                throw DomainRuleException::because('INVALID_TRANSITION', __('Past slots cannot be re-opened.'));
            }

            $this->ensureOutsideBlackout($locked->provider, CarbonImmutable::instance($locked->starts_at), CarbonImmutable::instance($locked->ends_at));

            $locked->update(['status' => SlotStatus::Open, 'provider_blackout_id' => null, 'note' => $note, 'version' => $locked->version + 1]);
            AuditEvent::record('partner.slot_unblocked', $locked, $note, ['provider_id' => $locked->provider_id], $user);
        });
    }

    /**
     * Delete an open slot that was never held, quoted or booked.
     */
    public function delete(AvailabilitySlot $slot, User $user): void
    {
        DB::transaction(function () use ($slot, $user): void {
            $locked = AvailabilitySlot::query()->lockForUpdate()->findOrFail($slot->id);

            if (! $this->deletable($locked)) {
                throw DomainRuleException::because('SLOT_LOCKED', __('Only open slots that were never reserved can be deleted. Block it instead.'));
            }

            AuditEvent::record('partner.slot_deleted', $locked, null, ['provider_id' => $locked->provider_id, 'starts_at' => $locked->starts_at->toIso8601String()], $user);
            $locked->delete();
        });
    }

    /**
     * Week view data for the partner's calendar.
     *
     * @return array<string, mixed>
     */
    public function week(Provider $provider, ?string $requestedWeek, ?User $viewer = null): array
    {
        $timezone = $provider->timezone ?: 'Asia/Kolkata';
        $anchor = $requestedWeek !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedWeek) ? CarbonImmutable::parse($requestedWeek, $timezone) : CarbonImmutable::now($timezone);
        $weekStart = $anchor->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $weekEnd = $weekStart->addDays(7);

        $slots = AvailabilitySlot::query()
            ->where('provider_id', $provider->id)
            ->where('starts_at', '>=', $weekStart->utc()->toDateTimeString())
            ->where('starts_at', '<', $weekEnd->utc()->toDateTimeString())
            ->with('holds')
            ->orderBy('starts_at')
            ->get();

        $referenced = $this->referencedSlotIds($slots->pluck('id')->all());

        return [
            'timezone' => $timezone,
            'week' => [
                'start' => $weekStart->toDateString(),
                'end' => $weekEnd->subDay()->toDateString(),
                'previous' => $weekStart->subWeek()->toDateString(),
                'next' => $weekStart->addWeek()->toDateString(),
                'today' => CarbonImmutable::now($timezone)->toDateString(),
                'days' => collect(range(0, 6))->map(fn (int $i) => $weekStart->addDays($i)->toDateString())->all(),
            ],
            'slots' => $slots->map(fn (AvailabilitySlot $slot) => $this->slotRow($slot, $timezone, in_array($slot->id, $referenced, true)))->values()->all(),
            'blackouts' => $provider->blackouts()->where('ends_at', '>', now())->orderBy('starts_at')->get()
                ->map(fn (ProviderBlackout $blackout) => [
                    'id' => $blackout->id,
                    'starts_at' => $blackout->starts_at->toIso8601String(),
                    'ends_at' => $blackout->ends_at->toIso8601String(),
                    'reason' => $blackout->reason,
                    'by_you' => $viewer !== null && $blackout->created_by === $viewer->id,
                ])->values()->all(),
        ];
    }

    /**
     * Whether the slot can be deleted.
     */
    private function deletable(AvailabilitySlot $slot): bool
    {
        return $slot->status === SlotStatus::Open && ! $slot->holds()->exists() && $this->referencedSlotIds([$slot->id]) === [];
    }

    /**
     * The provider blackout overlapping a window, if any.
     */
    private function blackoutAt(Provider $provider, CarbonImmutable $start, CarbonImmutable $end): ?ProviderBlackout
    {
        return $this->capacity->blackoutAt($provider->id, $start->toDateTimeString(), $end->toDateTimeString());
    }

    /**
     * Refuse a window inside a blackout.
     */
    private function ensureOutsideBlackout(Provider $provider, CarbonImmutable $start, CarbonImmutable $end): void
    {
        if ($this->blackoutAt($provider, $start, $end) !== null) {
            throw DomainRuleException::because('BLACKOUT', __('You are marked unavailable at that time (blackout). Choose a time outside it or ask the Temple Astro team to remove it.'));
        }
    }

    /**
     * Convert a provider-local date and time into a UTC window.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(Provider $provider, string $date, string $time, int $minutes): array
    {
        $start = CarbonImmutable::parse("{$date} {$time}", $provider->timezone ?: 'Asia/Kolkata')->utc();

        return [$start, $start->addMinutes($minutes)];
    }

    /**
     * Whether a window plus trailing buffer overlaps another slot.
     */
    private function overlaps(Provider $provider, CarbonImmutable $start, CarbonImmutable $end, int $buffer, ?int $ignoreSlotId = null): bool
    {
        return $this->capacity->overlaps($provider->id, $start->toDateTimeString(), $end->addMinutes($buffer)->toDateTimeString(), $ignoreSlotId);
    }

    /**
     * Slot attributes from validated input. Partner slots seat one booking.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, Provider $provider, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [
            'starts_at' => $start,
            'ends_at' => $end,
            'timezone' => $provider->timezone ?: 'Asia/Kolkata',
            'capacity' => 1,
            'buffer_minutes' => (int) $data['buffer_minutes'],
            'mode' => ($data['mode'] ?? null) ?: null,
            'note' => $data['note'] ?? null,
        ];
    }

    /**
     * Committed or unexpired active holds.
     */
    private function liveHolds(AvailabilitySlot $slot): int
    {
        return $slot->holds()
            ->where(fn (Builder $q) => $q->where('status', HoldStatus::Committed)
                ->orWhere(fn (Builder $q) => $q->where('status', HoldStatus::Active)->where('expires_at', '>', now())))
            ->count();
    }

    /**
     * Slot ids referenced by quotes or bookings.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function referencedSlotIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Quote::query()->whereIn('slot_id', $ids)->pluck('slot_id')
            ->merge(Booking::query()->whereIn('slot_id', $ids)->pluck('slot_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()->values()->all();
    }

    /**
     * Calendar projection with a derived status.
     *
     * @return array<string, mixed>
     */
    private function slotRow(AvailabilitySlot $slot, string $timezone, bool $referenced): array
    {
        $committed = $slot->holds->where('status', HoldStatus::Committed)->count();
        $held = $slot->holds->filter(fn (SlotHold $hold) => $hold->status === HoldStatus::Active && $hold->expires_at?->isFuture())->count();
        $start = $slot->starts_at->copy()->setTimezone($timezone);
        $end = $slot->ends_at->copy()->setTimezone($timezone);
        $canDelete = $slot->status === SlotStatus::Open && $slot->holds->isEmpty() && ! $referenced;

        return [
            'id' => $slot->id,
            'starts_at' => $slot->starts_at->toIso8601String(),
            'date' => $start->toDateString(),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'buffer_minutes' => $slot->buffer_minutes,
            'mode' => $slot->mode,
            'note' => $slot->note,
            'status' => match (true) {
                $slot->status === SlotStatus::Blocked => 'blocked',
                $committed > 0 => 'booked',
                $held > 0 => 'held',
                default => 'open',
            },
            'from_blackout' => $slot->provider_blackout_id !== null,
            'locked' => $committed + $held > 0,
            'can_delete' => $canDelete,
            'can_edit' => $canDelete && $slot->starts_at->isFuture(),
            'version' => $slot->version,
            'is_past' => $slot->starts_at->isPast(),
        ];
    }
}
