<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Enums\Permission;
use Illuminate\Validation\Rule;

/**
 * Unmask sensitive intake for a stated purpose (purpose limitation, REQ N11).
 */
class RevealIntakeRequest extends BookingActionRequest
{
    /**
     * Allowed access purposes.
     *
     * @var array<string, string>
     */
    public const PURPOSES = [
        'preparing_offer' => 'Preparing the offer',
        'coordinating_fulfilment' => 'Coordinating fulfilment',
        'resolving_complaint' => 'Resolving a complaint',
        'safety_review' => 'Safety or fraud review',
    ];

    /**
     * Only staff with sensitive intake access may unmask.
     */
    protected function permission(): Permission
    {
        return Permission::ViewSensitiveIntake;
    }

    /**
     * Viewing never changes booking state, so no version is needed.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', Rule::in(array_keys(self::PURPOSES))],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['purpose.required' => 'Choose why you need to see the sensitive details.', 'purpose.in' => 'Choose why you need to see the sensitive details.'];
    }

    /**
     * Human label for the chosen purpose.
     */
    public function purposeLabel(): string
    {
        return self::PURPOSES[(string) $this->input('purpose')];
    }
}
