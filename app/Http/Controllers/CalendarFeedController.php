<?php

namespace App\Http\Controllers;

use App\Models\CalendarFeed;
use App\Models\User;
use App\Services\Calendar\CalendarExporter;
use Illuminate\Http\Response;

/**
 * Private, token-protected calendar subscription of a devotee's confirmed bookings and family
 * dates. Unknown users, missing feeds and wrong tokens all return the same 404.
 */
class CalendarFeedController extends Controller
{
    /**
     * Serve the feed.
     */
    public function __invoke(string $user, string $token, CalendarExporter $exporter): Response
    {
        $feed = ctype_digit($user) ? CalendarFeed::query()->where('user_id', (int) $user)->first() : null;

        abort_unless($feed !== null && $feed->matches($token), 404);

        $owner = User::query()->whereKey($feed->user_id)->where('status', 'active')->first();

        abort_if($owner === null, 404);

        if ($feed->last_accessed_at === null || $feed->last_accessed_at->lt(now()->subHour())) {
            $feed->forceFill(['last_accessed_at' => now()])->save();
        }

        return $exporter->response($exporter->personalFeed($owner), 'temple-astro-bookings.ics', false);
    }
}
