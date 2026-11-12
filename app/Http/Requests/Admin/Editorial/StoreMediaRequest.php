<?php

namespace App\Http\Requests\Admin\Editorial;

use App\Services\Editorial\MediaLibrary;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * New editorial image with rights and accessibility metadata.
 */
class StoreMediaRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MediaLibrary::MAX_KILOBYTES],
        ] + UpdateMediaRequest::metadataRules();
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return UpdateMediaRequest::metadataMessages() + [
            'file.mimes' => 'Upload a JPG, PNG or WebP image.',
            'file.max' => 'Images must be 5 MB or smaller.',
        ];
    }
}
