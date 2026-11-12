<?php

namespace App\Http\Requests\Admin\Editorial;

use App\Models\HelpArticle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Structured draft fields per content type. English saves every field; Telugu only the translatable ones.
 */
class SaveContentDraftRequest extends FormRequest
{
    /**
     * Block types the article body editor supports.
     */
    public const BLOCK_TYPES = ['heading', 'paragraph', 'verse', 'list', 'quote', 'note'];

    /**
     * Support actions offered on help articles.
     */
    public const SUPPORT_ACTIONS = ['contact_support', 'open_case', 'view_bookings', 'browse_services'];

    /**
     * Image fields hold a public-relative path from the media library (rendered with asset()).
     */
    public const IMAGE_PATH_RULES = ['nullable', 'string', 'max:255', 'starts_with:storage/,images/', 'not_regex:/\.\./'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $english = $this->input('locale', 'en') === 'en';
        $required = $english ? 'required' : 'nullable';

        $rules = [
            'locale' => ['required', Rule::in(array_keys(config('temple.locales')))],
            'change_summary' => ['nullable', 'string', 'max:500'],
            'data' => ['required', 'array'],
        ];

        $typeRules = match ($this->route('type')) {
            'temple' => [
                'data.name' => [$required, 'string', 'max:255'],
                'data.introduction' => ['nullable', 'string', 'max:5000'],
                'data.etiquette' => ['nullable', 'string', 'max:5000'],
                'data.accessibility_info' => ['nullable', 'string', 'max:5000'],
                'data.opening_notes' => ['nullable', 'string', 'max:5000'],
            ] + ($english ? [
                'data.local_name' => ['nullable', 'string', 'max:255'],
                'data.aliases' => ['nullable', 'array', 'max:20'],
                'data.aliases.*' => ['string', 'max:120'],
                'data.deity' => ['required', 'string', 'max:255'],
                'data.tradition' => ['nullable', 'string', 'max:120'],
                'data.category' => ['nullable', 'string', 'max:120'],
                'data.city_id' => ['required', 'integer', 'exists:cities,id'],
                'data.address' => ['nullable', 'string', 'max:255'],
                'data.contact_phone' => ['nullable', 'string', 'max:48'],
                'data.official_url' => ['nullable', 'url:https,http', 'max:255'],
                'data.official_url_verified' => ['boolean'],
                'data.sources' => ['nullable', 'array', 'max:20'],
                'data.sources.*.label' => ['required', 'string', 'max:160'],
                'data.sources.*.url' => ['required', 'url:https,http', 'max:500'],
                'data.sources.*.checked_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'data.image_path' => self::IMAGE_PATH_RULES,
            ] : []),
            'festival' => [
                'data.name' => [$required, 'string', 'max:255'],
                'data.summary' => ['nullable', 'string', 'max:500'],
                'data.significance' => ['nullable', 'string', 'max:5000'],
            ] + ($english ? [
                'data.deity' => ['nullable', 'string', 'max:255'],
                'data.observances' => ['nullable', 'array', 'max:20'],
                'data.observances.*' => ['string', 'max:500'],
                'data.image_path' => self::IMAGE_PATH_RULES,
            ] : []),
            'article' => [
                'data.title' => [$required, 'string', 'max:255'],
                'data.summary' => ['nullable', 'string', 'max:500'],
                'data.body' => ['nullable', 'array', 'max:200'],
                'data.body.*.type' => ['required', Rule::in(self::BLOCK_TYPES)],
                'data.body.*.text' => ['nullable', 'string', 'max:10000'],
                'data.body.*.level' => ['nullable', 'integer', Rule::in([2, 3])],
                'data.body.*.items' => ['nullable', 'array', 'max:50'],
                'data.body.*.items.*' => ['nullable', 'string', 'max:1000'],
                'data.body.*.original' => ['nullable', 'string', 'max:5000'],
                'data.body.*.script_lang' => ['nullable', 'string', 'max:12', 'regex:/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/'],
                'data.body.*.transliteration' => ['nullable', 'string', 'max:5000'],
                'data.body.*.meaning' => ['nullable', 'string', 'max:5000'],
                'data.body.*.cite' => ['nullable', 'string', 'max:255'],
            ] + ($english ? [
                'data.library_category_id' => ['required', 'integer', 'exists:library_categories,id'],
                'data.type' => ['required', Rule::in(['article', 'verse'])],
                'data.content_nature' => ['required', Rule::in(['quotation', 'translation', 'editorial'])],
                'data.tradition' => ['nullable', 'string', 'max:120'],
                'data.author_name' => ['nullable', 'string', 'max:160'],
                'data.tags' => ['nullable', 'array', 'max:12'],
                'data.tags.*' => ['string', 'max:40'],
                'data.reading_minutes' => ['required', 'integer', 'min:1', 'max:120'],
                'data.references' => ['nullable', 'array', 'max:30'],
                'data.references.*.label' => ['required', 'string', 'max:255'],
                'data.references.*.url' => ['nullable', 'url:https,http', 'max:500'],
                'data.references.*.note' => ['nullable', 'string', 'max:500'],
                'data.rights' => ['nullable', 'array'],
                'data.rights.holder' => ['nullable', 'string', 'max:160'],
                'data.rights.license' => ['nullable', 'string', 'max:160'],
                'data.rights.attribution' => ['nullable', 'string', 'max:500'],
                'data.image_path' => self::IMAGE_PATH_RULES,
            ] : []),
            'help' => [
                'data.title' => [$required, 'string', 'max:255'],
                'data.summary' => ['nullable', 'string', 'max:500'],
                'data.body' => ['nullable', 'string', 'max:50000'],
            ] + ($english ? [
                'data.category' => ['required', Rule::in(array_keys(HelpArticle::CATEGORIES))],
                'data.support_action' => ['nullable', Rule::in(self::SUPPORT_ACTIONS)],
            ] : []),
            'page' => [
                'data.title' => [$required, 'string', 'max:255'],
                'data.summary' => ['nullable', 'string', 'max:500'],
                'data.body' => ['nullable', 'string', 'max:100000'],
                'data.seo_description' => ['nullable', 'string', 'max:255'],
            ] + ($english ? [
                'data.image_path' => self::IMAGE_PATH_RULES,
            ] : []),
            'policy' => [
                'data.title' => [$required, 'string', 'max:255'],
                'data.summary' => ['nullable', 'string', 'max:2000'],
                'data.body' => ['nullable', 'string', 'max:100000'],
            ] + ($english ? [
                'data.rules' => ['nullable', 'array'],
                'data.rules.tiers' => ['nullable', 'array', 'max:10'],
                'data.rules.tiers.*.hours_before' => ['required', 'integer', 'min:0', 'max:2160', 'distinct'],
                'data.rules.tiers.*.refund_percent' => ['required', 'integer', 'min:0', 'max:100'],
            ] : []),
            default => [],
        };

        return $rules + $typeRules + ($english ? $this->relatedRules() : []);
    }

    /**
     * Curated cross-links: ids of other public records (ecosystem "Related" sections).
     *
     * @return array<string, array<mixed>>
     */
    private function relatedRules(): array
    {
        $tables = ['related_temple_ids' => 'temples', 'related_festival_ids' => 'festivals', 'related_service_ids' => 'services', 'related_article_ids' => 'articles'];
        $own = match ($this->route('type')) {
            'temple' => 'related_temple_ids',
            'festival' => 'related_festival_ids',
            'article' => 'related_article_ids',
            default => null,
        };

        if ($own === null) {
            return [];
        }

        $rules = [];

        foreach (array_diff_key($tables, [$own => true]) as $field => $table) {
            $rules['data.'.$field] = ['nullable', 'array', 'max:12'];
            $rules['data.'.$field.'.*'] = ['integer', 'distinct', Rule::exists($table, 'id')];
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
            'data.name' => 'name',
            'data.title' => 'title',
            'data.deity' => 'deity',
            'data.city_id' => 'city',
            'data.official_url' => 'official URL',
            'data.sources.*.label' => 'source label',
            'data.sources.*.url' => 'source URL',
            'data.sources.*.checked_at' => 'source checked date',
            'data.references.*.label' => 'reference label',
            'data.references.*.url' => 'reference URL',
            'data.rules.tiers.*.hours_before' => 'hours before',
            'data.rules.tiers.*.refund_percent' => 'refund percent',
            'data.reading_minutes' => 'reading minutes',
            'data.library_category_id' => 'category',
            'data.content_nature' => 'content nature',
            'data.image_path' => 'image',
            'data.seo_description' => 'SEO description',
        ];
    }

    /**
     * Validated draft data, normalised for storage.
     *
     * @return array<string, mixed>
     */
    public function draftData(): array
    {
        $data = $this->validated('data');

        if ($this->route('type') === 'policy' && isset($data['rules']['tiers'])) {
            $data['rules']['tiers'] = collect($data['rules']['tiers'])
                ->map(fn (array $tier) => ['hours_before' => (int) $tier['hours_before'], 'refund_percent' => (int) $tier['refund_percent']])
                ->sortByDesc('hours_before')->values()->all();
        }

        foreach (['related_temple_ids', 'related_festival_ids', 'related_service_ids', 'related_article_ids'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = array_values(array_map('intval', $data[$field] ?? [])) ?: null;
            }
        }

        if (isset($data['body']) && is_array($data['body'])) {
            $data['body'] = collect($data['body'])->map(fn (array $block) => array_filter($block, fn ($v) => $v !== null && $v !== ''))->values()->all();
        }

        return $data;
    }
}
