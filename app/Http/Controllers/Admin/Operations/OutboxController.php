<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\Permission;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\NotificationLog;
use App\Services\Notifications\Channels\ChannelRegistry;
use App\Services\Notifications\MessagingPreferences;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\Outbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Message outbox: every email, SMS and WhatsApp message the platform rendered, with its delivery
 * status. SMS and WhatsApp use dummy drivers in the pilot, so this is where their text is read.
 */
class OutboxController extends Controller
{
    use FlashesToasts, PaginatesLists;

    /**
     * Filtered, paginated outbox with an optional opened message (?message=id).
     */
    public function index(Request $request, Outbox $outbox): Response
    {
        $filters = $outbox->filters($request);
        $templates = $outbox->templateOptions();

        if (! in_array($filters['template'], array_column($templates, 'value'), true)) {
            $filters['template'] = '';
        }

        foreach (['from', 'to'] as $key) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$key]) !== 1) {
                $filters[$key] = '';
            }
        }

        $filters['sort'] = $this->sortValue($request, ['created']);

        $query = $outbox->query($filters);

        if ($filters['sort'] === 'created') {
            $query->reorder()->oldest('id');
        }

        $selected = $request->integer('message') ? NotificationLog::query()->with(['user', 'booking'])->find($request->integer('message')) : null;

        if ($selected?->is_sensitive) {
            AuditEvent::record('notification.viewed', $selected, 'Opened a message containing a one-time code in the outbox', [
                'template' => $selected->template,
                'redacted' => ! NotificationLog::revealsSecrets(),
            ], $request->user());
        }

        return Inertia::render('admin/outbox/Index', [
            'filters' => $filters,
            'messages' => $query
                ->paginate($this->perPage($request))
                ->withQueryString()
                ->through(fn (NotificationLog $log) => $outbox->row($log)),
            'selected' => $selected ? $outbox->detail($selected) : null,
            'counts' => [
                'failed' => NotificationLog::query()->where('status', 'failed')->count(),
                'retrying' => NotificationLog::query()->where('status', 'retrying')->count(),
            ],
            'outboxEmpty' => ! NotificationLog::query()->exists(),
            'today' => now('Asia/Kolkata')->toDateString(),
            'channelOptions' => $outbox->channelOptions(),
            'statusOptions' => $outbox->statusOptions(),
            'templateOptions' => $templates,
            'drivers' => [
                'mail' => (string) config('temple.messaging.mail'),
                'sms' => (string) config('temple.messaging.sms'),
                'whatsapp' => (string) config('temple.messaging.whatsapp'),
            ],
            'revealsCodes' => NotificationLog::revealsSecrets(),
            'canRetry' => $this->canRetry($request),
        ]);
    }

    /**
     * Queue failed messages again with the stored message text. Each message is retried only when
     * it can safely reach the same person: it belongs to an account whose current address still
     * matches, it carries no one-time code (those expire) and phone channels are still consented.
     * Every retry is audited; skipped messages are counted in the confirmation.
     */
    public function retry(Request $request, Notifier $notifier, MessagingPreferences $preferences): RedirectResponse
    {
        abort_unless($this->canRetry($request), 403);

        $ids = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct'],
        ], ['ids.required' => 'Select at least one failed message.'])['ids'];

        $retried = 0;
        $skipped = [];

        foreach (NotificationLog::query()->with('user')->whereKey($ids)->orderBy('id')->get() as $log) {
            $address = $this->retryAddress($log, $preferences);
            $problem = match (true) {
                $log->status !== 'failed' => 'not failed any more',
                $log->is_sensitive => 'contains a one-time code',
                $log->body === null => 'no stored message text',
                $address === null => 'no current address for the recipient',
                NotificationLog::recipientHash($address) !== $log->recipient_hash => 'recipient address changed since',
                default => null,
            };

            if ($problem !== null) {
                $skipped[$problem] = ($skipped[$problem] ?? 0) + 1;

                continue;
            }

            $log->update(['status' => 'queued', 'last_error' => null]);
            AuditEvent::record('notification.retried', $log, null, [
                'template' => $log->template,
                'channel' => $log->channel,
                'booking_id' => $log->booking_id,
            ], $request->user());

            $notifier->deliver($log, (string) $address, ['subject' => (string) $log->subject, 'body' => (string) $log->body]);
            $retried++;
        }

        $message = $retried.' '.($retried === 1 ? 'message' : 'messages').' queued for delivery again.';

        if ($skipped !== []) {
            $message .= ' Skipped: '.collect($skipped)->map(fn (int $count, string $why) => "{$count} {$why}")->implode('; ').'.';
        }

        return $this->backWithToast($message, $retried === 0 ? 'error' : 'success');
    }

    /**
     * Retrying is an operational action: booking operators and support staff (and admins).
     */
    private function canRetry(Request $request): bool
    {
        $user = $request->user();

        return $user->hasPermission(Permission::ViewMessages)
            && ($user->hasPermission(Permission::ManageBookings) || $user->hasPermission(Permission::ManageSupport));
    }

    /**
     * The recipient's current address for the message's channel, or null when it cannot be resolved.
     */
    private function retryAddress(NotificationLog $log, MessagingPreferences $preferences): ?string
    {
        $user = $log->user;

        if ($user === null || $user->status !== 'active') {
            return null;
        }

        if (($log->channel ?: ChannelRegistry::MAIL) === ChannelRegistry::MAIL) {
            return $user->email;
        }

        return $preferences->optedIn($user, (string) $log->channel) ? MessagingPreferences::normalizePhone($user->phone) : null;
    }
}
