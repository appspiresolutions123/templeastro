<?php

namespace App\Http\Requests\Account;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePreferencesRequest extends FormRequest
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
            'preferred_locale' => ['required', Rule::in(array_keys(config('temple.locales')))],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')],
            'service_notices' => ['required', 'boolean'],
            'marketing_opt_in' => ['required', 'boolean'],
        ];
    }
}
