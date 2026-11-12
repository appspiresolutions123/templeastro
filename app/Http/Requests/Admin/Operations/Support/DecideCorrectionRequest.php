<?php

namespace App\Http\Requests\Admin\Operations\Support;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Editorial decision on a public correction suggestion.
 */
class DecideCorrectionRequest extends FormRequest
{
    /**
     * Route middleware performs the permission check.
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
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
