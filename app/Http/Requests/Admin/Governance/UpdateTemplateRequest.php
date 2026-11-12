<?php

namespace App\Http\Requests\Admin\Governance;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * New version of a notification template.
 */
class UpdateTemplateRequest extends FormRequest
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
            'locale' => ['required', Rule::in(array_keys(config('temple.locales')))],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000', 'regex:/\{link\}/'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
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
            'body.regex' => 'Service notices must include the secure account {link}.',
        ];
    }
}
