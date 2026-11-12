<?php

namespace App\Http\Controllers\Account;

use App\Enums\BirthTimeCertainty;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ParticipantRequest;
use App\Models\Consent;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S06: optional reusable participant profiles, kept only while consented.
 */
class ParticipantController extends Controller
{
    /**
     * List saved profiles (decrypted for the owner only).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('account/Participants', [
            'participants' => $request->user()->savedParticipants()->orderBy('display_name')->get()->map(fn (Participant $participant) => [
                'id' => $participant->id,
                'display_name' => $participant->display_name,
                'relation' => $participant->relation,
                'birth_date' => $participant->birth_date,
                'birth_time' => $participant->birth_time,
                'birth_time_certainty' => $participant->birth_time_certainty?->value ?? BirthTimeCertainty::Unknown->value,
                'birth_place' => $participant->birth_place,
                'gotra' => $participant->gotra,
                'nakshatra' => $participant->nakshatra,
                'rashi' => $participant->rashi,
                'permission_confirmed_at' => $participant->permission_confirmed_at?->toIso8601String(),
                'updated_at' => $participant->updated_at?->toIso8601String(),
            ])->values(),
            'relations' => ParticipantRequest::RELATIONS,
            'nakshatras' => ParticipantRequest::NAKSHATRAS,
            'rashis' => ParticipantRequest::RASHIS,
            'maxBirthDate' => now()->subYears(18)->toDateString(),
        ]);
    }

    /**
     * Save a new profile with the adult's permission recorded. Redirects to the plain list so
     * an "add" or "edit" link in the URL does not reopen the form after saving.
     */
    public function store(ParticipantRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->savedParticipants()->count() >= 20) {
            throw DomainRuleException::because('LIMIT_REACHED', __('You can save up to 20 profiles.'));
        }

        $participant = $user->savedParticipants()->create($request->participantAttributes());
        Consent::record($user, 'participant_profile', null, $participant);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile saved.')]);

        return to_route('account.participants');
    }

    /**
     * Update a profile and refresh the permission confirmation.
     */
    public function update(ParticipantRequest $request, string $locale, Participant $participant): RedirectResponse
    {
        $this->ensureOwns($request->user(), $participant);

        $participant->update($request->participantAttributes());
        Consent::record($request->user(), 'participant_profile', null, $participant);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('account.participants');
    }

    /**
     * Delete the profile entirely; this withdraws consent to keep it.
     */
    public function destroy(Request $request, string $locale, Participant $participant): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwns($user, $participant);

        Consent::record($user, 'participant_profile', null, $participant, false);
        $participant->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile deleted. Bookings you already made keep their own copy of the details.')]);

        return back();
    }

    /**
     * 404 unless the profile belongs to the user.
     */
    private function ensureOwns(User $user, Participant $participant): void
    {
        abort_unless($participant->user_id === $user->id, 404);
    }
}
