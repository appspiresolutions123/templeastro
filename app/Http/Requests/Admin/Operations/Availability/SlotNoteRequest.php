<?php

namespace App\Http\Requests\Admin\Operations\Availability;

use App\Enums\Permission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Block or unblock note.
 */
class SlotNoteRequest extends FormRequest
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
            'note' => [$this->routeIs('admin.availability.block') ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }
}
