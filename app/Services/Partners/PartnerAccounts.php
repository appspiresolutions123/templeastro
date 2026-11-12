<?php

namespace App\Services\Partners;

use App\Enums\DeliveryMode;
use App\Enums\ProviderType;
use App\Enums\VerificationStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Partner portal logins that admins issue to providers (pandits, astrologers, Vastu experts).
 * A login is a non-staff account linked one-to-one to a provider record; portal access can be
 * switched off without touching the provider's verification or publication state.
 */
class PartnerAccounts
{
    /**
     * Create a provider draft for a new partner. It still goes through verification → approval
     * → publish before it can be booked.
     */
    public function createProviderDraft(ProviderType $type, string $name, ?int $cityId, User $actor): Provider
    {
        $provider = new Provider([
            'type' => $type,
            'name' => $name,
            'slug' => $this->uniqueSlug($name),
            'city_id' => $cityId,
            'service_city_ids' => $cityId ? [$cityId] : [],
            'languages' => ['Telugu'],
            'specializations' => [],
            'traditions' => [],
            'credentials' => [],
            'delivery_modes' => match ($type) {
                ProviderType::Priest => [DeliveryMode::Home->value],
                ProviderType::Astrologer => [DeliveryMode::Online->value, DeliveryMode::Phone->value],
                ProviderType::VastuExpert => [DeliveryMode::Online->value, DeliveryMode::OnSite->value],
                ProviderType::TourOperator => [],
            },
            'timezone' => 'Asia/Kolkata',
        ]);
        $provider->verification_status = VerificationStatus::Draft;
        $provider->is_published = false;
        $provider->save();

        AuditEvent::record('provider.created', $provider, null, ['type' => $type->value, 'via' => 'add_partner'], $actor);

        return $provider;
    }

    /**
     * Create a portal login for a provider with a one-time temporary password. The partner must
     * choose their own password at first sign-in; a password reset link is also written to the log.
     *
     * @return array{user: User, password: string}
     */
    public function createLogin(Provider $provider, string $name, string $email, User $actor): array
    {
        $this->assertNoLogin($provider);
        $email = Str::lower(trim($email));

        if (User::query()->where('email', $email)->exists()) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'An account with this email already exists. Link it instead.');
        }

        $password = $this->temporaryPassword();

        $user = DB::transaction(function () use ($provider, $name, $email, $password, $actor): User {
            $user = new User(['name' => $name, 'email' => $email, 'password' => $password, 'preferred_locale' => 'en']);
            $user->forceFill(['is_staff' => false, 'status' => 'active', 'email_verified_at' => now(), 'must_change_password' => true])->save();

            // Assignment notices go to the private contact email; start it from the login email.
            $provider->forceFill([
                'user_id' => $user->id,
                'portal_enabled' => true,
                'contact_email' => $provider->contact_email ?: $email,
            ])->save();
            AuditEvent::record('partner.login_created', $provider, null, ['user_id' => $user->id, 'email' => $user->maskedEmail()], $actor);

            return $user;
        });

        $this->logResetLink($user, 'Partner portal login created');

        return ['user' => $user, 'password' => $password];
    }

    /**
     * Link an existing devotee (non-staff) account to the provider and enable portal access.
     */
    public function linkExisting(Provider $provider, string $email, User $actor, string $reason): User
    {
        $this->assertNoLogin($provider);
        $user = User::query()->where('email', Str::lower(trim($email)))->first();

        if ($user === null) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'No account uses this email. Create a new login instead.');
        }

        if ($user->is_staff) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Staff accounts cannot be partner logins. Use a separate email.');
        }

        if ($user->status !== 'active') {
            throw DomainRuleException::because('VALIDATION_FAILED', 'This account is not active.');
        }

        if (Provider::query()->where('user_id', $user->id)->whereKeyNot($provider->id)->exists()) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'This account already manages another provider.');
        }

        $provider->forceFill(['user_id' => $user->id, 'portal_enabled' => true])->save();
        AuditEvent::record('partner.login_linked', $provider, $reason, ['user_id' => $user->id, 'email' => $user->maskedEmail()], $actor);

        return $user;
    }

    /**
     * Switch portal access on or off. Disabling ends every session of the linked account.
     */
    public function setPortalAccess(Provider $provider, bool $enabled, User $actor, string $reason): int
    {
        if ($provider->user_id === null) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Create or link a login first.');
        }

        if ($provider->portal_enabled === $enabled) {
            throw DomainRuleException::because('INVALID_TRANSITION', $enabled ? 'Portal access is already enabled.' : 'Portal access is already disabled.');
        }

        $ended = DB::transaction(function () use ($provider, $enabled): int {
            $provider->forceFill(['portal_enabled' => $enabled])->save();

            return $enabled ? 0 : $this->endSessions((int) $provider->user_id);
        });

        AuditEvent::record($enabled ? 'partner.portal_enabled' : 'partner.portal_disabled', $provider, $reason, ['user_id' => $provider->user_id, 'sessions_ended' => $ended], $actor);

        return $ended;
    }

    /**
     * Replace the password with a new temporary one (shown once), sign the partner out and make
     * them choose their own password at the next sign-in.
     */
    public function regeneratePassword(Provider $provider, User $actor, string $reason): string
    {
        $user = $provider->user;

        if ($user === null) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'This provider has no portal login.');
        }

        if ($user->is_staff) {
            throw DomainRuleException::because('FORBIDDEN', 'Staff passwords are managed from their own security settings.');
        }

        $password = $this->temporaryPassword();

        $ended = DB::transaction(function () use ($user, $password): int {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'must_change_password' => true])->save();

            return $this->endSessions($user->id);
        });

        AuditEvent::record('partner.password_regenerated', $provider, $reason, ['user_id' => $user->id, 'sessions_ended' => $ended], $actor);
        $this->logResetLink($user, 'Partner portal temporary password regenerated');

        return $password;
    }

    /**
     * Admin projection of a provider's portal login.
     *
     * @return array{user: array{id: int, name: string, email: string, status: string, last_login_at: string|null, must_change_password: bool}|null, portal_enabled: bool, sessions: int}
     */
    public function summary(Provider $provider): array
    {
        $user = $provider->user;
        $table = (string) config('session.table', 'sessions');

        return [
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'must_change_password' => (bool) $user->must_change_password,
            ] : null,
            'portal_enabled' => (bool) $provider->portal_enabled,
            'sessions' => $user && Schema::hasTable($table) ? DB::table($table)->where('user_id', $user->id)->count() : 0,
        ];
    }

    /**
     * One login per provider.
     */
    private function assertNoLogin(Provider $provider): void
    {
        if ($provider->user_id !== null) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'This provider already has a portal login.');
        }
    }

    /**
     * Readable temporary password (no ambiguous symbols) for reading out over the phone.
     */
    private function temporaryPassword(): string
    {
        return Str::password(14, symbols: false);
    }

    /**
     * Write a password reset link to the log (the notification channel in local and demo).
     */
    private function logResetLink(User $user, string $message): void
    {
        $token = Password::broker()->createToken($user);

        Log::info($message, [
            'user_id' => $user->id,
            'url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
        ]);
    }

    /**
     * Delete stored sessions so the partner is signed out everywhere.
     */
    private function endSessions(int $userId): int
    {
        $table = (string) config('session.table', 'sessions');

        return Schema::hasTable($table) ? DB::table($table)->where('user_id', $userId)->delete() : 0;
    }

    /**
     * Provider slug unique across providers.
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'provider';
        $slug = $base;
        $i = 2;

        while (Provider::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
