<?php

namespace App\Http\Requests\Admin\Operations\Reviews;

use App\Enums\Permission;
use App\Services\Reviews\ReviewService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Bulk approve, reject or hide. Approval needs every guideline confirmed for the whole selection;
 * reject and hide need one reason that is recorded on every review.
 */
class BulkModerateReviewsRequest extends FormRequest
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
        $approving = $this->input('action') === 'approve';

        $rules = [
            'action' => ['required', 'in:approve,reject,hide'],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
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
            'ids.required' => 'Select at least one review.',
            'ids.max' => 'Select at most 100 reviews at a time.',
            'guidelines.required' => 'Confirm every moderation guideline for the selected reviews before approving.',
            'guidelines.*.accepted' => 'Confirm every moderation guideline for the selected reviews before approving.',
            'reason.required' => 'Give a reason for this decision.',
        ];
    }
}
