<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\DeliveryMode;
use App\Enums\HoldStatus;
use App\Enums\SlotStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Availability\SlotNoteRequest;
use App\Http\Requests\Admin\Operations\Availability\StoreBlackoutRequest;
use App\Http\Requests\Admin\Operations\Availability\StoreRecurringSlotsRequest;
use App\Http\Requests\Admin\Operations\Availability\StoreSlotRequest;
use App\Http\Requests\Admin\Operations\Availability\UpdateSlotRequest;
use App\Models\AuditEvent;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\ProviderBlackout;
use App\Models\Quote;
use App\Models\SlotHold;
use App\Services\Bookings\CapacityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Provider calendar and capacity (AD S07, REQ AD03). A calendar entry never creates a payment.
 */
class AvailabilityController extends Controller
{
    use FlashesToasts;

    /**
     * Create a new controller instance.
     */
    public function __construct(private CapacityService $capacity) {}

    /**
     * Week view for one provider.
     */
    public function index(Request $request): Response
    {
        $providers = Provider::query()->orderBy('name')->get();
        $provider = $providers->firstWhere('id', (int) $request->query('provider')) ?? $providers->first();
        $timezone = $provider?->timezone ?? 'Asia/Kolkata';

        $requestedWeek = (string) $request->query('week', '');
        $anchor = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedWeek) ? CarbonImmutable::parse($requestedWeek, $timezone) : CarbonImmutable::now($timezone);
        $weekStart = $anchor->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $weekEnd = $weekStart->addDays(7);

        $slots = collect();

        if ($provider) {
            $slots = AvailabilitySlot::query()
                ->where('provider_id', $provider->id)
                ->where('starts_at', '>=', $weekStart->utc()->toDateTimeString())
                ->where('starts_at', '<', $weekEnd->utc()->toDateTimeString())
                ->with('holds')
                ->orderBy('starts_at')
                ->get();
        }

        $referenced = $this->referencedSlotIds($slots->pluck('id')->all());
        $rows = $slots->map(fn (AvailabilitySlot $slot) => $this->slotRow($slot, $timezone, in_array($slot->id, $referenced, true)))->values();

        $modes = collect(DeliveryMode::cases())->map(fn (DeliveryMode $mode) => ['value' => $mode->value, 'label' => $mode->label()])->all();
        $filters = [
            'provider' => $provider ? (string) $provider->id : '',
            'week' => $weekStart->toDateString(),
            'status' => in_array($request->query('status'), ['open', 'held', 'booked', 'blocked'], true) ? (string) $request->query('status') : '',
            'mode' => in_array($request->query('mode'), array_column($modes, 'value'), true) ? (string) $request->query('mode') : '',
            'past' => $request->query('past') === 'hide' ? 'hide' : '',
        ];

        $statusCounts = collect(['open', 'held', 'booked', 'blocked'])
            ->mapWithKeys(fn (string $status) => [$status => $rows->where('status', $status)->count()])
            ->all();

        $visible = $rows
            ->when($filters['status'] !== '', fn ($c) => $c->where('status', $filters['status']))
            ->when($filters['mode'] !== '', fn ($c) => $c->where('mode', $filters['mode']))
            ->when($filters['past'] === 'hide', fn ($c) => $c->where('is_past', false))
            ->values();

        return Inertia::render('admin/availability/Index', [
            'providers' => $providers->map(fn (Provider $p) => [
                'value' => $p->id,
                'label' => "{$p->name} · {$p->type->label()} · {$p->verification_status->label()}",
            ])->values()->all(),
            'provider' => $provider ? [
                'id' => $provider->id,
                'name' => $provider->name,
                'type_label' => $provider->type->label(),
                'timezone' => $timezone,
                'verification_label' => $provider->verification_status->label(),
                'is_published' => $provider->is_published,
                'bookable' => $provider->isBookable(),
            ] : null,
            'week' => [
                'start' => $weekStart->toDateString(),
                'end' => $weekEnd->subDay()->toDateString(),
                'previous' => $weekStart->subWeek()->toDateString(),
                'next' => $weekStart->addWeek()->toDateString(),
                'today' => CarbonImmutable::now($timezone)->toDateString(),
                'days' => collect(range(0, 6))->map(fn (int $i) => $weekStart->addDays($i)->toDateString())->all(),
            ],
            'slots' => $visible->all(),
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'totalSlots' => $rows->count(),
            'modes' => $modes,
            'blackouts' => $provider ? $this->blackoutRows($provider, $timezone) : [],
        ]);
    }

    /**
     * Current and upcoming blackouts for the provider, shown in the provider's timezone.
     *
     * @return list<array{id: int, starts_at: string, ends_at: string, starts_label: string, ends_label: string, reason: string, author: string|null, by_partner: bool, blocked_slots: int}>
     */
    private function blackoutRows(Provider $provider, string $timezone): array
    {
        return $provider->blackouts()
            ->with('author:id,name,is_staff')
            ->withCount('slots')
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->get()
            ->map(fn (ProviderBlackout $blackout) => [
                'id' => $blackout->id,
                'starts_at' => $blackout->starts_at->toIso8601String(),
                'ends_at' => $blackout->ends_at->toIso8601String(),
                'starts_label' => $blackout->starts_at->copy()->setTimezone($timezone)->format('D j M Y, g:i A'),
                'ends_label' => $blackout->ends_at->copy()->setTimezone($timezone)->format('D j M Y, g:i A'),
                'reason' => $blackout->reason,
                'author' => $blackout->author?->name,
                'by_partner' => $blackout->author !== null && ! $blackout->author->is_staff,
                'blocked_slots' => (int) $blackout->slots_count,
            ])
            ->values()
            ->all();
    }

    /**
     * Create one slot.
     */
    public function store(StoreSlotRequest $request): RedirectResponse
    {
        $provider = Provider::findOrFail($request->integer('provider_id'));
        [$start, $end] = $this->window($provider, $request->validated('date'), $request->validated('start_time'), $request->integer('duration_minutes'));

        if ($start->lte(now())) {
            throw ValidationException::withMessages(['start_time' => 'Slots must start in the future.']);
        }

        $this->ensureOutsideBlackout($provider->id, $start, $end);

        if ($this->overlaps($provider->id, $start, $end, $request->integer('buffer_minutes'))) {
            throw DomainRuleException::because('SLOT_OVERLAP', 'This time overlaps another slot for this provider (including the buffer). Choose a different time.');
        }

        $provider->slots()->create($this->attributes($request->validated(), $provider, $start, $end) + ['created_by' => $request->user()->id]);

        return $this->backWithToast('Slot added.');
    }

    /**
     * Create a recurring weekly pattern, skipping past and overlapping occurrences.
     */
    public function storeRecurring(StoreRecurringSlotsRequest $request): RedirectResponse
    {
        $provider = Provider::findOrFail($request->integer('provider_id'));
        $data = $request->validated();
        $days = array_map('intval', $data['days']);
        $first = CarbonImmutable::parse($data['start_date'], $provider->timezone)->startOfDay();
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($provider, $data, $days, $first, $request, &$created, &$skipped) {
            for ($offset = 0; $offset < $data['weeks'] * 7; $offset++) {
                $date = $first->addDays($offset);

                if (! in_array($date->dayOfWeekIso, $days, true)) {
                    continue;
                }

                foreach ($data['times'] as $time) {
                    [$start, $end] = $this->window($provider, $date->toDateString(), $time, (int) $data['duration_minutes']);

                    if ($start->lte(now()) || $this->inBlackout($provider->id, $start, $end) || $this->overlaps($provider->id, $start, $end, (int) $data['buffer_minutes'])) {
                        $skipped++;

                        continue;
                    }

                    $provider->slots()->create($this->attributes($data, $provider, $start, $end) + ['created_by' => $request->user()->id]);
                    $created++;
                }
            }
        });

        AuditEvent::record('availability.pattern_created', $provider, null, ['created' => $created, 'skipped' => $skipped], $request->user());

        return $this->backWithToast(
            "Created {$created} slot(s); skipped {$skipped} past, blacked-out or overlapping occurrence(s).",
            $created === 0 ? 'warning' : 'success',
        );
    }

    /**
     * Edit an unreserved slot with a version check.
     */
    public function update(UpdateSlotRequest $request, AvailabilitySlot $slot): RedirectResponse
    {
        DB::transaction(function () use ($request, $slot) {
            /** @var AvailabilitySlot $locked */
            $locked = AvailabilitySlot::query()->with('provider')->lockForUpdate()->findOrFail($slot->id);

            if ($locked->version !== $request->integer('version')) {
                throw DomainRuleException::because('VERSION_CONFLICT', 'This slot changed while you were editing. Reload to see the latest version.');
            }

            if ($this->liveHolds($locked) > 0) {
                throw DomainRuleException::because('SLOT_LOCKED', 'This slot has an active or committed reservation and cannot be edited. Reassign the booking first.');
            }

            [$start, $end] = $this->window($locked->provider, $request->validated('date'), $request->validated('start_time'), $request->integer('duration_minutes'));

            if ($start->lte(now())) {
                throw ValidationException::withMessages(['start_time' => 'Slots must start in the future.']);
            }

            $this->ensureOutsideBlackout($locked->provider_id, $start, $end);

            if ($this->overlaps($locked->provider_id, $start, $end, $request->integer('buffer_minutes'), $locked->id)) {
                throw DomainRuleException::because('SLOT_OVERLAP', 'This time overlaps another slot for this provider (including the buffer).');
            }

            $locked->update($this->attributes($request->validated(), $locked->provider, $start, $end) + ['version' => $locked->version + 1]);
        });

        return $this->backWithToast('Slot updated.');
    }

    /**
     * Block a slot (blackout) when nothing is reserved on it.
     */
    public function block(SlotNoteRequest $request, AvailabilitySlot $slot): RedirectResponse
    {
        if ($this->liveHolds($slot) > 0) {
            throw DomainRuleException::because('SLOT_LOCKED', 'This slot has an active or committed reservation. Reassign or cancel the booking before blocking it.');
        }

        $slot->update(['status' => SlotStatus::Blocked, 'note' => $request->validated('note'), 'version' => $slot->version + 1]);
        AuditEvent::record('availability.blocked', $slot, $request->validated('note'), ['provider_id' => $slot->provider_id, 'starts_at' => $slot->starts_at->toIso8601String()], $request->user());

        return $this->backWithToast('Slot blocked.');
    }

    /**
     * Re-open a blocked slot.
     */
    public function unblock(SlotNoteRequest $request, AvailabilitySlot $slot): RedirectResponse
    {
        if ($slot->status !== SlotStatus::Blocked) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'This slot is not blocked.');
        }

        $this->ensureOutsideBlackout($slot->provider_id, CarbonImmutable::instance($slot->starts_at), CarbonImmutable::instance($slot->ends_at));

        $slot->update(['status' => SlotStatus::Open, 'provider_blackout_id' => null, 'note' => $request->validated('note'), 'version' => $slot->version + 1]);
        AuditEvent::record('availability.unblocked', $slot, $request->validated('note'), ['provider_id' => $slot->provider_id], $request->user());

        return $this->backWithToast('Slot re-opened.');
    }

    /**
     * Delete an open slot that was never held, quoted or booked.
     */
    public function destroy(Request $request, AvailabilitySlot $slot): RedirectResponse
    {
        if ($slot->status !== SlotStatus::Open || $slot->holds()->exists() || $this->referencedSlotIds([$slot->id]) !== []) {
            throw DomainRuleException::because('SLOT_LOCKED', 'Only open slots that were never held, quoted or booked can be deleted. Block it instead.');
        }

        AuditEvent::record('availability.deleted', $slot, null, ['provider_id' => $slot->provider_id, 'starts_at' => $slot->starts_at->toIso8601String()], $request->user());
        $slot->delete();

        return $this->backWithToast('Slot deleted.');
    }

    /**
     * Add a blackout range: blocks every unreserved slot inside it and stops new slots there.
     */
    public function storeBlackout(StoreBlackoutRequest $request): RedirectResponse
    {
        $provider = $request->provider();
        [$start, $end] = $request->window();
        $blocked = 0;
        $reserved = 0;

        DB::transaction(function () use ($request, $provider, $start, $end, &$blocked, &$reserved): void {
            $blackout = $provider->blackouts()->create([
                'starts_at' => $start,
                'ends_at' => $end,
                'timezone' => $provider->timezone,
                'reason' => $request->validated('reason'),
                'created_by' => $request->user()->id,
            ]);

            $slots = AvailabilitySlot::query()
                ->where('provider_id', $provider->id)
                ->where('status', SlotStatus::Open)
                ->where('starts_at', '<', $end->toDateTimeString())
                ->where('ends_at', '>', $start->toDateTimeString())
                ->lockForUpdate()
                ->get();

            foreach ($slots as $slot) {
                if ($this->liveHolds($slot) > 0) {
                    $reserved++;

                    continue;
                }

                $slot->update([
                    'status' => SlotStatus::Blocked,
                    'provider_blackout_id' => $blackout->id,
                    'note' => 'Blackout: '.$blackout->reason,
                    'version' => $slot->version + 1,
                ]);
                $blocked++;
            }

            AuditEvent::record('availability.blackout_added', $provider, $blackout->reason, [
                'blackout_id' => $blackout->id,
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end->toIso8601String(),
                'blocked_slots' => $blocked,
                'reserved_slots' => $reserved,
            ], $request->user());
        });

        return $this->backWithToast($reserved > 0
            ? "Blackout added. Blocked {$blocked} slot(s); {$reserved} slot(s) already have reservations — reassign those bookings."
            : "Blackout added. Blocked {$blocked} open slot(s).", $reserved > 0 ? 'warning' : 'success');
    }

    /**
     * Remove a blackout and re-open the future slots it blocked.
     */
    public function destroyBlackout(Request $request, ProviderBlackout $blackout): RedirectResponse
    {
        $reopened = 0;

        DB::transaction(function () use ($request, $blackout, &$reopened): void {
            foreach ($blackout->slots()->where('status', SlotStatus::Blocked)->get() as $slot) {
                $attributes = ['provider_blackout_id' => null, 'version' => $slot->version + 1];

                if ($slot->starts_at->isFuture()) {
                    $attributes += ['status' => SlotStatus::Open, 'note' => null];
                    $reopened++;
                }

                $slot->update($attributes);
            }

            AuditEvent::record('availability.blackout_removed', $blackout->provider, $blackout->reason, [
                'blackout_id' => $blackout->id,
                'reopened_slots' => $reopened,
            ], $request->user());

            $blackout->delete();
        });

        return $this->backWithToast("Blackout removed. Re-opened {$reopened} slot(s).");
    }

    /**
     * Whether a window falls inside one of the provider's blackouts.
     */
    private function inBlackout(int $providerId, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $this->capacity->blackoutAt($providerId, $start->toDateTimeString(), $end->toDateTimeString()) !== null;
    }

    /**
     * Reject a slot window that falls inside a blackout.
     */
    private function ensureOutsideBlackout(int $providerId, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $blackout = $this->capacity->blackoutAt($providerId, $start->toDateTimeString(), $end->toDateTimeString());

        if ($blackout !== null) {
            throw DomainRuleException::because('BLACKOUT', "The provider is unavailable then (blackout: {$blackout->reason}). Choose a time outside the blackout or remove it first.");
        }
    }

    /**
     * Convert a provider-local date and time into a UTC window.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(Provider $provider, string $date, string $time, int $minutes): array
    {
        $start = CarbonImmutable::parse("{$date} {$time}", $provider->timezone)->utc();

        return [$start, $start->addMinutes($minutes)];
    }

    /**
     * Whether a window (plus trailing buffer) overlaps another slot for the provider.
     */
    private function overlaps(int $providerId, CarbonImmutable $start, CarbonImmutable $end, int $buffer, ?int $ignoreId = null): bool
    {
        return $this->capacity->overlaps($providerId, $start->toDateTimeString(), $end->addMinutes($buffer)->toDateTimeString(), $ignoreId);
    }

    /**
     * Shared slot attributes from validated input.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, Provider $provider, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [
            'starts_at' => $start,
            'ends_at' => $end,
            'timezone' => $provider->timezone,
            'capacity' => (int) $data['capacity'],
            'buffer_minutes' => (int) $data['buffer_minutes'],
            'mode' => $data['mode'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }

    /**
     * Count of committed or unexpired active holds.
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
            ->unique()
            ->values()
            ->all();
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

        $status = match (true) {
            $slot->status === SlotStatus::Blocked => 'blocked',
            $committed > 0 => 'booked',
            $held > 0 => 'held',
            default => 'open',
        };

        return [
            'id' => $slot->id,
            'starts_at' => $slot->starts_at->toIso8601String(),
            'ends_at' => $slot->ends_at->toIso8601String(),
            'date' => $start->toDateString(),
            'start_time' => $start->format('H:i'),
            'end_time' => $end->format('H:i'),
            'duration_minutes' => (int) $slot->starts_at->diffInMinutes($slot->ends_at),
            'capacity' => $slot->capacity,
            'used' => $committed + $held,
            'buffer_minutes' => $slot->buffer_minutes,
            'mode' => $slot->mode,
            'note' => $slot->note,
            'status' => $status,
            'blackout_id' => $slot->provider_blackout_id,
            'version' => $slot->version,
            'editable' => $committed + $held === 0,
            'can_delete' => $slot->status === SlotStatus::Open && $slot->holds->isEmpty() && ! $referenced,
            'is_past' => $slot->starts_at->isPast(),
        ];
    }
}
