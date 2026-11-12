<?php

namespace App\Http\Requests\Admin\Operations\Reviews;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Provider reply relayed by an operator. An empty reply removes it.
 */
class ReplyToReviewRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission(Permission::ModerateReviews);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reply' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
