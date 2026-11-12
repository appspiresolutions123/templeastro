<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Models\AuditEvent;
use App\Models\PartnerCalendarFeed;
use App\Models\Provider;
use App\Services\Calendar\CalendarExporter;
use App\Services\Partners\PartnerCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The partner's booking calendar (month or week) and the private calendar-app subscription link
 * for their confirmed bookings.
 */
class CalendarController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PartnerCalendar $calendar) {}

    /**
     * Month or week view of assigned bookings.
     */
    public function index(Request $request): Response
    {
        $provider = $this->partner($request);
        $filters = $this->listFilters($request, [
            'view' => [Rule::in(['month', 'week'])],
            'date' => ['date_format:Y-m-d'],
        ]);
        $feed = PartnerCalendarFeed::query()->where('provider_id', $provider->id)->first();

        return Inertia::render('partner/bookings/Calendar', [
            ...$this->calendar->grid($provider, $filters['view'] ?: 'month', $filters['date'] ?: null),
            'feed' => [
                'enabled' => $feed !== null,
                'created_at' => $feed?->updated_at?->toIso8601String(),
                'last_accessed_at' => $feed?->last_accessed_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Create or regenerate the private feed link. The old link stops working immediately.
     */
    public function regenerateFeed(Request $request): RedirectResponse
    {
        $provider = $this->partner($request);
        $replacing = PartnerCalendarFeed::query()->where('provider_id', $provider->id)->exists();
        $token = PartnerCalendarFeed::issueFor($provider);

        AuditEvent::record($replacing ? 'partner.calendar_feed_regenerated' : 'partner.calendar_feed_created', $provider, null, ['provider_id' => $provider->id], $request->user());
        Inertia::flash('partnerCalendarFeedUrl', PartnerCalendarFeed::urlFor($provider, $token));

        return $this->backWithToast($replacing
            ? __('New calendar link created. The previous link no longer works.')
            : __('Your private calendar link is ready.'));
    }

    /**
     * Turn the feed off.
     */
    public function destroyFeed(Request $request): RedirectResponse
    {
        $provider = $this->partner($request);
        PartnerCalendarFeed::query()->where('provider_id', $provider->id)->delete();
        AuditEvent::record('partner.calendar_feed_removed', $provider, null, ['provider_id' => $provider->id], $request->user());

        return $this->backWithToast(__('Calendar link turned off.'));
    }

    /**
     * Serve the token-protected feed. Unknown providers, missing feeds, wrong tokens and partners
     * without portal access all return the same 404.
     */
    public function feed(string $provider, string $token, CalendarExporter $exporter): HttpResponse
    {
        $feed = ctype_digit($provider) ? PartnerCalendarFeed::query()->where('provider_id', (int) $provider)->first() : null;

        abort_unless($feed !== null && $feed->matches($token), 404);

        $owner = Provider::query()->whereKey($feed->provider_id)->where('portal_enabled', true)->with('user')->first();

        abort_if($owner === null || $owner->user?->status !== 'active', 404);

        if ($feed->last_accessed_at === null || $feed->last_accessed_at->lt(now()->subHour())) {
            $feed->forceFill(['last_accessed_at' => now()])->save();
        }

        app()->setLocale($owner->user->preferred_locale ?: 'en');

        return $exporter->response($this->calendar->feed($owner), 'temple-astro-partner-bookings.ics', false);
    }
}
