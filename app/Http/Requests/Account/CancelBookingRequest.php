<?php

namespace App\Http\Requests\Account;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelBookingRequest extends FormRequest
{
    /**
     * Cancellation reasons offered to devotees (value => English label).
     *
     * @var array<string, string>
     */
    public const REASONS = [
        'change_of_plans' => 'My plans changed',
        'schedule_conflict' => 'The time no longer works',
        'family_or_health' => 'Family or health reasons',
        'booked_by_mistake' => 'I booked by mistake',
        'service_concern' => 'Concern about the service or provider',
        'other' => 'Other',
    ];

    /**
     * Determine if the user is authorized to make this request.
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
            'reason' => ['required', Rule::in(array_keys(self::REASONS))],
            'note' => ['nullable', 'string', 'max:500', 'required_if:reason,other'],
            'confirm' => ['accepted'],
            'version' => ['required', 'integer', 'min:1'],
            'expected_refund_minor' => ['required', 'integer', 'min:0'],
            'expected_mode' => ['required', Rule::in(['withdraw', 'cancel'])],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('Choose a reason.'),
            'note.required_if' => __('Tell us briefly why you are cancelling.'),
            'confirm.accepted' => __('Confirm that you understand this cannot be undone.'),
        ];
    }

    /**
     * Reason text stored on the booking.
     */
    public function reasonText(): string
    {
        $label = self::REASONS[$this->validated('reason')];
        $note = trim((string) $this->validated('note'));

        return mb_substr($note !== '' ? $label.': '.$note : $label, 0, 250);
    }
}
