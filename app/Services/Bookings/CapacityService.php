<?php

namespace App\Services\Bookings;

use App\Enums\HoldStatus;
use App\Enums\SlotStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\ProviderBlackout;
use App\Models\SlotHold;
use Illuminate\Support\Facades\DB;

/**
 * Atomic capacity holds against provider slots (REQ AD03, PAY02).
 */
class CapacityService
{
    public const HOLD_MINUTES = 10;

    /**
     * Place (or reuse) a short hold for the booking on a slot.
     */
    public function hold(AvailabilitySlot $slot, Booking $booking, int $minutes = self::HOLD_MINUTES): SlotHold
    {
        return DB::transaction(function () use ($slot, $booking, $minutes) {
            /** @var AvailabilitySlot $locked */
            $locked = AvailabilitySlot::query()->lockForUpdate()->findOrFail($slot->id);

            $existing = $locked->holds()->where('booking_id', $booking->id)
                ->whereIn('status', [HoldStatus::Active, HoldStatus::Committed])->first();

            if ($existing && $existing->isLive()) {
                if ($existing->status === HoldStatus::Active) {
                    $existing->update(['expires_at' => now()->addMinutes($minutes)]);
                }

                return $existing;
            }

            if ($locked->status !== SlotStatus::Open || $locked->usedCapacity() >= $locked->capacity) {
                throw DomainRuleException::because('SLOT_UNAVAILABLE', __('That time is no longer available. Our team will offer an alternative.'));
            }

            return $locked->holds()->create([
                'booking_id' => $booking->id,
                'status' => HoldStatus::Active,
                'expires_at' => now()->addMinutes($minutes),
            ]);
        });
    }

    /**
     * Convert a hold into a committed reservation. Returns false when capacity is gone.
     */
    public function commit(SlotHold $hold): bool
    {
        return DB::transaction(function () use ($hold) {
            /** @var AvailabilitySlot $slot */
            $slot = AvailabilitySlot::query()->lockForUpdate()->findOrFail($hold->availability_slot_id);
            $hold->refresh();

            if ($hold->status === HoldStatus::Committed) {
                return true;
            }

            if ($hold->isLive()) {
                $hold->update(['status' => HoldStatus::Committed, 'expires_at' => null]);

                return true;
            }

            $taken = $slot->holds()->whereKeyNot($hold->id)
                ->where(fn ($q) => $q->where('status', HoldStatus::Committed)
                    ->orWhere(fn ($q) => $q->where('status', HoldStatus::Active)->where('expires_at', '>', now())))
                ->count();

            if ($slot->status === SlotStatus::Open && $taken < $slot->capacity) {
                $hold->update(['status' => HoldStatus::Committed, 'expires_at' => null]);

                return true;
            }

            $hold->update(['status' => HoldStatus::Released]);

            return false;
        });
    }

    /**
     * Release a hold so capacity returns to the pool.
     */
    public function release(SlotHold $hold): void
    {
        $hold->update(['status' => HoldStatus::Released]);
    }

    /**
     * Whether a provider has an overlapping open slot (conflict check for operators).
     */
    public function overlaps(int $providerId, string $startsAt, string $endsAt, ?int $ignoreSlotId = null): bool
    {
        return AvailabilitySlot::query()
            ->where('provider_id', $providerId)
            ->when($ignoreSlotId, fn ($q) => $q->whereKeyNot($ignoreSlotId))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();
    }

    /**
     * The provider blackout covering any part of a UTC window, if one exists (AD S07).
     */
    public function blackoutAt(int $providerId, string $startsAt, string $endsAt): ?ProviderBlackout
    {
        return ProviderBlackout::query()
            ->where('provider_id', $providerId)
            ->overlapping($startsAt, $endsAt)
            ->orderBy('starts_at')
            ->first();
    }
}
