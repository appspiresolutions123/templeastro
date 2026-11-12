<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LogoutResponse;

/**
 * After staff or partners sign out, return them to the sign-in screen with a confirmation
 * instead of dropping them on the public homepage.
 */
class SignedOutResponse implements LogoutResponse
{
    /**
     * Create an HTTP response that represents the object.
     *
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        return redirect('/admin/login')->with('status', __('You have signed out.'));
    }
}
