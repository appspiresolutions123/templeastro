<?php

namespace App\Http\Controllers\Account;

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\SupportCase;
use App\Services\Account\BookingPresenter;
use App\Services\Calendar\CalendarExporter;
use App\Services\Ecosystem\FamilyHub;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * U S03: the next confirmed appointment, action-required notices, upcoming services,
 * family dates, open support cases and the family's "Today" panel (deferred).
 */
class DashboardController extends Controller
{
    /**
     * Upcoming rows listed under the spotlight.
     */
    private const UPCOMING_LIMIT = 4;

    /**
     * Days ahead for the family dates card.
     */
    private const FAMILY_DAYS = 30;

    /**
     * Show the account overview.
     */
    public function __invoke(Request $request, BookingPresenter $presenter, FamilyHub $hub, CalendarExporter $calendar): Response
    {
        $user = $request->user();

        $active = $user->bookings()
            ->submitted()
            ->whereNotIn('status', collect(BookingStatus::cases())->filter->isTerminal()->map->value->all())
            ->with(['service', 'assignedProvider'])
            ->orderByRaw('scheduled_start is null')
            ->orderBy('scheduled_start')
            ->orderBy('preferred_date')
            ->get();

        [$actionRequired, $upcoming] = $active->partition(fn (Booking $booking) => $presenter->needsAction($booking));

        $next = $upcoming->first(fn (Booking $booking) => $booking->scheduled_start !== null && $booking->scheduled_start->isFuture());
        $rest = $upcoming->reject(fn (Booking $booking) => $booking->is($next))->values();
        $familyDates = $hub->upcomingDates($user, self::FAMILY_DAYS);

        return Inertia::render('account/Dashboard', [
            'firstName' => explode(' ', trim($user->name))[0] ?: $user->name,
            'nextBooking' => $next ? [
                ...$presenter->listItem($next),
                'calendar' => $calendar->canExport($next),
            ] : null,
            'actionRequired' => $actionRequired->map(fn (Booking $b) => $presenter->listItem($b))->values(),
            'upcoming' => $rest->take(self::UPCOMING_LIMIT)->map(fn (Booking $b) => $presenter->listItem($b))->values(),
            'upcomingTotal' => $upcoming->count(),
            'familyDates' => $familyDates->take(5)->values(),
            'openCases' => $user->supportCases()
                ->whereNotIn('status', [CaseStatus::Resolved, CaseStatus::Closed])
                ->latest('updated_at')->take(3)->get()
                ->map(fn (SupportCase $case) => [
                    'id' => $case->id,
                    'reference' => $case->reference,
                    'subject' => $case->subject,
                    'status' => $case->status->value,
                    'status_label' => __($case->status->label()),
                    'updated_at' => $case->updated_at?->toIso8601String(),
                ])->values(),
            'counts' => [
                'bookings' => $user->bookings()->submitted()->count(),
                'upcoming' => $upcoming->count(),
                'action' => $actionRequired->count(),
                'family' => $familyDates->count(),
                'openCases' => $user->supportCases()->whereNotIn('status', [CaseStatus::Resolved, CaseStatus::Closed])->count(),
                'participants' => $user->savedParticipants()->count(),
            ],
            'profileIncomplete' => blank($user->phone) || $user->city_id === null,
            'todayPanel' => Inertia::defer(fn () => $hub->today($user)),
        ]);
    }
}
