<?php

namespace App\Http\Requests\Public;

use App\Enums\CaseCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    /**
     * Anyone may contact support; the route is rate limited.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'topic' => ['required', Rule::enum(CaseCategory::class)],
            'subject' => ['nullable', 'string', 'max:160'],
            'booking_reference' => ['nullable', 'string', 'max:16', 'regex:/^[A-Za-z]{2}-[A-Za-z0-9]{4,10}$/'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'consent' => ['accepted'],
            'submission_key' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'booking_reference.regex' => __('Booking references look like TA-7K2Q9M.'),
            'consent.accepted' => __('Please confirm we may use these details to reply to you.'),
            'message.min' => __('Please describe your question in at least 10 characters.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('name'),
            'email' => __('email'),
            'topic' => __('topic'),
            'message' => __('message'),
            'booking_reference' => __('booking reference'),
        ];
    }
}
