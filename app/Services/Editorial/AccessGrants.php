<?php

namespace App\Services\Editorial;

use App\Enums\Role;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\RoleGrant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Staff role grants with expiry, second approval for sensitive roles and immediate revocation (AD S19, AC 11).
 */
class AccessGrants
{
    /**
     * Request (or directly grant) a role.
     */
    public function grant(User $user, Role $role, User $grantor, string $reason, ?Carbon $expiresAt = null): RoleGrant
    {
        if ($user->is($grantor)) {
            throw DomainRuleException::because('SELF_APPROVAL', 'You cannot grant a role to yourself. Ask another administrator.');
        }

        if (! $user->is_staff || $user->status !== 'active') {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Roles can only be granted to active staff accounts.');
        }

        $duplicate = $user->roleGrants()->where('role', $role)
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($w) => $w->effective()))
            ->exists();

        if ($duplicate) {
            throw DomainRuleException::because('VALIDATION_FAILED', "{$user->name} already holds or has a pending request for {$role->label()}.");
        }

        $pending = $role->requiresSecondApproval();

        $grant = $user->roleGrants()->create([
            'role' => $role,
            'granted_by' => $grantor->id,
            'status' => $pending ? 'pending' : 'active',
            'approved_by' => $pending ? null : $grantor->id,
            'approved_at' => $pending ? null : now(),
            'reason' => $reason,
            'expires_at' => $expiresAt,
        ]);

        AuditEvent::record($pending ? 'access.requested' : 'access.granted', $user, $reason, [
            'grant_id' => $grant->id,
            'role' => $role->value,
            'expires_at' => $expiresAt?->toIso8601String(),
        ], $grantor);

        return $grant;
    }

    /**
     * Create a staff account for an invitee and log a password reset link.
     */
    public function invite(string $name, string $email, User $inviter): User
    {
        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            if (! $existing->is_staff) {
                throw DomainRuleException::because('VALIDATION_FAILED', 'This email belongs to a devotee account. Staff need a separate work email.');
            }

            return $existing;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => Str::password(40)]);
        $user->forceFill(['is_staff' => true, 'status' => 'active', 'email_verified_at' => now()])->save();

        $token = Password::broker()->createToken($user);
        Log::info('Staff invitation password reset link', [
            'user_id' => $user->id,
            'url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
        ]);

        AuditEvent::record('access.staff_invited', $user, null, ['email' => $user->maskedEmail()], $inviter);

        return $user;
    }

    /**
     * Second approval of a pending sensitive grant.
     */
    public function approve(RoleGrant $grant, User $approver): RoleGrant
    {
        if ($grant->status !== 'pending') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only pending grants can be approved.');
        }

        if ($grant->granted_by === $approver->id || $grant->user_id === $approver->id) {
            throw DomainRuleException::because('SELF_APPROVAL', 'A different authorized approver must approve this grant.');
        }

        if (in_array($grant->role, [Role::Admin, Role::SuperAdmin], true) && ! $approver->hasRole(Role::SuperAdmin)) {
            throw DomainRuleException::because('FORBIDDEN', 'Admin and super admin grants must be approved by a super admin.');
        }

        if ($grant->expires_at !== null && $grant->expires_at->isPast()) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'This request has already expired. Create a new request.');
        }

        $grant->update(['status' => 'active', 'approved_by' => $approver->id, 'approved_at' => now()]);
        AuditEvent::record('access.approved', $grant->user, $grant->reason, ['grant_id' => $grant->id, 'role' => $grant->role->value], $approver);

        return $grant;
    }

    /**
     * Decline a pending grant.
     */
    public function reject(RoleGrant $grant, User $approver, string $reason): RoleGrant
    {
        if ($grant->status !== 'pending') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only pending grants can be declined.');
        }

        $grant->update(['status' => 'rejected', 'revoked_at' => now(), 'revoked_by' => $approver->id]);
        AuditEvent::record('access.rejected', $grant->user, $reason, ['grant_id' => $grant->id, 'role' => $grant->role->value], $approver);

        return $grant;
    }

    /**
     * Revoke a grant immediately and end the user's sessions.
     */
    public function revoke(RoleGrant $grant, User $actor, string $reason): RoleGrant
    {
        if ($grant->user_id === $actor->id) {
            throw DomainRuleException::because('SELF_APPROVAL', 'You cannot revoke your own access. Ask another administrator.');
        }

        $this->ensureCanActOn($grant->user, $actor);

        if ($grant->revoked_at !== null || ! in_array($grant->status, ['active', 'pending'], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'This grant is no longer active.');
        }

        if ($grant->role === Role::SuperAdmin && $this->isEffective($grant) && $this->otherSuperAdmins($grant) === 0) {
            throw DomainRuleException::because('LAST_SUPER_ADMIN', 'This is the last active super admin. Approve another super admin before revoking.');
        }

        DB::transaction(function () use ($grant, $actor): void {
            $grant->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id]);
            $this->endSessions($grant->user_id);
        });

        AuditEvent::record('access.revoked', $grant->user, $reason, ['grant_id' => $grant->id, 'role' => $grant->role->value], $actor);

        return $grant;
    }

    /**
     * Staff holding Admin or Super admin can only be changed by a super admin.
     */
    public function ensureCanActOn(User $target, User $actor): void
    {
        if ($this->isHighPrivilege($target) && ! $actor->hasRole(Role::SuperAdmin)) {
            throw DomainRuleException::because('FORBIDDEN', 'Only a super admin can change access for an admin or super admin.');
        }
    }

    /**
     * Whether the user holds an effective Admin or Super admin grant (even while suspended).
     */
    public function isHighPrivilege(User $user): bool
    {
        $roles = collect(Role::cases())->filter(fn (Role $role) => $role->isHighPrivilege())->all();

        return $user->roleGrants()->effective()->whereIn('role', $roles)->exists();
    }

    /**
     * Super admin clears a staff member's two-factor setup and ends their sessions.
     * They must enrol again at their next sign-in.
     */
    public function resetTwoFactor(User $user, User $actor, string $reason): int
    {
        if (! $actor->hasRole(Role::SuperAdmin)) {
            throw DomainRuleException::because('FORBIDDEN', 'Only a super admin can reset two-factor authentication.');
        }

        if ($user->is($actor)) {
            throw DomainRuleException::because('SELF_APPROVAL', 'Reset your own two-factor setup from your security settings.');
        }

        if (! $user->is_staff) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Two-factor resets here are for staff accounts only.');
        }

        $ended = DB::transaction(function () use ($user): int {
            $this->clearTwoFactor($user);

            return $this->endSessions($user->id);
        });

        AuditEvent::record('access.two_factor_reset', $user, $reason, ['sessions_ended' => $ended], $actor);

        return $ended;
    }

    /**
     * Break-glass recovery run from the console (never from the web UI). Reactivates the
     * staff account, ends its sessions, issues a password reset link and optionally clears
     * two-factor or grants super admin without a second approver. Always audited; audit
     * records are never removed.
     *
     * @return array{reactivated: bool, reset_mfa: bool, granted_super_admin: bool, sessions_ended: int}
     */
    public function emergencyRecover(User $user, string $reason, bool $resetMfa = false, bool $grantSuperAdmin = false): array
    {
        if (! $user->is_staff) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Emergency recovery is only available for staff accounts.');
        }

        $result = DB::transaction(function () use ($user, $reason, $resetMfa, $grantSuperAdmin): array {
            $reactivated = $user->status === 'suspended';

            if ($reactivated) {
                $user->forceFill(['status' => 'active'])->save();
            }

            if ($resetMfa) {
                $this->clearTwoFactor($user);
            }

            $granted = false;

            if ($grantSuperAdmin && ! $user->hasRole(Role::SuperAdmin)) {
                $user->roleGrants()->where('role', Role::SuperAdmin)->where('status', 'pending')
                    ->update(['status' => 'rejected', 'revoked_at' => now()]);
                $user->roleGrants()->create([
                    'role' => Role::SuperAdmin,
                    'status' => 'active',
                    'approved_at' => now(),
                    'reason' => 'Emergency recovery: '.$reason,
                ]);
                $user->flushPermissionCache();
                $granted = true;
            }

            return [
                'reactivated' => $reactivated,
                'reset_mfa' => $resetMfa,
                'granted_super_admin' => $granted,
                'sessions_ended' => $this->endSessions($user->id),
            ];
        });

        $token = Password::broker()->createToken($user);
        Log::warning('Emergency access recovery password reset link', [
            'user_id' => $user->id,
            'url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
        ]);

        AuditEvent::record('access.emergency_recovery', $user, $reason, $result + ['channel' => 'console'], null);

        return $result;
    }

    /**
     * Display state of a grant.
     */
    public function state(RoleGrant $grant): string
    {
        return match (true) {
            $grant->status === 'rejected' => 'rejected',
            $grant->revoked_at !== null || $grant->status === 'revoked' => 'revoked',
            $grant->status === 'pending' => 'pending',
            $grant->expires_at !== null && $grant->expires_at->isPast() => 'expired',
            default => 'active',
        };
    }

    /**
     * Whether a grant is currently in force.
     */
    private function isEffective(RoleGrant $grant): bool
    {
        return $this->state($grant) === 'active';
    }

    /**
     * Other active super admins on active staff accounts.
     */
    private function otherSuperAdmins(RoleGrant $grant): int
    {
        return RoleGrant::query()->effective()->where('role', Role::SuperAdmin)->whereKeyNot($grant->id)
            ->whereHas('user', fn ($q) => $q->where('is_staff', true)->where('status', 'active'))
            ->distinct()->count('user_id');
    }

    /**
     * Delete stored sessions so a revoked user is signed out everywhere.
     */
    private function endSessions(int $userId): int
    {
        $table = (string) config('session.table', 'sessions');

        if (Schema::hasTable($table)) {
            return DB::table($table)->where('user_id', $userId)->delete();
        }

        return 0;
    }

    /**
     * Remove the stored two-factor secret, recovery codes and confirmation.
     */
    private function clearTwoFactor(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }
}
