<?php

namespace App\Http\Requests\Partner;

use App\Models\Provider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A weekly pattern: days of week × start times × number of weeks, in the partner's timezone.
 */
class StorePartnerRecurringSlotsRequest extends FormRequest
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
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'weeks' => ['required', 'integer', 'between:1,8'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'times' => ['required', 'array', 'min:1', 'max:12'],
            'times.*' => ['required', 'date_format:H:i', 'distinct'],
            ...StorePartnerSlotRequest::sharedRules($this->attributes->get('partnerProvider')),
        ];
    }
}
