<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Enums\Permission;

class AddBookingNoteRequest extends BookingActionRequest
{
    /**
     * Any staff member who can view bookings may leave an internal note.
     */
    protected function permission(): Permission
    {
        return Permission::ViewBookings;
    }

    /**
     * Notes never change booking state, so the version is optional.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'version' => ['nullable', 'integer'],
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ];
    }
}
