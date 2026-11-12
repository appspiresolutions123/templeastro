<?php

namespace App\Http\Requests\Admin\Operations\Partners;

use App\Enums\ProviderType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Add partner" shortcut: a provider draft plus an optional portal login in one form.
 */
class StorePartnerRequest extends FormRequest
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
        if ($this->filled('login_email')) {
            $this->merge(['login_email' => mb_strtolower(trim((string) $this->input('login_email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ProviderType::class)],
            'name' => ['required', 'string', 'max:120'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'create_login' => ['boolean'],
            'login_name' => ['nullable', 'required_if:create_login,true', 'string', 'max:120'],
            'login_email' => ['nullable', 'required_if:create_login,true', 'email', 'max:160', 'unique:users,email'],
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
            'login_email.unique' => 'An account with this email already exists. Create the provider without a login, then link that account.',
            'login_email.required_if' => 'Enter the email the partner will sign in with.',
            'login_name.required_if' => 'Enter the name on the login.',
        ];
    }
}
