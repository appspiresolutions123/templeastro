<?php

namespace App\Http\Middleware;

use App\Enums\CaseStatus;
use App\Services\Account\BookingListQuery;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Badge counts for the devotee account navigation: bookings waiting on the devotee and
 * support cases awaiting their reply (unread notices are shared site-wide for the header). Owner-scoped and only shared on account pages.
 */
class ShareAccountNavigation
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            Inertia::share('accountNav', fn (): array => [
                'actionRequired' => app(BookingListQuery::class)->actionCount($user),
                'awaitingReply' => $user->supportCases()->where('status', CaseStatus::AwaitingUser)->count(),
            ]);
        }

        return $next($request);
    }
}
