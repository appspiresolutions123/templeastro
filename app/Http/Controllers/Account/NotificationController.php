<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Services\Account\NoticeFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * In-app notification centre: every notice we sent the devotee, with unread state.
 */
class NotificationController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private NoticeFeed $feed) {}

    /**
     * List notices, all or unread only (`?show=unread`).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $unreadOnly = $request->query('show') === 'unread';

        $page = $this->feed->query($user, $unreadOnly)->paginate(20)->withQueryString();
        $bookings = Booking::query()->with('service')
            ->whereIn('id', collect($page->items())->pluck('booking_id')->filter()->unique()->all())
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('id');

        return Inertia::render('account/Notifications', [
            'notices' => $page->through(fn (NotificationLog $log) => $this->feed->present($log, $log->booking_id ? $bookings->get($log->booking_id) : null)),
            'filters' => ['show' => $unreadOnly ? 'unread' : 'all'],
            'counts' => [
                'all' => $this->feed->query($user)->count(),
                'unread' => $this->feed->unreadCount($user),
            ],
        ]);
    }

    /**
     * Open a notice: mark it read and go to what it is about.
     */
    public function open(Request $request, string $locale, int $notice): RedirectResponse
    {
        $user = $request->user();
        $log = $this->feed->query($user)->whereKey($notice)->firstOrFail();

        if ($log->read_at === null) {
            $log->forceFill(['read_at' => now()])->save();
        }

        $booking = $log->booking_id ? Booking::query()->where('user_id', $user->id)->find($log->booking_id) : null;

        return redirect($this->feed->target($log, $booking)
            ?? route('account.dashboard', ['locale' => $locale]));
    }

    /**
     * Mark one notice (`id`) or every unread notice as read.
     */
    public function markRead(Request $request): RedirectResponse
    {
        $validated = $request->validate(['id' => ['nullable', 'integer', 'min:1']]);
        $changed = $this->feed->markRead($request->user(), isset($validated['id']) ? [(int) $validated['id']] : null);

        if (! isset($validated['id'])) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $changed > 0
                ? __('All notifications marked as read.')
                : __('You are all caught up.')]);
        }

        return back();
    }
}
