<?php

namespace App\Http\Requests\Public;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TempleCorrectionRequest extends FormRequest
{
    /**
     * Fields a visitor may suggest corrections for.
     */
    public const FIELDS = [
        'name' => 'Temple name',
        'local_name' => 'Local name',
        'deity' => 'Presiding deity',
        'address' => 'Address or location',
        'introduction' => 'Introduction',
        'etiquette' => 'Visitor etiquette',
        'accessibility_info' => 'Accessibility',
        'opening_notes' => 'Opening times',
        'contact_phone' => 'Contact phone',
        'official_url' => 'Official website',
        'closure' => 'Temporary or permanent closure',
        'affiliation' => 'Misleading affiliation',
        'other' => 'Something else',
    ];

    /**
     * Anyone may suggest a correction; the route is rate limited.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'field' => ['required', Rule::in(array_keys(self::FIELDS))],
            'proposed_text' => ['required', 'string', 'min:5', 'max:3000'],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
            'contact_email' => ['nullable', 'required_if_accepted:contact_permission', 'email', 'max:190'],
            'contact_permission' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_email.required_if_accepted' => __('Add an email address so we can tell you the outcome, or untick the permission box.'),
            'source_url.url' => __('Enter a full web address starting with https://'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'field' => __('field'),
            'proposed_text' => __('proposed correction'),
            'source_url' => __('source link'),
            'contact_email' => __('email'),
        ];
    }
}
