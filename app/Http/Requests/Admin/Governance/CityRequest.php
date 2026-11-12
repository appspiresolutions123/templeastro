<?php

namespace App\Http\Requests\Admin\Governance;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * City / location configuration (service zone and Panchangam coverage).
 */
class CityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name'))),
            'aliases' => $this->splitList($this->input('aliases')),
            'postcode_prefixes' => $this->splitList($this->input('postcode_prefixes')),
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
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', Rule::unique('cities', 'slug')->ignore($this->route('city'))],
            'state' => ['required', 'string', 'max:120'],
            'name_te' => ['nullable', 'string', 'max:120'],
            'aliases' => ['array', 'max:20'],
            'aliases.*' => ['string', 'max:80'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'timezone' => ['required', 'timezone:all'],
            'postcode_prefixes' => ['array', 'max:50'],
            'postcode_prefixes.*' => ['regex:/^\d{2,6}$/'],
            'is_service_zone' => ['boolean'],
            'is_panchangam_supported' => ['boolean'],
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
            'postcode_prefixes.*.regex' => 'Postcode prefixes must be 2–6 digits.',
            'timezone.timezone' => 'Use an IANA timezone such as Asia/Kolkata.',
        ];
    }

    /**
     * Split a comma/newline separated list (or pass an array through).
     *
     * @return list<string>
     */
    private function splitList(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[,\n]+/', (string) $value);

        return collect($items)->map(fn ($v) => trim((string) $v))->filter()->unique()->values()->all();
    }
}
