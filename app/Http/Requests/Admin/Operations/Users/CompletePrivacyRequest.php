<?php

namespace App\Http\Requests\Admin\Operations\Users;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Completion record with approved retention categories.
 */
class CompletePrivacyRequest extends FormRequest
{
    /**
     * Data categories that may be retained under an approved exception.
     *
     * @var list<string>
     */
    public const CATEGORIES = ['bookings', 'payments_refunds', 'support_cases', 'audit_log', 'consents'];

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
            'retained_categories' => ['nullable', 'array'],
            'retained_categories.*' => ['string', Rule::in(self::CATEGORIES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
