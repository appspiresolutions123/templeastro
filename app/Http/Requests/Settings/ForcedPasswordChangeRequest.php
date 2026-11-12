<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

/**
 * First sign-in password change for accounts issued a temporary password. The person has just
 * signed in with the temporary password, so only the new password (twice) is asked for.
 */
class ForcedPasswordChangeRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Only accounts that still carry the flag may use this form.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->must_change_password;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => [
                ...$this->passwordRules(),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $current = $this->user()?->password;

                    if (is_string($value) && $current !== null && Hash::check($value, $current)) {
                        $message = 'Choose a new password, not the temporary one.';

                        // Partners see the screen in English and Telugu, so the error is bilingual too.
                        $fail($this->user()?->is_staff ? $message : $message.' · '.__($message, [], 'te'));
                    }
                },
            ],
        ];
    }
}
