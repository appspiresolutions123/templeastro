<?php

namespace App\Http\Requests\Admin\Editorial;

use App\Models\HelpArticle;
use App\Models\PolicyVersion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Minimal base fields to create a draft record before the full editor opens.
 */
class StoreContentRequest extends FormRequest
{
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
        return match ($this->route('type')) {
            'temple' => [
                'title' => ['required', 'string', 'max:255'],
                'deity' => ['required', 'string', 'max:255'],
                'city_id' => ['required', 'integer', 'exists:cities,id'],
            ],
            'article' => [
                'title' => ['required', 'string', 'max:255'],
                'library_category_id' => ['required', 'integer', 'exists:library_categories,id'],
                'article_type' => ['nullable', Rule::in(['article', 'verse'])],
            ],
            'help' => [
                'title' => ['required', 'string', 'max:255'],
                'category' => ['required', Rule::in(array_keys(HelpArticle::CATEGORIES))],
            ],
            'page' => [
                'title' => ['required', 'string', 'max:255'],
                'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('pages', 'slug')],
            ],
            'policy' => [
                'slug' => ['required', Rule::in(PolicyVersion::SLUGS)],
            ],
            default => [
                'title' => ['required', 'string', 'max:255'],
            ],
        };
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Use lowercase letters, numbers and single hyphens, for example "community-guidelines".',
            'slug.unique' => 'Another page already uses this address.',
        ];
    }
}
