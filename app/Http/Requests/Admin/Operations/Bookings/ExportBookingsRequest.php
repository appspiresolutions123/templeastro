<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Booking queue CSV export: a stated purpose (audited). Queue filters are read and
 * sanitised by the controller exactly as on the queue screen.
 */
class ExportBookingsRequest extends FormRequest
{
    /**
     * Route middleware performs the permission check.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }
}
