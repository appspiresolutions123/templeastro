<?php

namespace App\Http\Requests\Admin\Operations\Support;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Operator completes a recorded cancellation request under the accepted policy.
 */
class ProcessCancellationRequest extends FormRequest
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
            'version' => ['required', 'integer', 'min:0'],
        ];
    }
}
