<?php

namespace App\Http\Requests\Admin\Operations\Providers;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Verification decision by an authorized reviewer (REQ AD01).
 */
class ApproveProviderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ApproveProviders) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'verification_method' => ['required', 'string', 'max:160'],
            'verification_scope' => ['required', 'string', 'max:1000'],
            'verification_expires_at' => ['required', 'date', 'after:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
