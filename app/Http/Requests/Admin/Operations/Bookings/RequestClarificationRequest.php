<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

class RequestClarificationRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return ['message' => ['required', 'string', 'min:5', 'max:2000']];
    }
}
