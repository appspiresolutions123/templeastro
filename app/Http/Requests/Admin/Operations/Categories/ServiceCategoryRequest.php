<?php

namespace App\Http\Requests\Admin\Operations\Categories;

use App\Enums\Permission;
use App\Enums\ServiceDomain;
use App\Models\ServiceCategory;
use App\Support\CategoryIcons;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Create or edit a service category. The domain is fixed once the category exists so linked
 * services never end up in a category from another domain.
 */
class ServiceCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ManageServices) ?? false;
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
        $category = $this->category();
        $domain = $category?->domain->value ?? $this->input('domain');

        return [
            'domain' => [Rule::requiredIf($category === null), 'nullable', Rule::in(array_map(fn (ServiceDomain $domain) => $domain->value, ServiceDomain::catalog()))],
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'max:120', 'alpha_dash',
                Rule::unique('service_categories', 'slug')->where('domain', $domain)->ignore($category?->id),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon' => ['nullable', 'string', Rule::in(CategoryIcons::names())],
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
            'slug.unique' => 'Another category in this domain already uses this URL slug.',
        ];
    }

    /**
     * Category being edited, when any.
     */
    public function category(): ?ServiceCategory
    {
        $category = $this->route('serviceCategory');

        return $category instanceof ServiceCategory ? $category : null;
    }
}
