<?php

namespace App\Services\Pilgrimage;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\PilgrimageTrip;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Departures and seat counts. Operators and admins change them immediately (like availability
 * slots); every change is audited. Seats already taken by confirmed trips are never given away.
 */
class PilgrimageDepartures
{
    /**
     * Add a departure. Seats left start at the seat total.
     *
     * @param  array{starts_on: string, reporting_time?: string|null, departure_city_id?: int|null, boarding_point?: string|null, seats_total: int|string, price_adult_minor?: int|null, price_child_minor?: int|null, note?: string|null}  $data
     */
    public function create(PilgrimagePackage $package, User $actor, array $data): PilgrimageDeparture
    {
        $this->ensureFuture($data['starts_on']);

        $departure = $package->departures()->create([
            'starts_on' => $data['starts_on'],
            'reporting_time' => ($data['reporting_time'] ?? null) ?: '06:00',
            'departure_city_id' => $data['departure_city_id'] ?? null,
            'boarding_point' => $data['boarding_point'] ?? null,
            'seats_total' => (int) $data['seats_total'],
            'seats_left' => (int) $data['seats_total'],
            'price_adult_minor' => $data['price_adult_minor'] ?? null,
            'price_child_minor' => $data['price_child_minor'] ?? null,
            'note' => $data['note'] ?? null,
            'status' => 'open',
            'created_by' => $actor->id,
        ]);

        AuditEvent::record('pilgrimage.departure_created', $departure, null, [
            'package_id' => $package->id,
            'starts_on' => $departure->starts_on->toDateString(),
            'seats_total' => $departure->seats_total,
        ], $actor);

        return $departure;
    }

    /**
     * Update dates, seats, prices or status. Seats left can be lowered for offline sales but never
     * below zero, and the seat total never drops below seats taken by confirmed trips.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(PilgrimageDeparture $departure, User $actor, array $data): PilgrimageDeparture
    {
        return DB::transaction(function () use ($departure, $actor, $data) {
            /** @var PilgrimageDeparture $locked */
            $locked = PilgrimageDeparture::query()->lockForUpdate()->findOrFail($departure->id);
            $before = $locked->only(['starts_on', 'reporting_time', 'seats_total', 'seats_left', 'status', 'price_adult_minor', 'price_child_minor']);
            $taken = $this->committedSeats($locked);

            if (isset($data['expected_version']) && (int) $data['expected_version'] !== $locked->version) {
                throw DomainRuleException::because('VERSION_CONFLICT', __('This departure changed while you were editing. Reload to see the latest seats.'));
            }

            if (isset($data['starts_on']) && $data['starts_on'] !== $locked->starts_on->toDateString()) {
                if ($this->activeTrips($locked) > 0) {
                    throw DomainRuleException::because('DEPARTURE_LOCKED', __('Travellers have already requested this departure. Ask the Temple Astro team to move it.'));
                }

                $this->ensureFuture((string) $data['starts_on']);
            }

            $total = isset($data['seats_total']) ? (int) $data['seats_total'] : $locked->seats_total;
            $left = isset($data['seats_left']) ? (int) $data['seats_left'] : max(0, $locked->seats_left + ($total - $locked->seats_total));

            if ($total < $taken) {
                throw DomainRuleException::because('SEATS_TAKEN', __(':count seats are already taken by confirmed travellers. The seat total cannot be lower.', ['count' => $taken]));
            }

            if ($left > $total - $taken) {
                throw DomainRuleException::because('SEATS_TAKEN', __('Only :count seats can be left open because :taken are taken by confirmed travellers.', ['count' => $total - $taken, 'taken' => $taken]));
            }

            $status = $data['status'] ?? $locked->status;

            if ($status === 'cancelled' && $locked->status !== 'cancelled' && $this->activeTrips($locked) > 0) {
                throw DomainRuleException::because('DEPARTURE_LOCKED', __('This departure has active trip requests or bookings. Ask the Temple Astro team to cancel them first.'));
            }

            $locked->fill([
                'starts_on' => $data['starts_on'] ?? $locked->starts_on,
                'reporting_time' => array_key_exists('reporting_time', $data) ? (($data['reporting_time'] ?: null) ?? '06:00') : $locked->reporting_time,
                'departure_city_id' => array_key_exists('departure_city_id', $data) ? $data['departure_city_id'] : $locked->departure_city_id,
                'boarding_point' => array_key_exists('boarding_point', $data) ? $data['boarding_point'] : $locked->boarding_point,
                'price_adult_minor' => array_key_exists('price_adult_minor', $data) ? $data['price_adult_minor'] : $locked->price_adult_minor,
                'price_child_minor' => array_key_exists('price_child_minor', $data) ? $data['price_child_minor'] : $locked->price_child_minor,
                'note' => array_key_exists('note', $data) ? $data['note'] : $locked->note,
                'seats_total' => $total,
                'seats_left' => $left,
                'status' => $status,
            ]);
            $locked->version = $locked->version + 1;
            $locked->save();

            AuditEvent::record('pilgrimage.departure_updated', $locked, $data['reason'] ?? null, [
                'before' => $before,
                'after' => $locked->only(array_keys($before)),
            ], $actor);

            $departure->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /**
     * Seats held by confirmed trips that were not released.
     */
    public function committedSeats(PilgrimageDeparture $departure): int
    {
        return (int) PilgrimageTrip::query()
            ->where('pilgrimage_departure_id', $departure->id)
            ->whereNotNull('seats_committed_at')
            ->whereNull('seats_released_at')
            ->selectRaw('coalesce(sum(adults + children), 0) as seats')
            ->value('seats');
    }

    /**
     * Trip bookings on this departure that are still live.
     */
    public function activeTrips(PilgrimageDeparture $departure): int
    {
        $ended = array_map(fn (BookingStatus $s) => $s->value, array_filter(BookingStatus::cases(), fn (BookingStatus $s) => $s->isTerminal()));

        return PilgrimageTrip::query()
            ->where('pilgrimage_departure_id', $departure->id)
            ->whereHas('booking', fn ($q) => $q->whereNotIn('status', [...$ended, BookingStatus::Draft->value]))
            ->count();
    }

    /**
     * Departures must be in the future.
     */
    private function ensureFuture(string $date): void
    {
        if ($date <= now('Asia/Kolkata')->toDateString()) {
            throw DomainRuleException::because('VALIDATION_FAILED', __('Choose a departure date after today.'));
        }
    }
}
