<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use Illuminate\Validation\Rule;

/**
 * Record that the provider accepted the request before an offer is issued (REQ AD02).
 */
class RecordProviderAcceptanceRequest extends BookingActionRequest
{
    /**
     * Channels through which a provider can confirm.
     *
     * @var array<string, string>
     */
    public const CHANNELS = [
        'phone' => 'Phone call',
        'message' => 'Message (WhatsApp / SMS)',
        'email' => 'Email',
        'in_person' => 'In person',
    ];

    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
            'channel' => ['required', Rule::in(array_keys(self::CHANNELS))],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
