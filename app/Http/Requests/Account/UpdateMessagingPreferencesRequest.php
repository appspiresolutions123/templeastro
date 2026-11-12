<?php

namespace App\Http\Requests\Account;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Mobile number and the optional SMS and WhatsApp channels for service notices.
 */
class UpdateMessagingPreferencesRequest extends FormRequest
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
            'phone' => ['nullable', 'required_if_accepted:sms', 'required_if_accepted:whatsapp', 'string', 'max:20', 'regex:/^\+?[0-9][0-9\s\-]{6,18}$/'],
            'sms' => ['required', 'boolean'],
            'whatsapp' => ['required', 'boolean'],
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
            'phone.required_if_accepted' => __('Add a mobile number to receive SMS or WhatsApp messages.'),
            'phone.regex' => __('Enter a phone number with digits only, for example +91 98480 12345.'),
        ];
    }
}
