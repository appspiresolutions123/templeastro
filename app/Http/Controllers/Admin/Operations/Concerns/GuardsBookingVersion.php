<?php

namespace App\Http\Controllers\Admin\Operations\Concerns;

use App\Exceptions\DomainRuleException;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;

/**
 * Optimistic concurrency for admin booking mutations (REQ AD03). Services that do not
 * accept an expected version are guarded here before they are called.
 */
trait GuardsBookingVersion
{
    /**
     * Reject the action when the booking changed since the operator loaded it.
     */
    protected function ensureBookingVersion(Booking $booking, int $expectedVersion): void
    {
        $current = (int) Booking::query()->whereKey($booking->getKey())->value('version');

        if ($current !== $expectedVersion) {
            throw DomainRuleException::because('VERSION_CONFLICT', __('This booking changed while you were working. Reload to see the latest state.'));
        }
    }

    /**
     * Save non-status attributes under a row lock, verifying and bumping the version.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function updateBookingVersioned(Booking $booking, int $expectedVersion, array $attributes): Booking
    {
        return DB::transaction(function () use ($booking, $expectedVersion, $attributes): Booking {
            /** @var Booking $fresh */
            $fresh = Booking::query()->lockForUpdate()->findOrFail($booking->getKey());

            if ($fresh->version !== $expectedVersion) {
                throw DomainRuleException::because('VERSION_CONFLICT', __('This booking changed while you were working. Reload to see the latest state.'));
            }

            $fresh->fill($attributes);
            $fresh->version = $fresh->version + 1;
            $fresh->save();

            $booking->setRawAttributes($fresh->getAttributes(), true);

            return $fresh;
        });
    }
}
