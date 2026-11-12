<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ReviewRequest;
use App\Models\Booking;
use App\Models\Review;
use App\Services\Reviews\ReviewService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * "Share your experience" on a completed booking: one review per booking, by its owner,
 * editable only while it awaits moderation.
 */
class ReviewController extends Controller
{
    use FindsOwnedRecords;

    /**
     * Create a new controller instance.
     */
    public function __construct(private ReviewService $reviews) {}

    /**
     * Submit a review for moderation.
     */
    public function store(ReviewRequest $request, string $locale, Booking $booking): RedirectResponse
    {
        $this->ensureOwnsBooking($request->user(), $booking);

        $this->reviews->submit($request->user(), $booking, $request->safe()->only(['rating', 'title', 'body']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. Your review will appear publicly after our team checks it.')]);

        return to_route('account.bookings.show', ['booking' => $booking->id]);
    }

    /**
     * Edit a review that is still awaiting moderation.
     */
    public function update(ReviewRequest $request, string $locale, Booking $booking): RedirectResponse
    {
        $this->ensureOwnsBooking($request->user(), $booking);

        $review = Review::query()->where('booking_id', $booking->id)->where('user_id', $request->user()->id)->firstOrFail();

        $this->reviews->update($review, $request->safe()->only(['rating', 'title', 'body']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your review has been updated.')]);

        return to_route('account.bookings.show', ['booking' => $booking->id]);
    }
}
