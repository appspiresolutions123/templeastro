<?php

namespace App\Http\Requests\Admin\Editorial;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reviewer approval with the provenance, rights, accessibility and cultural checklist (PRD section 22).
 */
class ApproveVersionRequest extends FormRequest
{
    /**
     * Checklist items the reviewer must confirm.
     */
    public const CHECKLIST = [
        'sources' => 'Sources are present, cited and checked',
        'rights' => 'Text, translation and media rights are cleared',
        'accessibility' => 'Accessibility checked: headings, alt text, meaningful links',
        'cultural' => 'Cultural accuracy and translation reviewed',
    ];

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
        $rules = [
            'note' => ['nullable', 'string', 'max:1000'],
            'schedule_at' => ['nullable', 'date', 'after:now'],
        ];

        foreach (array_keys(self::CHECKLIST) as $item) {
            $rules["checklist.{$item}"] = ['accepted'];
        }

        return $rules;
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return collect(self::CHECKLIST)
            ->mapWithKeys(fn (string $label, string $item) => ["checklist.{$item}.accepted" => "Confirm: {$label}."])
            ->all() + ['schedule_at.after' => 'The scheduled time must be in the future.'];
    }
}
