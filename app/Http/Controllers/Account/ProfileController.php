<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Services\Account\EmailChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S04: name, coordination phone, optional city and verified email change.
 */
class ProfileController extends Controller
{
    /**
     * Show the profile form.
     */
    public function edit(Request $request, EmailChangeService $emailChanges): Response
    {
        $user = $request->user();

        return Inertia::render('account/Profile', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'city_id' => $user->city_id,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'member_since' => $user->created_at?->toIso8601String(),
            ],
            'pendingEmail' => $emailChanges->pending($request),
        ]);
    }

    /**
     * Save profile details. Email changes go through the verified flow instead.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile saved.')]);

        return back();
    }
}
