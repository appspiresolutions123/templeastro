<?php

namespace App\Http\Requests\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Acceptance of an exact offer and its policy snapshot before hosted payment (B S01).
 */
class AcceptOfferRequest extends FormRequest
{
    /**
     * Ownership is enforced by the controller (404 for other users' bookings).
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'quote_id' => ['required', 'integer'],
            'accept' => ['accepted'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accept.accepted' => __('Please accept the offer and the cancellation policy to continue.'),
        ];
    }
}
