<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\VerificationStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Providers\ApproveProviderRequest;
use App\Http\Requests\Admin\Operations\Providers\ProviderReasonRequest;
use App\Models\AuditEvent;
use App\Models\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Provider onboarding lifecycle (REQ AD01): draft → in review → approved → published; suspend / reinstate.
 */
class ProviderLifecycleController extends Controller
{
    use FlashesToasts;

    /**
     * Submit a draft (or expired) record for verification once evidence and consent are collected.
     */
    public function submit(Request $request, Provider $provider): RedirectResponse
    {
        if (! in_array($provider->verification_status, [VerificationStatus::Draft, VerificationStatus::Expired], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only draft or expired provider records can be submitted for verification.');
        }

        if ($provider->consent_recorded_at === null || blank($provider->evidence_notes)) {
            throw DomainRuleException::because('EVIDENCE_REQUIRED', 'Record the provider’s data-sharing consent and evidence notes before submitting for verification.');
        }

        $provider->update([
            'verification_status' => VerificationStatus::InReview,
            'submitted_by' => $request->user()->id,
            'submitted_at' => now(),
        ]);
        AuditEvent::record('provider.submitted', $provider, null, [], $request->user());

        return $this->backWithToast('Submitted for verification. An authorized reviewer must check the evidence and scope.');
    }

    /**
     * Approve verification with method, scope and expiry (requires providers.approve).
     * The person who submitted the record can never approve it (maker/checker, REQ AD01).
     */
    public function approve(ApproveProviderRequest $request, Provider $provider): RedirectResponse
    {
        if (! in_array($provider->verification_status, [VerificationStatus::InReview, VerificationStatus::Expired], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only records in review (or with expired evidence) can be approved.');
        }

        if (self::submitterId($provider) === $request->user()->id) {
            throw DomainRuleException::because('SELF_APPROVAL', 'You submitted this provider for verification, so another authorized reviewer must approve it.');
        }

        $provider->update([
            'verification_status' => VerificationStatus::Approved,
            'verification_method' => $request->validated('verification_method'),
            'verification_scope' => $request->validated('verification_scope'),
            'verification_expires_at' => Carbon::parse($request->validated('verification_expires_at'))->endOfDay(),
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        AuditEvent::record('provider.approved', $provider, $request->validated('note'), [
            'method' => $provider->verification_method,
            'expires_at' => $provider->verification_expires_at?->toDateString(),
        ], $request->user());

        return $this->backWithToast('Verification approved. Publish the profile when it is ready for new assignments.');
    }

    /**
     * Publish an approved, unexpired provider.
     */
    public function publish(Request $request, Provider $provider): RedirectResponse
    {
        if ($provider->verification_status !== VerificationStatus::Approved) {
            throw DomainRuleException::because('NOT_VERIFIED', 'Only approved providers can be published.');
        }

        if ($provider->verification_expires_at !== null && $provider->verification_expires_at->isPast()) {
            $provider->update(['verification_status' => VerificationStatus::Expired, 'is_published' => false]);
            AuditEvent::record('provider.expired', $provider, 'Evidence expired at publish time.', [], $request->user());

            throw DomainRuleException::because('EVIDENCE_EXPIRED', 'Verification evidence has expired. Re-verify before publishing.');
        }

        $provider->update(['is_published' => true]);
        AuditEvent::record('provider.published', $provider, null, [], $request->user());

        return $this->backWithToast('Profile published. The provider can now receive new assignments.');
    }

    /**
     * Hide the public profile without changing verification.
     */
    public function unpublish(Request $request, Provider $provider): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        $provider->update(['is_published' => false]);
        AuditEvent::record('provider.unpublished', $provider, $reason, [], $request->user());

        return $this->backWithToast('Profile unpublished. Existing bookings are unchanged.', 'info');
    }

    /**
     * Suspend: no new assignments; upcoming bookings are listed for reassignment.
     */
    public function suspend(ProviderReasonRequest $request, Provider $provider): RedirectResponse
    {
        if ($provider->verification_status === VerificationStatus::Suspended) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'This provider is already suspended.');
        }

        $upcoming = ProviderController::upcomingBookings($provider)->count();

        $provider->update(['verification_status' => VerificationStatus::Suspended, 'is_published' => false]);
        AuditEvent::record('provider.suspended', $provider, $request->validated('reason'), ['upcoming_bookings' => $upcoming], $request->user());

        return $this->backWithToast($upcoming > 0
            ? "Provider suspended. {$upcoming} upcoming booking(s) need reassignment — see the list below."
            : 'Provider suspended. No upcoming bookings need reassignment.', $upcoming > 0 ? 'warning' : 'success');
    }

    /**
     * Reinstate a suspended provider; stays unpublished until explicitly published.
     */
    public function reinstate(ProviderReasonRequest $request, Provider $provider): RedirectResponse
    {
        if ($provider->verification_status !== VerificationStatus::Suspended) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only suspended providers can be reinstated.');
        }

        $valid = $provider->verified_at !== null
            && ($provider->verification_expires_at === null || $provider->verification_expires_at->isFuture());

        $provider->update(['verification_status' => $valid ? VerificationStatus::Approved : VerificationStatus::Expired]);
        AuditEvent::record('provider.reinstated', $provider, $request->validated('reason'), ['status' => $provider->verification_status->value], $request->user());

        return $this->backWithToast($valid
            ? 'Provider reinstated as approved. Publish the profile to accept new assignments.'
            : 'Provider reinstated, but evidence has expired. Submit for re-verification.', $valid ? 'success' : 'warning');
    }

    /**
     * Who submitted the record: the stored maker, or the actor of the latest submission audit event.
     */
    public static function submitterId(Provider $provider): ?int
    {
        if ($provider->submitted_by !== null) {
            return (int) $provider->submitted_by;
        }

        $actor = AuditEvent::query()
            ->where('action', 'provider.submitted')
            ->where('subject_type', 'Provider')
            ->where('subject_id', (string) $provider->id)
            ->latest('id')
            ->value('actor_id');

        return $actor !== null ? (int) $actor : null;
    }
}
