<?php

namespace App\Http\Requests\Partner;

use App\Models\Provider;
use App\Services\Partners\PartnerPortal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One availability slot entered by the partner in their own timezone (Asia/Kolkata by default).
 */
class StorePartnerSlotRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            ...self::sharedRules($this->attributes->get('partnerProvider')),
        ];
    }

    /**
     * Rules shared by single slots and weekly patterns.
     *
     * @return array<string, array<mixed>>
     */
    public static function sharedRules(Provider $provider): array
    {
        return [
            'duration_minutes' => ['required', 'integer', 'between:15,600'],
            'buffer_minutes' => ['required', 'integer', 'between:0,240'],
            'mode' => ['nullable', Rule::in(app(PartnerPortal::class)->modeValues($provider->type))],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
