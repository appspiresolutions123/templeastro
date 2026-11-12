<?php

namespace App\Http\Requests\Admin\Operations\Availability;

use App\Enums\DeliveryMode;
use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit an unreserved slot with an optimistic version check.
 */
class UpdateSlotRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ManageAvailability) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['required', 'integer', 'between:15,600'],
            'capacity' => ['required', 'integer', 'between:1,20'],
            'buffer_minutes' => ['required', 'integer', 'between:0,240'],
            'mode' => ['nullable', Rule::enum(DeliveryMode::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
