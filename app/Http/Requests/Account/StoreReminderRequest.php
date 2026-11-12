<?php

namespace App\Http\Requests\Account;

use App\Enums\ReminderKind;
use App\Enums\ReminderLead;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Turn on a festival reminder, a family date reminder or a daily Panchangam summary. Explicit
 * consent is required.
 */
class StoreReminderRequest extends FormRequest
{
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
            'kind' => ['required', Rule::in([ReminderKind::Festival->value, ReminderKind::Panchangam->value, ReminderKind::FamilyDate->value])],
            'festival' => ['required_if:kind,festival', 'nullable', 'string', 'max:160'],
            'city' => ['required_if:kind,panchangam', 'nullable', 'string', 'max:80'],
            'family_date' => ['required_if:kind,family_date', 'nullable', 'integer'],
            'lead' => ['required', Rule::enum(ReminderLead::class)],
            'consent' => ['accepted'],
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
            'consent.accepted' => __('Please agree to receive reminder emails to turn this on.'),
        ];
    }
}
