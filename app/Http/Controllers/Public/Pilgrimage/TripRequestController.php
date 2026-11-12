<?php

namespace App\Http\Controllers\Public\Pilgrimage;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pilgrimage\StoreTripRequest;
use App\Models\PilgrimagePackage;
use App\Services\Pilgrimage\TripRequestService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Devotee submits a trip request (with an optional pooja at the temple) from the package page.
 */
class TripRequestController extends Controller
{
    /**
     * Submit the request and open it in the devotee's bookings.
     */
    public function store(StoreTripRequest $request, string $locale, string $slug, TripRequestService $trips): RedirectResponse
    {
        $package = PilgrimagePackage::query()->visible()->where('slug', $slug)->firstOrFail();
        $departure = $package->departures()->whereKey((int) $request->validated('departure_id'))->firstOrFail();

        $booking = $trips->submit($request->user(), $departure, $request->validated(), (string) $request->validated('submission_key'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Trip request :reference sent. You will receive an exact offer to review before paying.', ['reference' => $booking->reference])]);

        return to_route('account.bookings.show', [
            'locale' => $locale,
            'booking' => $booking->id,
        ]);
    }
}
