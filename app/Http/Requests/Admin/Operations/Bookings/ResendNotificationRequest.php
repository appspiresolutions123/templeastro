<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

class ResendNotificationRequest extends BookingActionRequest
{
    /**
     * Templates an operator may resend.
     */
    public const TEMPLATES = [
        'request_received', 'clarification_requested', 'offer_issued', 'request_rejected',
        'booking_confirmed', 'reschedule_proposed', 'booking_cancelled', 'booking_completed',
    ];

    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return ['template' => ['required', 'in:'.implode(',', self::TEMPLATES)]];
    }
}
