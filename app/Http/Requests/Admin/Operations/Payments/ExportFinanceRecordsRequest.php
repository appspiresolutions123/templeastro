<?php

namespace App\Http\Requests\Admin\Operations\Payments;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Finance CSV export: a stated purpose plus optional date and status filters.
 */
class ExportFinanceRecordsRequest extends FormRequest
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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'max:24'],
            'gateway' => ['nullable', 'string', 'max:24'],
            'reconciled' => ['nullable', 'in:yes,no'],
        ];
    }
}
