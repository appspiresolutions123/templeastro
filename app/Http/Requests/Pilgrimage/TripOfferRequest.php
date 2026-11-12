<?php

namespace App\Http\Requests\Pilgrimage;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An exact trip offer from the operator portal or the admin trips queue (rupees in, paise out).
 */
class TripOfferRequest extends FormRequest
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
            'base_rupees' => ['required', 'numeric', 'min:1', 'max:5000000'],
            'travel_rupees' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'tax_rupees' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'expires_in_hours' => ['nullable', 'integer', 'between:6,168'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'base_rupees' => __('trip fare'),
            'travel_rupees' => __('extra transport'),
            'tax_rupees' => __('tax'),
            'expires_in_hours' => __('offer validity'),
        ];
    }

    /**
     * Offer data for TripOffers::issue().
     *
     * @return array{base_minor: int, travel_minor: int, tax_minor: int, notes: string|null, expires_in_hours: int}
     */
    public function offer(): array
    {
        $paise = fn (?string $key) => (int) round(((float) ($this->validated($key) ?? 0)) * 100);

        return [
            'base_minor' => $paise('base_rupees'),
            'travel_minor' => $paise('travel_rupees'),
            'tax_minor' => $paise('tax_rupees'),
            'notes' => $this->validated('notes'),
            'expires_in_hours' => (int) ($this->validated('expires_in_hours') ?? 48),
        ];
    }
}
