<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Notifications\Outbox;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Non-production only: the signed-in devotee's own recent messages on every channel, so testers
 * can read sign-in codes and notices without a mail server or SMS gateway.
 */
class DevInboxController extends Controller
{
    /**
     * Channels the inbox can be filtered by.
     *
     * @var list<string>
     */
    private const CHANNELS = ['mail', 'sms', 'whatsapp'];

    /**
     * Show the dev inbox (404 in production), optionally for one channel.
     */
    public function __invoke(Request $request, Outbox $outbox): Response
    {
        abort_if(app()->isProduction(), 404);

        $channel = in_array($request->query('channel'), self::CHANNELS, true) ? (string) $request->query('channel') : null;
        $messages = collect($outbox->forUser($request->user(), 90));

        return Inertia::render('account/DevInbox', [
            'messages' => $messages
                ->when($channel, fn ($items, string $name) => $items->where('channel', $name))
                ->take(30)
                ->values(),
            'filters' => ['channel' => $channel],
            'counts' => [
                'all' => $messages->count(),
                ...collect(self::CHANNELS)->mapWithKeys(fn (string $name) => [$name => $messages->where('channel', $name)->count()])->all(),
            ],
            'drivers' => [
                'mail' => (string) config('mail.default'),
                'sms' => (string) config('temple.messaging.sms'),
                'whatsapp' => (string) config('temple.messaging.whatsapp'),
            ],
        ]);
    }
}
