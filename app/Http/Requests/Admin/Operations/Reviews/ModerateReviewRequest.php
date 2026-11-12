<?php

namespace App\Http\Requests\Admin\Operations\Reviews;

use App\Enums\Permission;
use App\Services\Reviews\ReviewService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Approve, reject or hide a review. Approval needs every guideline confirmed; reject and hide need a reason.
 */
class ModerateReviewRequest extends FormRequest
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
        $approving = $this->route()?->getName() === 'admin.reviews-moderation.approve';

        $rules = [
            'reason' => [$approving ? 'nullable' : 'required', 'string', 'min:3', 'max:500'],
        ];

        if ($approving) {
            $rules['guidelines'] = ['required', 'array'];

            foreach (array_keys(ReviewService::GUIDELINES) as $key) {
                $rules['guidelines.'.$key] = ['accepted'];
            }
        }

        return $rules;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'guidelines.required' => 'Confirm every moderation guideline before approving.',
            'guidelines.*.accepted' => 'Confirm every moderation guideline before approving.',
            'reason.required' => 'Give a reason for this decision.',
        ];
    }
}
