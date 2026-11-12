<?php

namespace App\Http\Requests\Account;

use App\Enums\BirthTimeCertainty;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParticipantRequest extends FormRequest
{
    /**
     * Relations offered in the form.
     *
     * @var list<string>
     */
    public const RELATIONS = ['Self', 'Spouse', 'Parent', 'Adult child', 'Sibling', 'Grandparent', 'Relative', 'Friend', 'Other'];

    /**
     * Janma nakshatras offered in the optional birth-star field.
     *
     * @var list<string>
     */
    public const NAKSHATRAS = ['Ashwini', 'Bharani', 'Krittika', 'Rohini', 'Mrigashira', 'Ardra', 'Punarvasu', 'Pushya', 'Ashlesha', 'Magha', 'Purva Phalguni', 'Uttara Phalguni', 'Hasta', 'Chitra', 'Swati', 'Vishakha', 'Anuradha', 'Jyeshtha', 'Mula', 'Purva Ashadha', 'Uttara Ashadha', 'Shravana', 'Dhanishta', 'Shatabhisha', 'Purva Bhadrapada', 'Uttara Bhadrapada', 'Revati'];

    /**
     * Janma rashis (moon signs) offered in the optional field.
     *
     * @var list<string>
     */
    public const RASHIS = ['Mesha', 'Vrishabha', 'Mithuna', 'Karka', 'Simha', 'Kanya', 'Tula', 'Vrishchika', 'Dhanu', 'Makara', 'Kumbha', 'Meena'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'gotra_unknown' => $this->boolean('gotra_unknown'),
            'birth_time' => $this->input('birth_time_certainty') === BirthTimeCertainty::Unknown->value ? null : $this->input('birth_time'),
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
            'display_name' => ['required', 'string', 'min:1', 'max:80'],
            'relation' => ['nullable', Rule::in(self::RELATIONS)],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now()->subYears(18)->toDateString(), 'after:1900-01-01'],
            'birth_time' => ['nullable', 'date_format:H:i'],
            'birth_time_certainty' => ['required', Rule::enum(BirthTimeCertainty::class)],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'gotra' => ['nullable', 'string', 'max:80'],
            'gotra_unknown' => ['boolean'],
            'nakshatra' => ['nullable', Rule::in(self::NAKSHATRAS)],
            'rashi' => ['nullable', Rule::in(self::RASHIS)],
            'permission' => ['accepted'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'display_name.required' => __('Enter a name for this profile.'),
            'birth_date.before_or_equal' => __('Saved profiles are for adults only (18 or older).'),
            'birth_time.date_format' => __('Enter the time as hours and minutes, for example 06:45.'),
            'permission.accepted' => __('Confirm that you are this person or have their permission.'),
        ];
    }

    /**
     * Attributes to store on the participant.
     *
     * @return array<string, mixed>
     */
    public function participantAttributes(): array
    {
        $data = $this->validated();

        return [
            'display_name' => $data['display_name'],
            'relation' => $data['relation'] ?? null,
            'birth_date' => $data['birth_date'] ?? null,
            'birth_time' => $data['birth_time'] ?? null,
            'birth_time_certainty' => $data['birth_time_certainty'],
            'birth_place' => $data['birth_place'] ?? null,
            'gotra' => $data['gotra_unknown'] ? 'Unknown' : ($data['gotra'] ?? null),
            'nakshatra' => $data['nakshatra'] ?? null,
            'rashi' => $data['rashi'] ?? null,
            'permission_confirmed_at' => now(),
        ];
    }
}
