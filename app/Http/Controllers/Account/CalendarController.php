<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Account\Concerns\FindsOwnedRecords;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\CalendarFeed;
use App\Services\Calendar\CalendarExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;

/**
 * "Add to calendar" for a confirmed booking and the devotee's private calendar feed link.
 */
class CalendarController extends Controller
{
    use FindsOwnedRecords;

    /**
     * Create a new controller instance.
     */
    public function __construct(private CalendarExporter $exporter) {}

    /**
     * Download a confirmed booking as an .ics file.
     */
    public function booking(Request $request, string $locale, Booking $booking): Response
    {
        $this->ensureOwnsBooking($request->user(), $booking);

        abort_unless($this->exporter->canExport($booking), 404);

        return $this->exporter->response($this->exporter->booking($booking, $locale), 'temple-astro-'.strtolower($booking->reference).'.ics');
    }

    /**
     * Create or regenerate the private feed link. The old link stops working immediately.
     */
    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();
        $replacing = CalendarFeed::query()->where('user_id', $user->id)->exists();
        $token = CalendarFeed::issueFor($user);

        AuditEvent::record($replacing ? 'calendar_feed.regenerated' : 'calendar_feed.created', null, null, ['user_id' => $user->id], $user);

        Inertia::flash('calendarFeedUrl', CalendarFeed::urlFor($user, $token));
        Inertia::flash('toast', ['type' => 'success', 'message' => $replacing
            ? __('New calendar link created. The previous link no longer works.')
            : __('Your private calendar link is ready.')]);

        return back();
    }

    /**
     * Turn the feed off.
     */
    public function destroy(Request $request): RedirectResponse
    {
        CalendarFeed::query()->where('user_id', $request->user()->id)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Calendar link turned off.')]);

        return back();
    }
}
