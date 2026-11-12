<?php

namespace App\Http\Requests\Partner;

use App\Models\Provider;
use App\Services\Partners\PartnerPortal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A partner's proposed profile; it goes live only after an admin approves it.
 */
class ProposeProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->provider() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $portal = app(PartnerPortal::class);
        $provider = $this->provider();

        return [
            'name' => ['required', 'string', 'max:120'],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:3000'],
            'languages' => ['array', 'max:12'],
            'languages.*' => ['string', 'max:40', 'distinct'],
            'specializations' => ['array', 'max:20'],
            'specializations.*' => ['string', 'max:60', 'distinct'],
            'traditions' => ['array', 'max:10'],
            'traditions.*' => ['string', 'max:60', 'distinct'],
            'experience_years' => ['nullable', 'integer', 'between:0,80'],
            'service_city_ids' => ['array'],
            'service_city_ids.*' => ['integer', 'distinct', Rule::exists('cities', 'id')->where('is_service_zone', true)],
            'delivery_modes' => ['required', 'array', 'min:1'],
            'delivery_modes.*' => ['string', 'distinct', Rule::in($portal->modeValues($provider->type))],
            'photo_path' => ['nullable', 'string', 'max:255', $this->ownImageRule($provider->photo_path)],
            'te_name' => ['nullable', 'string', 'max:120'],
            'te_headline' => ['nullable', 'string', 'max:160'],
            'te_bio' => ['nullable', 'string', 'max:3000'],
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
            'te_name' => __('Telugu name'),
            'te_headline' => __('Telugu headline'),
            'te_bio' => __('Telugu bio'),
            'delivery_modes' => __('delivery modes'),
            'service_city_ids' => __('service cities'),
        ];
    }

    /**
     * Provider managed by the signed-in partner.
     */
    public function provider(): ?Provider
    {
        $provider = $this->attributes->get('partnerProvider');

        return $provider instanceof Provider ? $provider : null;
    }

    /**
     * The image must be unchanged or one of the partner's own clean uploads.
     */
    private function ownImageRule(?string $current): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            if (! app(PartnerPortal::class)->acceptsImagePath($this->user(), is_string($value) ? $value : null, $current)) {
                $fail(__('Choose a photo you uploaded through the partner portal.'));
            }
        };
    }
}
