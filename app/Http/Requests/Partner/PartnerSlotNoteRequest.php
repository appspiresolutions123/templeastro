<?php

namespace App\Http\Requests\Partner;

use App\Models\Provider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Note recorded when a partner blocks (required) or re-opens a slot.
 */
class PartnerSlotNoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->attributes->get('partnerProvider') instanceof Provider;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'note' => [$this->routeIs('partner.availability.block') ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }
}
