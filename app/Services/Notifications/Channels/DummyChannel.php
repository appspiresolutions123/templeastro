<?php

namespace App\Services\Notifications\Channels;

use App\Models\NotificationLog;
use Illuminate\Support\Str;

/**
 * Simulated provider for the pilot: never opens a network connection. "Delivery" keeps the fully
 * rendered message on the delivery log (the outbox and dev inbox read it from there) and returns
 * a fake provider message id, so the rest of the flow behaves like a real gateway.
 */
abstract class DummyChannel implements MessageChannel
{
    public function provider(): string
    {
        return 'dummy';
    }

    /**
     * Store the rendered message on the log (unless the Notifier already stored a redacted copy).
     *
     * @param  array{subject: string, body: string}  $message
     */
    public function deliver(NotificationLog $log, string $address, array $message): ?string
    {
        if ($log->body === null) {
            $log->forceFill(['subject' => $message['subject'], 'body' => $message['body']])->save();
        }

        return 'dummy-'.$this->name().'-'.Str::lower((string) Str::ulid());
    }

    /**
     * Collapse whitespace so short channels read cleanly.
     */
    protected function compact(string $text): string
    {
        return trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $text)));
    }
}
