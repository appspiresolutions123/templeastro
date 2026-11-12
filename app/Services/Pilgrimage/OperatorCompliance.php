<?php

namespace App\Services\Pilgrimage;

use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Provider;
use App\Models\TourOperatorProfile;
use App\Models\User;

/**
 * Tour operator compliance: licence or registration number, tax registration and an
 * insurance or permit note. Operators (or admins) record them; an admin verifies them.
 * Changing a recorded detail clears the verification, which hides the operator's packages
 * until an admin verifies again.
 */
class OperatorCompliance
{
    /**
     * The operator's compliance record (created empty when missing).
     */
    public function profile(Provider $operator): TourOperatorProfile
    {
        $this->ensureOperator($operator);

        return $operator->operatorProfile()->firstOrCreate([]);
    }

    /**
     * Record compliance details.
     *
     * @param  array{licence_number?: string|null, tax_registration?: string|null, insurance_note?: string|null}  $data
     */
    public function update(Provider $operator, array $data, User $actor): TourOperatorProfile
    {
        $profile = $this->profile($operator);
        $profile->fill(array_intersect_key($data, array_flip(TourOperatorProfile::VERIFIED_FIELDS)));
        $changed = $profile->isDirty(TourOperatorProfile::VERIFIED_FIELDS);

        if ($changed && $profile->verified_at !== null) {
            $profile->verified_at = null;
            $profile->verified_by = null;
            $profile->verification_note = 'Details changed after verification; needs a fresh check.';
        }

        $profile->save();

        if ($changed) {
            AuditEvent::record('pilgrimage.operator_compliance_updated', $operator, null, ['fields' => array_keys($profile->getChanges())], $actor);
        }

        return $profile;
    }

    /**
     * Admin verifies the recorded details.
     */
    public function verify(Provider $operator, User $admin, ?string $note = null): TourOperatorProfile
    {
        $profile = $this->profile($operator);

        if (! $profile->isComplete()) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Record the licence, tax registration and insurance note before verifying.');
        }

        if ($operator->user_id !== null && $operator->user_id === $admin->id) {
            throw DomainRuleException::because('SELF_APPROVAL', 'You cannot verify your own operator record.');
        }

        $profile->forceFill(['verified_at' => now(), 'verified_by' => $admin->id, 'verification_note' => $note])->save();
        AuditEvent::record('pilgrimage.operator_verified', $operator, $note, [], $admin);

        return $profile;
    }

    /**
     * Admin withdraws the verification (packages stop showing).
     */
    public function revoke(Provider $operator, User $admin, string $reason): TourOperatorProfile
    {
        $profile = $this->profile($operator);
        $profile->forceFill(['verified_at' => null, 'verified_by' => null, 'verification_note' => $reason])->save();
        AuditEvent::record('pilgrimage.operator_verification_revoked', $operator, $reason, [], $admin);

        return $profile;
    }

    /**
     * Only tour operators have compliance records.
     */
    private function ensureOperator(Provider $operator): void
    {
        if (! $operator->type->isTourOperator()) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Only tour operators have licence and insurance records.');
        }
    }
}
