<?php

namespace App\Http\Requests\Admin\Operations\Providers;

use App\Enums\DeliveryMode;
use App\Enums\Permission;
use App\Enums\ProviderType;
use App\Models\Provider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Create or update a provider record (AD S06). Contact, consent and evidence fields are private.
 */
class ProviderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ManageProviders) ?? false;
    }

    /**
     * Normalise the slug and list inputs before validation.
     */
    protected function prepareForValidation(): void
    {
        $slug = trim((string) $this->input('slug'));

        $this->merge([
            'slug' => Str::slug($slug !== '' ? $slug : (string) $this->input('name')),
            'credentials' => collect($this->input('credentials', []))
                ->filter(fn ($row) => is_array($row) && trim((string) ($row['title'] ?? '')) !== '')
                ->values()
                ->all(),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Provider|null $provider */
        $provider = $this->route('provider');

        return [
            'type' => ['required', Rule::enum(ProviderType::class)],
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:140', 'alpha_dash', Rule::unique('providers', 'slug')->ignore($provider?->id)],
            'headline' => ['nullable', 'string', 'max:200'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'languages' => ['array', 'max:12'],
            'languages.*' => ['string', 'max:40'],
            'specializations' => ['array', 'max:20'],
            'specializations.*' => ['string', 'max:80'],
            'traditions' => ['array', 'max:12'],
            'traditions.*' => ['string', 'max:80'],
            'credentials' => ['array', 'max:20'],
            'credentials.*.title' => ['required', 'string', 'max:160'],
            'credentials.*.issuer' => ['nullable', 'string', 'max:160'],
            'credentials.*.year' => ['nullable', 'integer', 'between:1950,'.now()->year],
            'experience_years' => ['nullable', 'integer', 'between:0,80'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'service_city_ids' => ['array'],
            'service_city_ids.*' => ['integer', 'exists:cities,id'],
            'delivery_modes' => ['required', 'array', 'min:1'],
            'delivery_modes.*' => [Rule::enum(DeliveryMode::class)],
            'timezone' => ['required', 'timezone:all'],
            'accent' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'photo_path' => ['nullable', 'string', 'max:255', 'starts_with:storage/,images/', 'not_regex:/(\.\.|\\\\|:\/\/)/'],
            'translation_te' => ['nullable', 'array'],
            'translation_te.name' => ['nullable', 'string', 'max:120'],
            'translation_te.headline' => ['nullable', 'string', 'max:200'],
            'translation_te.bio' => ['nullable', 'string', 'max:5000'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'consent_recorded' => ['boolean'],
            'evidence_notes' => ['nullable', 'string', 'max:5000'],
            'private_notes' => ['nullable', 'string', 'max:5000'],
            'service_ids' => ['array'],
            'service_ids.*' => ['integer', 'exists:services,id'],
        ];
    }

    /**
     * Custom attribute names for error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'credentials.*.title' => 'credential title',
            'credentials.*.year' => 'credential year',
            'delivery_modes' => 'delivery modes',
            'photo_path' => 'profile photo',
            'translation_te.name' => 'Telugu name',
            'translation_te.headline' => 'Telugu headline',
            'translation_te.bio' => 'Telugu bio',
        ];
    }

    /**
     * Custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo_path.starts_with' => 'Choose the profile photo from the media library.',
            'photo_path.not_regex' => 'Choose the profile photo from the media library.',
        ];
    }
}
