<?php

namespace App\Http\Requests\Admin\Editorial;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A festival occurrence for one year/region/convention. Dates are always entered explicitly:
 * there is no annual rollover from a previous year's Gregorian date (REQ F02).
 */
class OccurrenceRequest extends FormRequest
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
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'region' => ['required', 'string', 'max:48'],
            'convention' => ['nullable', 'string', 'max:48'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'timing_note' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['boolean'],
            'sources' => ['required', 'array', 'min:1', 'max:10'],
            'sources.*.label' => ['required', 'string', 'max:160'],
            'sources.*.url' => ['required', 'url:https,http', 'max:500'],
            'sources.*.checked_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $startsOn = (string) $this->input('starts_on');

                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startsOn) && (int) substr($startsOn, 0, 4) !== (int) $this->input('year')) {
                    $validator->errors()->add('starts_on', 'The start date must fall in the occurrence year. Enter each year from the approved source; dates are never copied forward.');
                }
            },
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
            'sources' => 'source',
            'sources.*.label' => 'source label',
            'sources.*.url' => 'source URL',
            'sources.*.checked_at' => 'source checked date',
            'starts_on' => 'start date',
            'ends_on' => 'end date',
        ];
    }
}
