<?php

namespace App\Http\Requests\Pilgrimage;

use App\Enums\Permission;
use App\Enums\ProviderType;
use App\Models\PilgrimagePackage;
use App\Models\Provider;
use App\Services\Partners\PartnerPortal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A pilgrimage package proposed by a tour operator (partner portal, admin approval) or saved by
 * an admin with pilgrimage.manage. Prices are entered in rupees and stored in paise.
 */
class PackageRequest extends FormRequest
{
    /** Repeatable line fields. */
    public const LINE_FIELDS = ['inclusions', 'exclusions'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->partnerProvider() !== null || (bool) $this->user()?->hasPermission(Permission::ManagePilgrimages);
    }

    /**
     * Drop blank lines and empty itinerary days.
     */
    protected function prepareForValidation(): void
    {
        $lines = [];

        foreach (self::LINE_FIELDS as $field) {
            $lines[$field] = array_values(array_filter((array) $this->input($field, []), fn ($line) => is_string($line) && trim($line) !== ''));
        }

        $lines['itinerary'] = array_values(array_filter((array) $this->input('itinerary', []), fn ($day) => is_array($day) && trim((string) ($day['title'] ?? '')) !== ''));
        $lines['elderly_friendly'] = $this->boolean('elderly_friendly');

        $this->merge($lines);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $package = $this->route('package');
        $currentImage = $package instanceof PilgrimagePackage ? $package->cover_image_path : null;
        $isAdmin = $this->partnerProvider() === null;

        $rules = [
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:6000'],
            'temple_ids' => ['required', 'array', 'min:1', 'max:12'],
            'temple_ids.*' => ['integer', 'distinct', Rule::exists('temples', 'id')->where('status', 'published')],
            'departure_city_ids' => ['required', 'array', 'min:1', 'max:8'],
            'departure_city_ids.*' => ['integer', 'distinct', Rule::exists('cities', 'id')],
            'duration_days' => ['required', 'integer', 'between:1,30'],
            'duration_nights' => ['required', 'integer', 'between:0,29', 'lte:duration_days'],
            'itinerary' => ['required', 'array', 'min:1', 'max:30'],
            'itinerary.*.title' => ['required', 'string', 'max:160'],
            'itinerary.*.details' => ['nullable', 'string', 'max:1500'],
            'itinerary.*.te_title' => ['nullable', 'string', 'max:160'],
            'itinerary.*.te_details' => ['nullable', 'string', 'max:1500'],
            'transport_mode' => ['required', Rule::in(array_keys(PilgrimagePackage::TRANSPORT_MODES))],
            'stay_category' => ['required', Rule::in(array_keys(PilgrimagePackage::STAY_CATEGORIES))],
            'group_size_min' => ['nullable', 'integer', 'between:1,500'],
            'group_size_max' => ['nullable', 'integer', 'between:1,500', 'gte:group_size_min'],
            'elderly_friendly' => ['boolean'],
            'accessibility_notes' => ['nullable', 'string', 'max:1500'],
            'cover_image_path' => $isAdmin
                ? ['nullable', 'string', 'max:255', 'starts_with:storage/,images/', 'not_regex:/(\.\.|\\\\|:\/\/)/']
                : ['nullable', 'string', 'max:255', $this->ownImageRule($currentImage)],
            'price_adult_rupees' => ['required', 'numeric', 'min:100', 'max:1000000'],
            'price_child_rupees' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'cancellation_terms' => ['required', 'string', 'max:3000'],
            'te_title' => ['nullable', 'string', 'max:160'],
            'te_summary' => ['nullable', 'string', 'max:500'],
            'te_description' => ['nullable', 'string', 'max:6000'],
            'te_cancellation_terms' => ['nullable', 'string', 'max:3000'],
            'te_accessibility_notes' => ['nullable', 'string', 'max:1500'],
        ];

        foreach (self::LINE_FIELDS as $field) {
            $rules[$field] = ['array', 'max:30'];
            $rules[$field.'.*'] = ['string', 'max:300'];
        }

        if ($isAdmin && ! $package instanceof PilgrimagePackage) {
            $rules['provider_id'] = ['required', 'integer', Rule::exists('providers', 'id')->where('type', ProviderType::TourOperator->value)];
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
            'temple_ids' => __('temples'),
            'departure_city_ids' => __('departure cities'),
            'price_adult_rupees' => __('price per adult'),
            'price_child_rupees' => __('price per child'),
            'itinerary.*.title' => __('day title'),
            'provider_id' => 'tour operator',
            'cover_image_path' => __('cover image'),
        ];
    }

    /**
     * Package data in the shape PilgrimagePackages stores (prices in paise).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->safe()->only([
            'title', 'summary', 'description', 'duration_days', 'duration_nights', 'transport_mode', 'stay_category',
            'group_size_min', 'group_size_max', 'elderly_friendly', 'accessibility_notes', 'cancellation_terms', ...self::LINE_FIELDS,
        ]);

        foreach (self::LINE_FIELDS as $field) {
            $data[$field] = array_values(array_map('trim', $data[$field] ?? []));
        }

        $data['temple_ids'] = array_values(array_map('intval', $this->validated('temple_ids')));
        $data['departure_city_ids'] = array_values(array_map('intval', $this->validated('departure_city_ids')));
        $data['duration_days'] = (int) $data['duration_days'];
        $data['duration_nights'] = (int) $data['duration_nights'];
        $data['group_size_min'] = isset($data['group_size_min']) ? (int) $data['group_size_min'] : null;
        $data['group_size_max'] = isset($data['group_size_max']) ? (int) $data['group_size_max'] : null;
        $data['elderly_friendly'] = (bool) ($data['elderly_friendly'] ?? false);
        $data['cover_image_path'] = $this->validated('cover_image_path') ?: null;
        $data['price_adult_minor'] = (int) round(((float) $this->validated('price_adult_rupees')) * 100);
        $data['price_child_minor'] = filled($this->validated('price_child_rupees')) ? (int) round(((float) $this->validated('price_child_rupees')) * 100) : null;
        $data['itinerary'] = array_values(array_map(fn (array $day) => array_filter([
            'title' => trim((string) $day['title']),
            'details' => trim((string) ($day['details'] ?? '')),
            'te_title' => trim((string) ($day['te_title'] ?? '')),
            'te_details' => trim((string) ($day['te_details'] ?? '')),
        ], fn (string $value, string $key) => $key === 'title' || $value !== '', ARRAY_FILTER_USE_BOTH), $this->validated('itinerary')));

        $telugu = $this->telugu();

        if (array_filter($telugu) !== []) {
            $data['translations'] = ['te' => [...$telugu, 'approved' => true]];
        }

        return $data;
    }

    /**
     * Telugu variant entered with the package.
     *
     * @return array{title: string|null, summary: string|null, description: string|null, cancellation_terms: string|null, accessibility_notes: string|null}
     */
    public function telugu(): array
    {
        return [
            'title' => $this->validated('te_title') ?: null,
            'summary' => $this->validated('te_summary') ?: null,
            'description' => $this->validated('te_description') ?: null,
            'cancellation_terms' => $this->validated('te_cancellation_terms') ?: null,
            'accessibility_notes' => $this->validated('te_accessibility_notes') ?: null,
        ];
    }

    /**
     * Provider managed by the signed-in partner (null for admins).
     */
    public function partnerProvider(): ?Provider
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
