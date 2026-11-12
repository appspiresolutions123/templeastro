<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Users\CompletePrivacyRequest;
use App\Http\Requests\Admin\Operations\Users\RejectPrivacyRequest;
use App\Http\Requests\Admin\Operations\Users\VerifyPrivacyRequest;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\LoginCode;
use App\Models\NotificationLog;
use App\Models\PrivacyRequest;
use App\Models\SupportCase;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Privacy request processing: verify identity, then export, delete or withdraw
 * consent while keeping booking and financial records (REQ AD06, F13, AC 24).
 */
class PrivacyRequestController extends Controller
{
    use FlashesToasts;

    /**
     * Record identity verification and start processing.
     */
    public function verify(VerifyPrivacyRequest $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        if (! in_array($privacyRequest->status, [PrivacyRequestStatus::Requested, PrivacyRequestStatus::Verifying], true)) {
            return $this->backWithToast(__('This request is already :status.', ['status' => $privacyRequest->status->value]), 'info');
        }

        $privacyRequest->forceFill([
            'status' => PrivacyRequestStatus::Processing,
            'verified_at' => now(),
            'handled_by' => $request->user()->id,
            'notes' => trim(($privacyRequest->notes ? $privacyRequest->notes."\n" : '').__('Verification: :note', ['note' => $request->validated('note')])),
        ])->save();

        AuditEvent::record('privacy.verified', $privacyRequest, $request->validated('note'), ['type' => $privacyRequest->type->value], $request->user());

        return $this->backWithToast(__('Identity verified. Request :ref is now processing.', ['ref' => $privacyRequest->reference]));
    }

    /**
     * Carry out the request and record what was retained.
     */
    public function complete(CompletePrivacyRequest $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        if ($privacyRequest->status !== PrivacyRequestStatus::Processing) {
            return $this->backWithToast(__('Verify the requester before completing this request.'), 'error');
        }

        $user = $privacyRequest->user;

        if ($user === null) {
            return $this->backWithToast(__('The account for this request no longer exists.'), 'error');
        }

        $retained = array_values(array_unique($request->validated('retained_categories') ?? []));

        $outcome = DB::transaction(function () use ($privacyRequest, $user, $retained, $request) {
            $outcome = match ($privacyRequest->type) {
                PrivacyRequestType::Deletion => $this->anonymise($user),
                PrivacyRequestType::Export => $this->export($privacyRequest, $user),
                PrivacyRequestType::ConsentWithdrawal => $this->withdrawConsent($user),
            };

            $privacyRequest->forceFill([
                'status' => PrivacyRequestStatus::Completed,
                'completed_at' => now(),
                'handled_by' => $request->user()->id,
                'retained_categories' => $retained,
                'notes' => trim(($privacyRequest->notes ? $privacyRequest->notes."\n" : '').($request->validated('notes') ?? '')),
            ])->save();

            AuditEvent::record('privacy.completed', $privacyRequest, $request->validated('notes'), [
                'type' => $privacyRequest->type->value,
                'retained_categories' => $retained,
                'outcome' => $outcome,
            ], $request->user());

            return $outcome;
        });

        return $this->backWithToast(__('Request :ref completed: :outcome', ['ref' => $privacyRequest->reference, 'outcome' => $outcome]));
    }

    /**
     * Reject with a recorded reason.
     */
    public function reject(RejectPrivacyRequest $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        if (in_array($privacyRequest->status, [PrivacyRequestStatus::Completed, PrivacyRequestStatus::Rejected], true)) {
            return $this->backWithToast(__('This request is already closed.'), 'info');
        }

        $privacyRequest->forceFill([
            'status' => PrivacyRequestStatus::Rejected,
            'handled_by' => $request->user()->id,
            'completed_at' => now(),
            'notes' => trim(($privacyRequest->notes ? $privacyRequest->notes."\n" : '').__('Rejected: :reason', ['reason' => $request->validated('reason')])),
        ])->save();

        AuditEvent::record('privacy.rejected', $privacyRequest, $request->validated('reason'), ['type' => $privacyRequest->type->value], $request->user());

        return $this->backWithToast(__('Request :ref rejected.', ['ref' => $privacyRequest->reference]));
    }

    /**
     * Remove optional personal data; booking and financial records stay linked to an anonymous account.
     */
    private function anonymise(User $user): string
    {
        $email = $user->email;
        $user->familyDates()->delete();
        $user->savedItems()->delete();
        $participants = $user->savedParticipants()->delete();

        $user->forceFill([
            'name' => 'Deleted user',
            'email' => 'deleted-'.$user->id.'@deleted.templeastro.invalid',
            'phone' => null,
            'marketing_opt_in' => false,
            'service_notices' => false,
            'status' => 'deleted',
            'password' => null,
            'remember_token' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();
        NotificationLog::query()->where('user_id', $user->id)->update(['subject' => null, 'body' => null, 'recipient_hash' => null]);
        LoginCode::query()->where('email', $email)->delete();

        return __('account anonymised, :count saved participant(s), family dates and saved items deleted; booking and payment records kept.', ['count' => $participants]);
    }

    /**
     * Write a private export file that expires after 24 hours.
     */
    private function export(PrivacyRequest $privacyRequest, User $user): string
    {
        $path = 'privacy-exports/'.$privacyRequest->id.'.json';

        $payload = [
            'generated_at' => now()->toIso8601String(),
            'reference' => $privacyRequest->reference,
            'profile' => $user->only(['name', 'email', 'phone', 'preferred_locale', 'marketing_opt_in', 'service_notices', 'created_at']),
            'participants' => $user->savedParticipants()->get()->map(fn ($p) => [
                'display_name' => $p->display_name,
                'relation' => $p->relation,
                'birth_date' => $p->birth_date,
                'birth_time' => $p->birth_time,
                'birth_place' => $p->birth_place,
                'gotra' => $p->gotra,
            ])->all(),
            'bookings' => $user->bookings()->submitted()->with('service:id,title')->get()->map(fn (Booking $b) => [
                'reference' => $b->reference,
                'service' => $b->service?->title,
                'status' => $b->status->label(),
                'scheduled_start' => $b->scheduled_start?->toIso8601String(),
                'submitted_at' => $b->submitted_at?->toIso8601String(),
            ])->all(),
            'support_cases' => $user->supportCases()->get()->map(fn (SupportCase $c) => [
                'reference' => $c->reference,
                'subject' => $c->subject,
                'status' => $c->status->value,
                'messages' => $c->publicMessages()->get()->map(fn ($m) => ['from' => $m->author_type, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()])->all(),
            ])->all(),
            'consents' => Consent::query()->where('user_id', $user->id)->get(['purpose', 'granted', 'created_at'])->toArray(),
        ];

        Storage::disk('local')->put($path, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $privacyRequest->forceFill(['export_path' => $path, 'export_expires_at' => now()->addHours(24)]);

        return __('export prepared; the private link expires in 24 hours.');
    }

    /**
     * Withdraw optional marketing consent.
     */
    private function withdrawConsent(User $user): string
    {
        $user->forceFill(['marketing_opt_in' => false])->save();
        Consent::record($user, 'marketing', null, null, false);

        return __('marketing consent withdrawn; service notices continue.');
    }
}
