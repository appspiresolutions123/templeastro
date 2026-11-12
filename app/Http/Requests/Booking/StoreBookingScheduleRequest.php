<?php

namespace App\Http\Requests\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Preferred date/window and optional requested provider (P S07, A S06, V S06).
 * Lead time and provider eligibility are checked in the controller against the service.
 */
class StoreBookingScheduleRequest extends FormRequest
{
    public const WINDOWS = ['morning', 'afternoon', 'evening'];

    /**
     * Anyone may choose a preferred window; submission requires sign-in later.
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
            'preferred_date' => ['required', 'date_format:Y-m-d'],
            'preferred_window' => ['required', 'in:'.implode(',', self::WINDOWS)],
            'requested_provider_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'preferred_date' => __('Preferred date'),
            'preferred_window' => __('Time of day'),
            'requested_provider_id' => __('Preferred provider'),
        ];
    }
}
