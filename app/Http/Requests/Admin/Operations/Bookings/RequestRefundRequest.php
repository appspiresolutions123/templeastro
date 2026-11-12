<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Enums\Permission;

class RequestRefundRequest extends BookingActionRequest
{
    /**
     * Refund reasons operators and support may record.
     */
    public const REASONS = [
        'provider_cancellation' => 'Provider cancellation',
        'user_cancellation' => 'User cancellation',
        'service_issue' => 'Service not delivered as described',
        'duplicate_payment' => 'Duplicate payment',
        'paid_needs_resolution' => 'Paid – needs resolution',
        'goodwill' => 'Goodwill (policy exception)',
        'other' => 'Other',
    ];

    /**
     * Support agents and operators can request (never approve) refunds.
     */
    protected function permission(): Permission
    {
        return Permission::RequestRefunds;
    }

    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'reason' => ['required', 'in:'.implode(',', array_keys(self::REASONS))],
            'detail' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
