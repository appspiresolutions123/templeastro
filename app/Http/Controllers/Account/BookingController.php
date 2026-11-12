<?php

namespace App\Http\Controllers\Account;

use App\Enums\ServiceDomain;
use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use App\Services\Account\BookingListQuery;
use App\Services\Account\BookingPresenter;
use App\Services\Calendar\CalendarExporter;
use App\Services\Reviews\ReviewService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S07 and U S08: unified booking history and owner-only booking detail.
 */
class BookingController extends Controller
{
    use FindsOwnedRecords;

    /**
     * List the devotee's bookings by status tab, service type, search, date range and sort.
     */
    public function index(Request $request, BookingPresenter $presenter, BookingListQuery $list): Response
    {
        $user = $request->user();
        $filters = $list->filters($request);

        $bookings = $list->query($user, $filters)
            ->with(['service', 'assignedProvider'])
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Booking $booking) => $presenter->listItem($booking));

        return Inertia::render('account/bookings/Index', [
            'bookings' => $bookings,
            'filters' => [...$filters, 'default_sort' => $list->defaultSort($filters['tab'])],
            'counts' => $list->counts($user, $filters),
            'hasAnyBooking' => $user->bookings()->submitted()->exists(),
            'domains' => collect(ServiceDomain::cases())->map(fn (ServiceDomain $d) => ['value' => $d->value, 'label' => __($d->label())])->values(),
        ]);
    }

    /**
     * Show one booking to its owner.
     */
    public function show(Request $request, string $locale, Booking $booking, BookingPresenter $presenter, ReviewService $reviews, CalendarExporter $calendar): Response
    {
        $this->ensureOwnsBooking($request->user(), $booking);

        $review = Review::query()->where('booking_id', $booking->id)->first();

        return Inertia::render('account/bookings/Show', [
            ...$presenter->detail($booking),
            'support' => config('temple.support'),
            'review' => $reviews->forOwner($review),
            'reviewEligibility' => $reviews->eligibility($booking, $review),
            'canAddToCalendar' => $calendar->canExport($booking),
        ]);
    }
}
