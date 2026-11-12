<?php

namespace App\Http\Requests\Admin\Operations\Support;

use App\Enums\CaseCategory;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Staff-opened case for a devotee who phoned, emailed or walked in.
 */
class StoreCaseRequest extends FormRequest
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
            'lookup' => ['nullable', 'string', 'max:255'],
            'category' => ['required', Rule::enum(CaseCategory::class)],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'source' => ['required', Rule::in(['phone', 'email', 'whatsapp', 'staff'])],
            'subject' => ['required', 'string', 'min:4', 'max:160'],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
        ];
    }

    /**
     * The lookup must match a devotee email or a booking reference exactly.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('lookup') && $this->requester() === null && $this->booking() === null) {
                    $validator->errors()->add('lookup', __('No account or booking matches that email or reference.'));
                }
            },
        ];
    }

    /**
     * Booking resolved from a TA- reference.
     */
    public function booking(): ?Booking
    {
        $lookup = strtoupper(trim((string) $this->input('lookup')));

        return str_starts_with($lookup, 'TA-') ? Booking::query()->where('reference', $lookup)->first() : null;
    }

    /**
     * Account resolved from an exact email (or the booking's owner).
     */
    public function requester(): ?User
    {
        $lookup = mb_strtolower(trim((string) $this->input('lookup')));

        if (str_contains($lookup, '@')) {
            return User::query()->whereRaw('lower(email) = ?', [$lookup])->where('is_staff', false)->first();
        }

        return $this->booking()?->user;
    }
}
