<?php

namespace App\Http\Requests\Account;

use App\Enums\BookingStatus;
use App\Enums\CaseCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupportCaseRequest extends FormRequest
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
            'category' => ['required', Rule::enum(CaseCategory::class)->except([CaseCategory::ContentCorrection])],
            'booking_id' => ['nullable', 'string', Rule::exists('bookings', 'id')
                ->where('user_id', $this->user()->id)
                ->whereNot('status', BookingStatus::Draft->value)],
            'subject' => ['required', 'string', 'min:4', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'submission_key' => ['required', 'uuid'],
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
            'category.required' => __('Choose what your question is about.'),
            'booking_id.exists' => __('Choose one of your own bookings.'),
            'subject.required' => __('Add a short subject.'),
            'message.required' => __('Describe what you need help with.'),
            'message.min' => __('Add a little more detail so we can help.'),
        ];
    }
}
