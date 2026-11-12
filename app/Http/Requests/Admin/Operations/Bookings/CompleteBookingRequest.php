<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use Illuminate\Validation\Rule;

/**
 * Completion always needs an evidence method and note (REQ AD04).
 */
class CompleteBookingRequest extends BookingActionRequest
{
    /**
     * How fulfilment was evidenced.
     *
     * @var array<string, string>
     */
    public const EVIDENCE_METHODS = [
        'provider_call' => 'Provider confirmed by call',
        'operator_visit' => 'Operator attended or checked in',
        'devotee_confirmation' => 'Devotee confirmed',
    ];

    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [
            'evidence_method' => ['required', Rule::in(array_keys(self::EVIDENCE_METHODS))],
            'note' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['evidence_method.required' => 'Choose how completion was confirmed.'];
    }
}
