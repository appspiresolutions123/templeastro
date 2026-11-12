<?php

namespace App\Http\Requests\Partner;

use App\Services\Editorial\MediaLibrary;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An image a partner uploads for their profile or services. Alt text is required.
 */
class StorePartnerMediaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->attributes->has('partnerProvider');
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
            'alt_text' => ['required', 'string', 'min:3', 'max:200'],
            'rights_holder' => ['nullable', 'string', 'max:120'],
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
            'file.mimes' => __('Upload a JPG, PNG or WebP image.'),
            'file.max' => __('Images must be 5 MB or smaller.'),
            'alt_text.required' => __('Describe the image for people who cannot see it.'),
        ];
    }
}
