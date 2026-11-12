<?php

namespace App\Http\Requests\Admin\Operations\Services;

use App\Enums\DeliveryMode;
use App\Enums\Permission;
use App\Enums\PricingType;
use App\Enums\ServiceDomain;
use App\Models\Service;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Service catalog editor (AD S09). Prices are entered in rupees and stored in paise.
 */
class ServiceRequest extends FormRequest
{
    /**
     * Repeatable text lists on the service.
     *
     * @var list<string>
     */
    public const LISTS = ['steps', 'preparation', 'inclusions', 'exclusions', 'materials', 'deliverables'];

    /**
     * Supported intake question types.
     *
     * @var list<string>
     */
    public const QUESTION_TYPES = ['text', 'textarea', 'select', 'yes_no'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ManageServices) ?? false;
    }

    /**
     * Normalise the slug and drop blank list rows before validation.
     */
    protected function prepareForValidation(): void
    {
        $slug = trim((string) $this->input('slug'));
        $lists = [];

        foreach (self::LISTS as $list) {
            $lists[$list] = collect($this->input($list, []))
                ->map(fn ($row) => trim((string) $row))
                ->filter()
                ->values()
                ->all();
        }

        $questions = collect($this->input('intake_questions', []))
            ->filter(fn ($row) => is_array($row) && trim((string) ($row['label'] ?? '')) !== '')
            ->map(fn (array $row) => [
                ...$row,
                'key' => Str::slug(trim((string) ($row['key'] ?? '')) !== '' ? (string) $row['key'] : (string) $row['label'], '_'),
                'options' => collect($row['options'] ?? [])->map(fn ($option) => trim((string) $option))->filter()->values()->all(),
            ])
            ->values()
            ->all();

        $this->merge([
            'slug' => Str::slug($slug !== '' ? $slug : (string) $this->input('title')),
            'intake_questions' => $questions,
            'translation_te' => [
                ...(array) $this->input('translation_te', []),
                'preparation' => collect($this->input('translation_te.preparation', []))->map(fn ($row) => trim((string) $row))->filter()->values()->all(),
            ],
            ...$lists,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Service|null $service */
        $service = $this->route('service');
        $rules = [
            'domain' => ['required', Rule::in(array_map(fn (ServiceDomain $domain) => $domain->value, ServiceDomain::catalog()))],
            'service_category_id' => ['nullable', 'integer', Rule::exists('service_categories', 'id')->where('domain', $this->input('domain'))],
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:180', 'alpha_dash', Rule::unique('services', 'slug')->ignore($service?->id)],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:10000'],
            'limitations' => ['nullable', 'string', 'max:2000'],
            'delivery_modes' => ['required', 'array', 'min:1'],
            'delivery_modes.*' => [Rule::enum(DeliveryMode::class)],
            'languages' => ['array', 'max:12'],
            'languages.*' => ['string', 'max:40'],
            'tradition' => ['nullable', 'string', 'max:120'],
            'property_type' => ['nullable', Rule::in(['residential', 'commercial', 'plot'])],
            'duration_minutes' => ['required', 'integer', 'between:15,1440'],
            'capacity' => ['required', 'integer', 'between:1,50'],
            'lead_time_hours' => ['required', 'integer', 'between:0,2160'],
            'pricing_type' => ['required', Rule::enum(PricingType::class)],
            'price_rupees' => [Rule::requiredIf($this->input('pricing_type') === PricingType::Fixed->value), 'nullable', 'numeric', 'min:1', 'max:10000000', 'decimal:0,2'],
            'price_note' => ['nullable', 'string', 'max:160'],
            'assignment_model' => ['required', Rule::in(['named', 'assigned'])],
            'service_city_ids' => ['array'],
            'service_city_ids.*' => ['integer', Rule::exists('cities', 'id')->where('is_service_zone', true)],
            'policy_version_id' => ['nullable', 'integer', Rule::exists('policy_versions', 'id')->where('slug', 'cancellation-refunds')],
            'accepts_attachments' => ['boolean'],
            'requires_birth_details' => ['boolean'],
            'is_featured' => ['boolean'],
            'accent' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'image_path' => ['nullable', 'string', 'max:255', 'starts_with:storage/,images/', 'not_regex:/(\.\.|\\\\|:\/\/)/'],
            'provider_ids' => ['array'],
            'provider_ids.*' => ['integer', 'exists:providers,id'],
            'related_festival_ids' => ['nullable', 'array', 'max:12'],
            'related_festival_ids.*' => ['integer', 'distinct', 'exists:festivals,id'],
            'related_temple_ids' => ['nullable', 'array', 'max:12'],
            'related_temple_ids.*' => ['integer', 'distinct', 'exists:temples,id'],
            'related_article_ids' => ['nullable', 'array', 'max:12'],
            'related_article_ids.*' => ['integer', 'distinct', 'exists:articles,id'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:40', 'decimal:0,2'],
            'platform_fee_rupees' => ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'],
            'materials_fee_rupees' => ['nullable', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
            'intake_questions' => ['array', 'max:12'],
            'intake_questions.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'intake_questions.*.label' => ['required', 'string', 'max:160'],
            'intake_questions.*.label_te' => ['nullable', 'string', 'max:160'],
            'intake_questions.*.type' => ['required', Rule::in(self::QUESTION_TYPES)],
            'intake_questions.*.options' => ['array', 'max:12'],
            'intake_questions.*.options.*' => ['string', 'max:80'],
            'intake_questions.*.required' => ['boolean'],
            'intake_questions.*.help' => ['nullable', 'string', 'max:300'],
            'eligibility' => ['nullable', 'array'],
            'eligibility.min_participants' => ['nullable', 'integer', 'between:1,50'],
            'eligibility.max_participants' => ['nullable', 'integer', 'between:1,50', 'gte:eligibility.min_participants'],
            'eligibility.adults_only' => ['boolean'],
            'eligibility.notes' => ['nullable', 'string', 'max:500'],
            'translation_te' => ['nullable', 'array'],
            'translation_te.title' => ['nullable', 'string', 'max:160'],
            'translation_te.summary' => ['nullable', 'string', 'max:500'],
            'translation_te.description' => ['nullable', 'string', 'max:10000'],
            'translation_te.preparation' => ['array', 'max:30'],
            'translation_te.preparation.*' => ['string', 'max:300'],
        ];

        foreach (self::LISTS as $list) {
            $rules[$list] = ['array', 'max:30'];
            $rules[$list.'.*'] = ['string', 'max:300'];
        }

        return $rules;
    }

    /**
     * Custom attribute names for error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'price_rupees' => 'price',
            'service_category_id' => 'category',
            'policy_version_id' => 'cancellation policy',
            'image_path' => 'service image',
            'tax_percent' => 'tax rate',
            'platform_fee_rupees' => 'platform fee',
            'materials_fee_rupees' => 'materials fee',
            'intake_questions.*.key' => 'question key',
            'intake_questions.*.label' => 'question label',
            'intake_questions.*.type' => 'question type',
            'eligibility.min_participants' => 'minimum participants',
            'eligibility.max_participants' => 'maximum participants',
            'translation_te.title' => 'Telugu title',
            'translation_te.summary' => 'Telugu summary',
            'translation_te.description' => 'Telugu description',
        ];
    }

    /**
     * Select questions need at least two options.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('intake_questions', []) as $index => $question) {
                    if (($question['type'] ?? null) === 'select' && count($question['options'] ?? []) < 2) {
                        $validator->errors()->add("intake_questions.{$index}.options", 'Add at least two options for a choice question.');
                    }
                }
            },
        ];
    }

    /**
     * Validated intake questions in their stored shape.
     *
     * @return list<array{key: string, label: string, label_te: string|null, type: string, options: list<string>, required: bool, help: string|null}>
     */
    public function intakeQuestions(): array
    {
        return collect($this->validated('intake_questions', []))
            ->map(fn (array $question) => [
                'key' => $question['key'],
                'label' => trim($question['label']),
                'label_te' => filled($question['label_te'] ?? null) ? trim($question['label_te']) : null,
                'type' => $question['type'],
                'options' => $question['type'] === 'select' ? array_values($question['options'] ?? []) : [],
                'required' => (bool) ($question['required'] ?? false),
                'help' => filled($question['help'] ?? null) ? trim($question['help']) : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Validated eligibility, or null when nothing is set.
     *
     * @return array{min_participants: int|null, max_participants: int|null, adults_only: bool, notes: string|null}|null
     */
    public function eligibility(): ?array
    {
        $data = (array) $this->validated('eligibility', []);
        $eligibility = [
            'min_participants' => isset($data['min_participants']) ? (int) $data['min_participants'] : null,
            'max_participants' => isset($data['max_participants']) ? (int) $data['max_participants'] : null,
            'adults_only' => (bool) ($data['adults_only'] ?? false),
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ];

        return array_filter($eligibility) === [] ? null : $eligibility;
    }

    /**
     * A rupee field in paise, or null when blank.
     */
    public function rupeesToMinor(string $key): ?int
    {
        $value = $this->input($key);

        return $value === null || $value === '' ? null : (int) round(((float) $value) * 100);
    }

    /**
     * Custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image_path.starts_with' => 'Choose the service image from the media library.',
            'image_path.not_regex' => 'Choose the service image from the media library.',
        ];
    }

    /**
     * Price in minor units (paise), or null for quote-only services.
     */
    public function priceMinor(): ?int
    {
        if ($this->input('pricing_type') === PricingType::Quote->value || $this->input('price_rupees') === null || $this->input('price_rupees') === '') {
            return null;
        }

        return (int) round(((float) $this->input('price_rupees')) * 100);
    }
}
