<?php

namespace App\Http\Requests\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Final review consent and idempotency key (P S08, A S07, V S07, AC 02).
 */
class SubmitBookingRequest extends FormRequest
{
    /**
     * Only signed-in devotees reach the review step (route middleware).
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
            'submission_key' => ['required', 'uuid'],
            'accept_terms' => ['accepted'],
            'participant_permission' => ['sometimes', 'accepted'],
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
            'accept_terms.accepted' => __('Please accept the terms, cancellation policy and data-use notice to submit.'),
            'participant_permission.accepted' => __('Confirm you have permission to share the details of everyone named in this request.'),
            'submission_key.*' => __('This form is out of date. Please reload the page and try again.'),
        ];
    }
}
