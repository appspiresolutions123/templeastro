<?php

namespace App\Http\Requests\Admin\Editorial;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Rights and accessibility metadata for an image. Alt text is required unless the image is decorative.
 */
class UpdateMediaRequest extends FormRequest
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
        return self::metadataRules();
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::metadataMessages();
    }

    /**
     * Shared metadata rules.
     *
     * @return array<string, array<int, string>>
     */
    public static function metadataRules(): array
    {
        return [
            'is_decorative' => ['boolean'],
            'alt_text' => ['exclude_if:is_decorative,true', 'exclude_if:is_decorative,1', 'required', 'string', 'min:3', 'max:255'],
            'rights_holder' => ['required', 'string', 'max:160'],
            'license' => ['required', 'string', 'max:160'],
            'credit' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Shared metadata messages.
     *
     * @return array<string, string>
     */
    public static function metadataMessages(): array
    {
        return [
            'alt_text.required' => 'Describe the image in alt text, or mark it as decorative.',
            'rights_holder.required' => 'Record who holds the rights to this image.',
            'license.required' => 'Record the licence or permission for this image.',
        ];
    }
}
