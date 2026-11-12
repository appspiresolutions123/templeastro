<?php

namespace App\Http\Requests\Account;

use App\Enums\FamilyDateKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A recurring family date: a civil month and day (least data), or a lunar rule — amanta masa,
 * paksha and tithi — for shraddhams and other tithi-based dates, where the civil date is optional.
 */
class FamilyDateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(FamilyDateKind::class)],
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'participant_id' => ['nullable', 'integer', Rule::exists('participants', 'id')->where('user_id', $this->user()?->id)],
            'follows_tithi' => ['sometimes', 'boolean'],
            'month' => ['exclude_if:follows_tithi,true', 'required', 'integer', 'between:1,12'],
            'day' => ['exclude_if:follows_tithi,true', 'required', 'integer', 'between:1,31'],
            'year' => ['nullable', 'integer', 'between:1900,'.now()->year],
            'tithi_note' => ['nullable', 'string', 'max:160'],
            'lunar_masa' => ['exclude_unless:follows_tithi,true', 'required', 'integer', 'between:1,12'],
            'lunar_paksha' => ['exclude_unless:follows_tithi,true', 'required', Rule::in(['shukla', 'krishna'])],
            'lunar_tithi' => ['exclude_unless:follows_tithi,true', 'required', 'integer', 'between:1,15'],
        ];
    }

    /**
     * Reject impossible days such as 31 April.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('follows_tithi')) {
                    return;
                }

                $month = (int) $this->input('month');
                $day = (int) $this->input('day');

                if ($month >= 1 && $month <= 12 && $day > [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$month - 1]) {
                    $validator->errors()->add('day', __('That day does not exist in the chosen month.'));
                }
            },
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
            'label.required' => __('Add a short name for this date, for example “Amma’s birthday”.'),
            'participant_id.exists' => __('Choose one of your family members.'),
            'lunar_masa.required' => __('Choose the lunar month (masa).'),
            'lunar_paksha.required' => __('Choose the paksha.'),
            'lunar_tithi.required' => __('Choose the tithi.'),
        ];
    }

    /**
     * Attributes to store.
     *
     * @return array<string, mixed>
     */
    public function dateAttributes(): array
    {
        $data = $this->validated();

        $lunar = (bool) ($data['follows_tithi'] ?? false);

        return [
            'kind' => $data['kind'],
            'label' => trim($data['label']),
            'participant_id' => $data['participant_id'] ?? null,
            'month' => $lunar ? null : (int) $data['month'],
            'day' => $lunar ? null : (int) $data['day'],
            'year' => isset($data['year']) ? (int) $data['year'] : null,
            'tithi_note' => filled($data['tithi_note'] ?? null) ? trim($data['tithi_note']) : null,
            'lunar_masa' => $lunar ? (int) $data['lunar_masa'] : null,
            'lunar_paksha' => $lunar ? $data['lunar_paksha'] : null,
            'lunar_tithi' => $lunar ? (int) $data['lunar_tithi'] : null,
        ];
    }
}
