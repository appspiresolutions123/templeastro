<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

class RecordNoShowRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [
            'party' => ['required', 'in:user,provider'],
            'note' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
