<?php

namespace App\Http\Requests\Admin\Operations\Categories;

use App\Enums\Permission;
use App\Models\LibraryCategory;
use App\Support\CategoryIcons;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Create or edit a Dharma Library category. Changes need content review rights.
 */
class LibraryCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ReviewContent) ?? false;
    }

    /**
     * Normalise the slug before validation.
     */
    protected function prepareForValidation(): void
    {
        $slug = trim((string) $this->input('slug'));

        $this->merge([
            'slug' => Str::slug($slug !== '' ? $slug : (string) $this->input('name')),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $category = $this->route('libraryCategory');

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'max:120', 'alpha_dash',
                Rule::unique('library_categories', 'slug')->ignore($category instanceof LibraryCategory ? $category->id : null),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon' => ['nullable', 'string', Rule::in(CategoryIcons::names())],
            'accent' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sort' => ['nullable', 'integer', 'between:0,999'],
            'name_te' => ['nullable', 'string', 'max:120'],
            'description_te' => ['nullable', 'string', 'max:1000'],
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
            'slug' => 'URL slug',
            'accent' => 'accent colour',
            'name_te' => 'Telugu name',
            'description_te' => 'Telugu description',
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
            'slug.unique' => 'Another library category already uses this URL slug.',
            'accent.regex' => 'Use a hex colour such as #3D6DFF.',
        ];
    }
}
