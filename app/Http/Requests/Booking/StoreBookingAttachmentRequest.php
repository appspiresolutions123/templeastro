<?php

namespace App\Http\Requests\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A single floor-plan upload. Type, signature, size, count and malware checks
 * happen in AttachmentService so rejected files stay visible with a reason (AC 09).
 */
class StoreBookingAttachmentRequest extends FormRequest
{
    /**
     * Uploads require a signed-in devotee (route middleware).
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
            'file' => ['required', 'file'],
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
            'file.required' => __('Choose a PDF, JPG or PNG file to upload.'),
            'file.file' => __('The upload did not complete. Please try again.'),
            'file.uploaded' => __('The upload did not complete. Files must be 10 MB or smaller.'),
        ];
    }
}
