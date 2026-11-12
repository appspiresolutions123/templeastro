<?php

namespace App\Http\Requests\Partner;

use App\Enums\PricingType;
use App\Models\Provider;
use App\Models\Service;
use App\Services\Partners\PartnerPortal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A partner's proposed new service or edit of a service they own (admin approval required).
 */
class ProposeServiceRequest extends FormRequest
{
    /** Repeatable line fields. */
    public const LINE_FIELDS = ['steps', 'preparation', 'inclusions', 'exclusions', 'materials', 'deliverables'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->provider() !== null;
    }

    /**
     * Prepare the data for validation: drop blank repeatable lines.
     */
    protected function prepareForValidation(): void
    {
        $lines = [];

        foreach (self::LINE_FIELDS as $field) {
            $lines[$field] = array_values(array_filter((array) $this->input($field, []), fn ($line) => is_string($line) && trim($line) !== ''));
        }

        $this->merge($lines);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $provider = $this->provider();
        $portal = app(PartnerPortal::class);
        $service = $this->route('service');
        $currentImage = $service instanceof Service ? $service->image_path : null;

        $rules = [
            'title' => ['required', 'string', 'max:160'],
            'service_category_id' => ['nullable', 'integer', Rule::exists('service_categories', 'id')->where('domain', $provider->type->domain()->value)],
            'summary' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:5000'],
            'limitations' => ['nullable', 'string', 'max:2000'],
            'delivery_modes' => ['required', 'array', 'min:1'],
            'delivery_modes.*' => ['string', 'distinct', Rule::in($portal->modeValues($provider->type))],
            'languages' => ['array', 'max:12'],
            'languages.*' => ['string', 'max:40', 'distinct'],
            'tradition' => ['nullable', 'string', 'max:120'],
            'duration_minutes' => ['required', 'integer', 'between:15,600'],
            'lead_time_hours' => ['required', 'integer', 'between:0,720'],
            'pricing_type' => ['required', Rule::enum(PricingType::class)],
            'price_rupees' => ['nullable', 'required_if:pricing_type,fixed', 'numeric', 'min:1', 'max:1000000'],
            'price_note' => ['nullable', 'required_if:pricing_type,quote', 'string', 'max:255'],
            'service_city_ids' => ['array'],
            'service_city_ids.*' => ['integer', 'distinct', Rule::exists('cities', 'id')->where('is_service_zone', true)],
            'image_path' => ['nullable', 'string', 'max:255', $this->ownImageRule($currentImage)],
            'te_title' => ['nullable', 'string', 'max:160'],
            'te_summary' => ['nullable', 'string', 'max:500'],
            'te_description' => ['nullable', 'string', 'max:5000'],
        ];

        foreach (self::LINE_FIELDS as $field) {
            $rules[$field] = ['array', 'max:30'];
            $rules[$field.'.*'] = ['string', 'max:300'];
        }

        return $rules;
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'price_rupees' => __('price'),
            'price_note' => __('quote note'),
            'service_category_id' => __('category'),
            'delivery_modes' => __('delivery modes'),
            'te_title' => __('Telugu title'),
            'te_summary' => __('Telugu summary'),
            'te_description' => __('Telugu description'),
        ];
    }

    /**
     * Proposal data in the shape PartnerSubmissions stores (prices in paise).
     *
     * @return array<string, mixed>
     */
    public function proposal(): array
    {
        $data = $this->safe()->except(['price_rupees', 'te_title', 'te_summary', 'te_description']);
        $fixed = $data['pricing_type'] === PricingType::Fixed->value;

        foreach ([...self::LINE_FIELDS, 'delivery_modes', 'languages'] as $field) {
            $data[$field] = array_values(array_map('trim', $data[$field] ?? []));
        }

        $data['service_city_ids'] = array_map('intval', array_values($data['service_city_ids'] ?? []));
        $data['service_category_id'] = isset($data['service_category_id']) ? (int) $data['service_category_id'] : null;
        $data['duration_minutes'] = (int) $data['duration_minutes'];
        $data['lead_time_hours'] = (int) $data['lead_time_hours'];
        $data['price_minor'] = $fixed ? (int) round(((float) $this->validated('price_rupees')) * 100) : null;
        $data['price_note'] = $fixed ? null : ($data['price_note'] ?? null);
        $data['image_path'] = ($data['image_path'] ?? null) ?: null;

        return $data;
    }

    /**
     * Telugu variant entered with the proposal.
     *
     * @return array{title: string|null, summary: string|null, description: string|null}
     */
    public function telugu(): array
    {
        return [
            'title' => $this->validated('te_title') ?: null,
            'summary' => $this->validated('te_summary') ?: null,
            'description' => $this->validated('te_description') ?: null,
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
                $fail(__('Choose an image you uploaded through the partner portal.'));
            }
        };
    }
}
