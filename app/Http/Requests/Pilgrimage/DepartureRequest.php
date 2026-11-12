<?php

namespace App\Http\Requests\Pilgrimage;

use App\Enums\Permission;
use App\Models\PilgrimageDeparture;
use App\Models\Provider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or change a departure (date, seats, fares, status). Changes are immediate and audited.
 */
class DepartureRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->attributes->get('partnerProvider') instanceof Provider || (bool) $this->user()?->hasPermission(Permission::ManagePilgrimages);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $updating = $this->route('departure') instanceof PilgrimageDeparture;

        return [
            'package_id' => [$updating ? 'prohibited' : 'required', 'integer'],
            'starts_on' => [$updating ? 'sometimes' : 'required', 'date_format:Y-m-d'],
            'reporting_time' => ['nullable', 'date_format:H:i'],
            'departure_city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')],
            'boarding_point' => ['nullable', 'string', 'max:200'],
            'seats_total' => [$updating ? 'sometimes' : 'required', 'integer', 'between:1,500'],
            'seats_left' => ['sometimes', 'integer', 'between:0,500'],
            'price_adult_rupees' => ['nullable', 'numeric', 'min:100', 'max:1000000'],
            'price_child_rupees' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'status' => ['sometimes', Rule::in(array_keys(PilgrimageDeparture::STATUSES))],
            'note' => ['nullable', 'string', 'max:255'],
            'expected_version' => ['sometimes', 'integer'],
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
            'starts_on' => __('departure date'),
            'seats_total' => __('seats'),
            'seats_left' => __('seats left'),
            'price_adult_rupees' => __('price per adult'),
            'price_child_rupees' => __('price per child'),
        ];
    }

    /**
     * Departure data in the shape PilgrimageDepartures expects (fares in paise).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->safe()->except(['package_id', 'price_adult_rupees', 'price_child_rupees']);

        if ($this->has('price_adult_rupees') || ! $this->route('departure')) {
            $data['price_adult_minor'] = filled($this->validated('price_adult_rupees')) ? (int) round((float) $this->validated('price_adult_rupees') * 100) : null;
        }

        if ($this->has('price_child_rupees') || ! $this->route('departure')) {
            $data['price_child_minor'] = filled($this->validated('price_child_rupees')) ? (int) round((float) $this->validated('price_child_rupees') * 100) : null;
        }

        if (array_key_exists('departure_city_id', $data)) {
            $data['departure_city_id'] = $data['departure_city_id'] ? (int) $data['departure_city_id'] : null;
        }

        return $data;
    }
}
