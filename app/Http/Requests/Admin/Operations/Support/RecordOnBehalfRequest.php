<?php

namespace App\Http\Requests\Admin\Operations\Support;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A cancellation or reschedule request recorded on the devotee's behalf.
 */
class RecordOnBehalfRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'preferred_times' => ['nullable', 'string', 'max:500'],
            'case_id' => ['nullable', 'string', Rule::exists('support_cases', 'id')],
            'version' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
