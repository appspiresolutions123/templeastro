<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ForcedPasswordChangeRequest;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Forced password change after signing in with an admin-issued temporary password. Staff see
 * the console layout; partners see a neutral, bilingual (English and Telugu) screen.
 */
class PasswordChangeController extends Controller
{
    /**
     * Show the change-password screen, or send people without the flag to their area.
     */
    public function edit(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->must_change_password) {
            return redirect($this->home($user));
        }

        if (! $user->is_staff) {
            app()->setLocale($user->preferred_locale ?: 'en');
        }

        return Inertia::render($user->is_staff ? 'admin/ChangePassword' : 'auth/ChangePassword', [
            'email' => $user->email,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Save the new password, end every other session and record it in the audit log.
     */
    public function update(ForcedPasswordChangeRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $ended = DB::transaction(function () use ($user, $request): int {
            $user->forceFill([
                'password' => $request->validated('password'),
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();

            $table = (string) config('session.table', 'sessions');

            return Schema::hasTable($table)
                ? DB::table($table)->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete()
                : 0;
        });

        $request->session()->regenerate();

        AuditEvent::record($user->is_staff ? 'staff.password_changed' : 'partner.password_changed', $user, null, [
            'forced' => true,
            'other_sessions_ended' => $ended,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $user->is_staff
            ? 'Password changed. Welcome to the console.'
            : __('Password changed. Welcome to your partner portal.')]);

        return redirect($this->home($user));
    }

    /**
     * Landing page for the person's area.
     */
    private function home(User $user): string
    {
        if ($user->is_staff) {
            return route('admin.dashboard');
        }

        if ($user->isPartner()) {
            return route('partner.dashboard');
        }

        $locale = $user->preferred_locale;
        $locale = array_key_exists($locale, config('temple.locales'))
            ? $locale
            : config('temple.default_locale');

        return route('account.dashboard', ['locale' => $locale]);
    }
}
