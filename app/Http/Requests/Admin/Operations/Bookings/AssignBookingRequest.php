<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Validation\Validator;

class AssignBookingRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        return ['operator_id' => ['nullable', 'integer', 'exists:users,id']];
    }

    /**
     * Only staff who can manage bookings may be assigned.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $operator = $this->operator();

                if ($operator === null || ! $operator->is_staff || ! $operator->hasPermission(Permission::ManageBookings)) {
                    $validator->errors()->add('operator_id', __('Choose an active booking operator.'));
                }
            },
        ];
    }

    /**
     * The operator to assign (defaults to the current user).
     */
    public function operator(): ?User
    {
        return $this->filled('operator_id') ? User::find($this->integer('operator_id')) : $this->user();
    }
}
