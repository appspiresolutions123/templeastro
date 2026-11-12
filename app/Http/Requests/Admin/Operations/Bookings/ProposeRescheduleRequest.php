<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Models\AvailabilitySlot;
use Illuminate\Validation\Validator;

class ProposeRescheduleRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [...$this->scheduleRules(), 'notes' => ['nullable', 'string', 'max:1000']];
    }

    /**
     * The replacement must fit the assigned provider's calendar.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $providerId = $this->filled('slot_id')
                    ? AvailabilitySlot::find($this->integer('slot_id'))?->provider_id
                    : $this->booking()->assigned_provider_id;

                $this->validateSchedule($validator, $providerId);
            },
        ];
    }
}
