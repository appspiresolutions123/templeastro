<?php

namespace App\Http\Controllers\Account;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Services\Account\DataExportService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * U S14: export, deletion request, consent withdrawal and session revocation (F13, AC 24).
 */
class PrivacyController extends Controller
{
    /**
     * Categories kept after a deletion request, with the reason.
     *
     * @var array<string, string>
     */
    public const RETAINED_CATEGORIES = [
        'payments_and_refunds' => 'Payment, refund and receipt records kept for accounting and dispute obligations.',
        'audit_log' => 'Security and audit records of actions on your account and bookings.',
        'open_disputes' => 'Records linked to an open support case, refund or dispute until it is resolved.',
        'backups' => 'Encrypted backups, removed on the regular backup purge cycle.',
    ];

    /**
     * Show what we hold and the request history.
     */
    public function show(Request $request, DataExportService $exports): Response
    {
        $user = $request->user();

        return Inertia::render('account/Privacy', [
            'held' => [
                'bookings' => $user->bookings()->submitted()->count(),
                'participants' => $user->savedParticipants()->count(),
                'cases' => $user->supportCases()->count(),
                'consents' => Consent::query()->where('user_id', $user->id)->count(),
            ],
            'marketingOptIn' => $user->marketing_opt_in,
            'otherSessions' => $this->otherSessionsQuery($request)?->count(),
            'requests' => $user->privacyRequests()->latest()->get()->map(fn (PrivacyRequest $privacyRequest) => [
                'id' => $privacyRequest->id,
                'reference' => $privacyRequest->reference,
                'type' => $privacyRequest->type->value,
                'status' => $privacyRequest->status->value,
                'scope_note' => $privacyRequest->scope_note,
                'retained_categories' => $privacyRequest->retained_categories ?? [],
                'created_at' => $privacyRequest->created_at?->toIso8601String(),
                'completed_at' => $privacyRequest->completed_at?->toIso8601String(),
                'export_expires_at' => $privacyRequest->export_expires_at?->toIso8601String(),
                'download_url' => $exports->downloadUrl($privacyRequest),
            ])->values(),
            'hasOpenDeletion' => $this->openDeletion($user) !== null,
            'retainedCategories' => collect(self::RETAINED_CATEGORIES)->map(fn (string $reason, string $key) => ['key' => $key, 'reason' => __($reason)])->values(),
            'exportHours' => DataExportService::LINK_HOURS,
        ]);
    }

    /**
     * Generate an export now and offer a 24-hour private link.
     */
    public function export(Request $request, DataExportService $exports): RedirectResponse
    {
        $exports->export($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your export is ready. The download link works for 24 hours.')]);

        return back();
    }

    /**
     * Stream an export to its owner while the signed link is valid.
     */
    public function download(Request $request, string $locale, PrivacyRequest $privacyRequest): StreamedResponse
    {
        abort_unless(
            $privacyRequest->user_id === $request->user()->id
                && $privacyRequest->type === PrivacyRequestType::Export
                && $privacyRequest->export_path !== null
                && $privacyRequest->export_expires_at?->isFuture()
                && Storage::disk('local')->exists($privacyRequest->export_path),
            404,
        );

        return Storage::disk('local')->download($privacyRequest->export_path, 'temple-astro-export-'.$privacyRequest->reference.'.json', [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Record a deletion request, stop optional processing and optionally sign out other devices.
     */
    public function deletion(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'confirm' => ['accepted'],
            'revoke_sessions' => ['boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['confirm.accepted' => __('Confirm that you understand what is deleted and what is kept.')]);

        if ($this->openDeletion($user) !== null) {
            throw DomainRuleException::because('DUPLICATE_REQUEST', __('A deletion request is already in progress. We will update its status here.'));
        }

        $revoked = 0;

        DB::transaction(function () use ($user, $validated, $request, &$revoked): void {
            $user->privacyRequests()->create([
                'type' => PrivacyRequestType::Deletion,
                'status' => PrivacyRequestStatus::Requested,
                'scope_note' => $validated['note'] ?? null,
                'retained_categories' => array_keys(self::RETAINED_CATEGORIES),
            ]);

            if ($user->marketing_opt_in) {
                $user->update(['marketing_opt_in' => false]);
                Consent::record($user, 'marketing', null, null, false);
            }

            if ($request->boolean('revoke_sessions')) {
                $revoked = (int) $this->otherSessionsQuery($request)?->delete();
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $revoked > 0
            ? __('Deletion requested. We also signed you out on :count other devices.', ['count' => $revoked])
            : __('Deletion requested. Our privacy team will verify it and update the status here.')]);

        return back();
    }

    /**
     * Withdraw consent for optional processing.
     */
    public function withdraw(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate(['purpose' => ['required', Rule::in(['participant_profiles', 'marketing'])]]);

        DB::transaction(function () use ($user, $validated): void {
            if ($validated['purpose'] === 'participant_profiles') {
                $count = $user->savedParticipants()->count();
                $user->familyDates()->whereNotNull('participant_id')->delete();
                $user->savedParticipants()->delete();
                Consent::record($user, 'participant_profile', null, null, false);
                $note = __(':count saved participant profiles deleted.', ['count' => $count]);
            } else {
                $user->update(['marketing_opt_in' => false]);
                Consent::record($user, 'marketing', null, null, false);
                $note = __('Optional marketing messages turned off.');
            }

            $user->privacyRequests()->create([
                'type' => PrivacyRequestType::ConsentWithdrawal,
                'status' => PrivacyRequestStatus::Completed,
                'verified_at' => now(),
                'completed_at' => now(),
                'scope_note' => $note,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Consent withdrawn.')]);

        return back();
    }

    /**
     * Sign out every other device by removing their stored sessions.
     */
    public function revokeSessions(Request $request): RedirectResponse
    {
        $revoked = (int) $this->otherSessionsQuery($request)?->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Signed out on :count other devices.', ['count' => $revoked])]);

        return back();
    }

    /**
     * The open deletion request, if any.
     */
    private function openDeletion(User $user): ?PrivacyRequest
    {
        return $user->privacyRequests()
            ->where('type', PrivacyRequestType::Deletion)
            ->whereIn('status', [PrivacyRequestStatus::Requested, PrivacyRequestStatus::Verifying, PrivacyRequestStatus::Processing])
            ->first();
    }

    /**
     * Sessions for this user on other devices (database session driver only).
     */
    private function otherSessionsQuery(Request $request): ?Builder
    {
        $table = config('session.table', 'sessions');

        if (config('session.driver') !== 'database' && ! DB::getSchemaBuilder()->hasTable($table)) {
            return null;
        }

        return DB::table($table)
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId());
    }
}
