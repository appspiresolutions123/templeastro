<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

class RejectBookingRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'alternatives' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
