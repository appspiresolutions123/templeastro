<?php

namespace App\Http\Requests\Admin\Operations\Providers;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Provider directory CSV export: a stated purpose (audited). Directory filters are read
 * and sanitised by the controller exactly as on the directory screen.
 */
class ExportProvidersRequest extends FormRequest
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
            'purpose' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }
}
