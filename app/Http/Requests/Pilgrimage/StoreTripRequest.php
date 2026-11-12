<?php

namespace App\Http\Requests\Pilgrimage;

use App\Models\PilgrimageTrip;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A devotee's trip request for a departure, optionally with a pooja at a destination temple.
 */
class StoreTripRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Drop empty traveller rows and an unused pooja block.
     */
    protected function prepareForValidation(): void
    {
        $travellers = array_values(array_filter((array) $this->input('travellers', []), fn ($row) => is_array($row) && trim((string) ($row['name'] ?? '')) !== ''));
        $pooja = $this->input('pooja');

        $this->merge([
            'travellers' => $travellers,
            'pooja' => is_array($pooja) && filled($pooja['service_id'] ?? null) ? $pooja : null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'departure_id' => ['required', 'integer'],
            'adults' => ['required', 'integer', 'between:1,30'],
            'children' => ['nullable', 'integer', 'between:0,20'],
            'seniors' => ['nullable', 'integer', 'between:0,30', 'lte:adults'],
            'needs' => ['array'],
            'needs.*' => ['string', Rule::in(array_keys(PilgrimageTrip::NEEDS))],
            'travellers' => ['array', 'max:50'],
            'travellers.*.name' => ['required', 'string', 'max:120'],
            'travellers.*.age' => ['nullable', 'integer', 'between:0,110'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'regex:/^\+?[0-9 ()-]{8,20}$/'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'pooja' => ['nullable', 'array'],
            'pooja.temple_id' => ['required_with:pooja', 'integer'],
            'pooja.service_id' => ['required_with:pooja', 'integer'],
            'pooja.provider_id' => ['nullable', 'integer'],
            'pooja.day' => ['nullable', 'integer', 'between:1,30'],
            'pooja.gotra' => ['nullable', 'string', 'max:80'],
            'pooja.venue' => ['nullable', 'string', Rule::in(array_keys(PilgrimageTrip::POOJA_VENUES))],
            'consent' => ['accepted'],
            'submission_key' => ['required', 'string', 'max:64'],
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
            'departure_id' => __('departure'),
            'travellers.*.name' => __('traveller name'),
            'travellers.*.age' => __('traveller age'),
            'contact_phone' => __('phone number'),
            'pooja.temple_id' => __('temple for the pooja'),
            'pooja.service_id' => __('pooja'),
            'consent' => __('consent'),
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
            'consent.accepted' => __('Please confirm that you may share these travellers\' details for this trip.'),
            'seniors.lte' => __('Senior citizens are counted among the adults.'),
        ];
    }
}
