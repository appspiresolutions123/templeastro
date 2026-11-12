<?php

namespace App\Http\Requests\Partner;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A partner's proposed personal price (₹) on a service they offer.
 */
class ProposePriceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->attributes->has('partnerProvider');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'price_rupees' => ['required', 'numeric', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['price_rupees' => __('price')];
    }

    /**
     * Proposed price in paise.
     */
    public function priceMinor(): int
    {
        return (int) round(((float) $this->validated('price_rupees')) * 100);
    }
}
