<?php

namespace App\Http\Requests\Admin\Operations\Support;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Support case CSV export: a stated purpose (audited). List filters are read and
 * sanitised by the controller exactly as on the case list.
 */
class ExportCasesRequest extends FormRequest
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
