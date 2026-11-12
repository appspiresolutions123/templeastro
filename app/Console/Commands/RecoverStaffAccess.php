<?php

namespace App\Console\Commands;

use App\Exceptions\DomainRuleException;
use App\Models\User;
use App\Services\Editorial\AccessGrants;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('access:recover {email : Work email of the staff account to recover}
    {--reset-mfa : Clear the two-factor secret so the user enrols again}
    {--grant-super-admin : Grant super admin immediately, without a second approver}
    {--reason= : Why emergency recovery is needed (recorded in the audit log)}')]
#[Description('Break-glass recovery of a locked-out staff account (AD S19). Audited; never removes audit records.')]
class RecoverStaffAccess extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AccessGrants $grants): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null || ! $user->is_staff) {
            $this->error('No staff account uses that email address.');

            return self::FAILURE;
        }

        $reason = trim((string) ($this->option('reason') ?: $this->ask('Reason for emergency recovery (recorded in the audit log)')));

        if (mb_strlen($reason) < 10) {
            $this->error('A reason of at least 10 characters is required.');

            return self::FAILURE;
        }

        $this->warn("Emergency recovery for {$user->name} <{$user->email}>:");
        $this->line('  • reactivate the account if suspended, end all sessions and issue a password reset link');

        if ($this->option('reset-mfa')) {
            $this->line('  • clear two-factor authentication');
        }

        if ($this->option('grant-super-admin')) {
            $this->line('  • grant super admin without a second approver');
        }

        $confirmation = (string) $this->ask('Type the account email to confirm');

        if (mb_strtolower(trim($confirmation)) !== mb_strtolower($user->email)) {
            $this->error('Confirmation did not match. Nothing was changed.');

            return self::FAILURE;
        }

        try {
            $result = $grants->emergencyRecover($user, $reason, (bool) $this->option('reset-mfa'), (bool) $this->option('grant-super-admin'));
        } catch (DomainRuleException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Recovery complete. The password reset link has been written to the application log.');
        $this->table(['Step', 'Result'], [
            ['Reactivated', $result['reactivated'] ? 'yes' : 'no (already active)'],
            ['Two-factor cleared', $result['reset_mfa'] ? 'yes' : 'no'],
            ['Super admin granted', $result['granted_super_admin'] ? 'yes' : 'no'],
            ['Sessions ended', (string) $result['sessions_ended']],
        ]);

        return self::SUCCESS;
    }
}
