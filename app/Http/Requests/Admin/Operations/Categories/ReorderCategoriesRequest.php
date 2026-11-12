<?php

namespace App\Http\Requests\Admin\Operations\Categories;

use App\Enums\Permission;
use App\Enums\ServiceDomain;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * New display order for service categories (within one domain) or library categories.
 */
class ReorderCategoriesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission($this->forServices() ? Permission::ManageServices : Permission::ReviewContent) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->forServices()) {
            return [
                'domain' => ['required', Rule::enum(ServiceDomain::class)],
                'ids' => ['required', 'array', 'min:1', 'max:200'],
                'ids.*' => ['integer', 'distinct', Rule::exists('service_categories', 'id')->where('domain', $this->input('domain'))],
            ];
        }

        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct', 'exists:library_categories,id'],
        ];
    }

    /**
     * Whether this reorders service categories (otherwise library categories).
     */
    public function forServices(): bool
    {
        return $this->routeIs('admin.categories.services.*');
    }
}
