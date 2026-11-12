<?php

namespace App\Http\Requests\Admin\Operations\Payments;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Finance marks a captured payment as matched to a gateway settlement.
 */
class MarkPaymentReconciledRequest extends FormRequest
{
    /**
     * Route middleware performs the permission check; the controller checks the finance role.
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
            'settlement_reference' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-\/\.]+$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Custom messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['settlement_reference.regex' => __('Use the settlement or UTR reference exactly as the gateway shows it (letters, numbers, - _ / .).')];
    }
}
