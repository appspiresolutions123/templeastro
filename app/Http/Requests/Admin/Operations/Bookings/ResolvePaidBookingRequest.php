<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Models\AvailabilitySlot;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ResolvePaidBookingRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        $needsManualTime = fn (): bool => $this->input('resolution') === 'rebook' && ! $this->filled('slot_id');

        return [
            'resolution' => ['required', 'in:rebook,refund'],
            'slot_id' => ['nullable', 'integer', 'exists:availability_slots,id'],
            'starts_on' => ['nullable', Rule::requiredIf($needsManualTime), 'date_format:Y-m-d'],
            'starts_time' => ['nullable', Rule::requiredIf($needsManualTime), 'date_format:H:i'],
            'consent' => ['exclude_unless:resolution,rebook', 'accepted'],
            'reason' => ['required', 'string', 'min:5', 'max:240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.accepted' => __('Confirm the devotee agreed to the new time before rebooking.'),
            'starts_on.required' => __('Choose a slot or a date and time.'),
            'starts_time.required' => __('Choose a slot or a date and time.'),
        ];
    }

    /**
     * Rebooking must fit the calendar.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->input('resolution') !== 'rebook') {
                    return;
                }

                $providerId = $this->filled('slot_id')
                    ? AvailabilitySlot::find($this->integer('slot_id'))?->provider_id
                    : $this->booking()->assigned_provider_id;

                $this->validateSchedule($validator, $providerId);
            },
        ];
    }

    /**
     * Whether the operator chose to rebook (otherwise cancel and refund).
     */
    public function isRebook(): bool
    {
        return $this->input('resolution') === 'rebook';
    }
}
