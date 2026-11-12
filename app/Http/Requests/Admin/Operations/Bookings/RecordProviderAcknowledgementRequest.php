<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use Illuminate\Validation\Rule;

/**
 * Record that the assigned provider acknowledged the confirmed appointment (REQ AD04).
 */
class RecordProviderAcknowledgementRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [
            'channel' => ['required', Rule::in(array_keys(RecordProviderAcceptanceRequest::CHANNELS))],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
