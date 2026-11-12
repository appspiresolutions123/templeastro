<?php

namespace App\Http\Requests\Admin\Governance;

use App\Enums\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Grant a role to an existing staff member or invite a new one by email.
 */
class GrantRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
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
            'mode' => ['required', Rule::in(['existing', 'invite'])],
            'user_id' => ['required_if:mode,existing', 'nullable', 'integer', Rule::exists('users', 'id')->where('is_staff', true)],
            'name' => ['required_if:mode,invite', 'nullable', 'string', 'max:120'],
            'email' => ['required_if:mode,invite', 'nullable', 'email:rfc', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after:today'],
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
            'user_id.required_if' => 'Choose a staff member.',
            'user_id.exists' => 'Choose an existing staff member.',
            'name.required_if' => 'Enter the invitee’s name.',
            'email.required_if' => 'Enter the invitee’s work email.',
            'reason.required' => 'Record why this access is needed.',
            'expires_at.after' => 'The expiry must be in the future.',
        ];
    }
}
