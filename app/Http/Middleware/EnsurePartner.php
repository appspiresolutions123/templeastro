<?php

namespace App\Http\Middleware;

use App\Services\Partners\PartnerPortal;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Partner portal boundary: an active account linked to a provider with portal access enabled.
 */
class EnsurePartner
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isPartner()) {
            abort(403);
        }

        app()->setLocale($user->preferred_locale ?: 'en');
        $provider = $user->provider;

        // Tour operators manage packages and departures, not catalog services, prices or slots.
        $operatorOnly = $request->routeIs('partner.packages.*', 'partner.departures.*', 'partner.trips.*', 'partner.compliance.*');
        $servicesOnly = $request->routeIs('partner.services.*', 'partner.prices.*', 'partner.availability.*', 'partner.calendar.*');
        abort_if($provider->type->isTourOperator() ? $servicesOnly : $operatorOnly, 404);

        $request->attributes->set('partnerProvider', $provider);
        Inertia::share('partner', fn () => app(PartnerPortal::class)->shell($provider));

        return $next($request);
    }
}
