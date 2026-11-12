<?php

namespace App\Http\Requests\Admin\Operations\Partners;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * New partner portal login for an existing provider.
 */
class CreatePartnerLoginRequest extends FormRequest
{
    /**
     * Route middleware performs the permission check.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalise the email before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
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
            'email.unique' => 'An account with this email already exists. Use “Link existing account” instead.',
        ];
    }
}
