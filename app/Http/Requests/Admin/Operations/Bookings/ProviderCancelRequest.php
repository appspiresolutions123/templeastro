<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

class ProviderCancelRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:240']];
    }
}
