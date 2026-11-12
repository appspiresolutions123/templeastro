<?php

namespace App\Http\Requests\Admin\Operations\Availability;

use App\Enums\DeliveryMode;
use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A recurring weekly pattern: days of week × start times × weeks.
 */
class StoreRecurringSlotsRequest extends FormRequest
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
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'weeks' => ['required', 'integer', 'between:1,8'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'times' => ['required', 'array', 'min:1', 'max:12'],
            'times.*' => ['required', 'date_format:H:i', 'distinct'],
            'duration_minutes' => ['required', 'integer', 'between:15,600'],
            'capacity' => ['required', 'integer', 'between:1,20'],
            'buffer_minutes' => ['required', 'integer', 'between:0,240'],
            'mode' => ['nullable', Rule::enum(DeliveryMode::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
