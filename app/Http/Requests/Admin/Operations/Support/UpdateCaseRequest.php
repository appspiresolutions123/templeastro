<?php

namespace App\Http\Requests\Admin\Operations\Support;

use App\Enums\CaseStatus;
use App\Enums\Permission;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Triage changes: assignee, priority, status, due date and linked booking.
 */
class UpdateCaseRequest extends FormRequest
{
    /**
     * Route middleware performs the permission check.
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
        return [
            'assignee_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_staff', true)],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'status' => ['required', Rule::enum(CaseStatus::class)],
            'due_at' => ['nullable', 'date'],
            'booking_reference' => ['nullable', 'string', 'max:16', Rule::exists('bookings', 'reference')],
        ];
    }

    /**
     * The assignee must be able to work support cases.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $assignee = $this->filled('assignee_id') ? User::find($this->integer('assignee_id')) : null;

                if ($assignee && ! $assignee->hasPermission(Permission::ManageSupport)) {
                    $validator->errors()->add('assignee_id', __('This staff member cannot work support cases.'));
                }
            },
        ];
    }

    /**
     * Normalise the booking reference.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('booking_reference')) {
            $this->merge(['booking_reference' => strtoupper(trim((string) $this->input('booking_reference')))]);
        }
    }

    /**
     * Custom messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['booking_reference.exists' => __('No booking has that reference.')];
    }
}
