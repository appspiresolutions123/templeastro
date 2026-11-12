<?php

namespace App\Services\Public;

use App\Enums\HoldStatus;
use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Read-only availability hints for public pages, built only from real open provider slots with
 * spare capacity. A hint never reserves or confirms a time: operations confirms the exact time
 * in the offer.
 */
class ProviderAvailability
{
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * How far ahead public pages look for open slots.
     */
    public const HORIZON_DAYS = 60;

    /**
     * Earliest open slot per provider, at least `$leadHours[$providerId]` (or `$defaultLeadHours`) from now.
     *
     * @param  list<int>  $providerIds
     * @param  array<int, int>  $leadHours
     * @return array<int, array{starts_at: string, date: string, window: string}>
     */
    public function nextAvailable(array $providerIds, array $leadHours = [], int $defaultLeadHours = 0, ?string $mode = null): array
    {
        if ($providerIds === []) {
            return [];
        }

        $minimumLead = $leadHours === [] ? $defaultLeadHours : min([$defaultLeadHours, ...array_values($leadHours)]);
        $next = [];

        foreach ($this->openSlots($providerIds, CarbonImmutable::now()->addHours($minimumLead), $mode) as $slot) {
            $providerId = (int) $slot->provider_id;

            if (isset($next[$providerId])) {
                continue;
            }

            $notBefore = CarbonImmutable::now()->addHours($leadHours[$providerId] ?? $defaultLeadHours);

            if ($slot->starts_at->lt($notBefore)) {
                continue;
            }

            $next[$providerId] = $this->describe($slot);
        }

        return $next;
    }

    /**
     * The earliest open slot across several providers (for a service with any of them).
     *
     * @param  list<int>  $providerIds
     * @return array{starts_at: string, date: string, window: string}|null
     */
    public function earliest(array $providerIds, int $leadHours = 0, ?string $mode = null): ?array
    {
        $slot = $this->openSlots($providerIds, CarbonImmutable::now()->addHours($leadHours), $mode)->first();

        return $slot ? $this->describe($slot) : null;
    }

    /**
     * Days in the coming `$days` with at least one open window, for a profile preview.
     *
     * @return list<array{date: string, windows: list<string>}>
     */
    public function preview(int $providerId, int $days = 14, int $leadHours = 0): array
    {
        $until = CarbonImmutable::now(self::TIMEZONE)->startOfDay()->addDays($days);
        $order = ['morning' => 0, 'afternoon' => 1, 'evening' => 2];

        return $this->openSlots([$providerId], CarbonImmutable::now()->addHours($leadHours))
            ->filter(fn (AvailabilitySlot $slot) => $slot->starts_at->lt($until))
            ->map(fn (AvailabilitySlot $slot) => $this->describe($slot))
            ->groupBy('date')
            ->map(fn (Collection $slots, string $date) => [
                'date' => $date,
                'windows' => $slots->pluck('window')->unique()->sortBy(fn (string $window) => $order[$window])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Open slots with spare capacity starting after a moment, earliest first.
     *
     * @param  list<int>  $providerIds
     * @return Collection<int, AvailabilitySlot>
     */
    private function openSlots(array $providerIds, CarbonImmutable $notBefore, ?string $mode = null): Collection
    {
        if ($providerIds === []) {
            return collect();
        }

        return AvailabilitySlot::query()
            ->whereIn('provider_id', $providerIds)
            ->where('status', SlotStatus::Open)
            ->where('starts_at', '>=', $notBefore->utc())
            ->where('starts_at', '<', CarbonImmutable::now()->addDays(self::HORIZON_DAYS)->utc())
            ->when($mode, fn ($q, string $mode) => $q->where(fn ($q) => $q->whereNull('mode')->orWhere('mode', $mode)))
            ->withCount(['holds as used_count' => fn ($q) => $q->where(fn ($q) => $q->where('status', HoldStatus::Committed)
                ->orWhere(fn ($q) => $q->where('status', HoldStatus::Active)->where('expires_at', '>', now())))])
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (AvailabilitySlot $slot) => (int) $slot->getAttribute('used_count') < $slot->capacity)
            ->values();
    }

    /**
     * Public description of a slot in India time: date and broad window only.
     *
     * @return array{starts_at: string, date: string, window: string}
     */
    private function describe(AvailabilitySlot $slot): array
    {
        $local = CarbonImmutable::instance($slot->starts_at)->setTimezone(self::TIMEZONE);

        return [
            'starts_at' => $local->toIso8601String(),
            'date' => $local->toDateString(),
            'window' => $local->hour < 12 ? 'morning' : ($local->hour < 16 ? 'afternoon' : 'evening'),
        ];
    }
}
