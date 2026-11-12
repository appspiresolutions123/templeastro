<?php

namespace App\Services\Notifications\Channels;

use App\Models\NotificationLog;

/**
 * One delivery channel (email, SMS, WhatsApp). The driver for each channel is chosen in
 * config('temple.messaging'), so a real provider can replace a dummy driver without touching
 * the Notifier. Drivers throw on failure; the queued job records retries and the final outcome.
 */
interface MessageChannel
{
    /**
     * Channel key stored on the delivery log: mail, sms or whatsapp.
     */
    public function name(): string;

    /**
     * Driver key stored on the delivery log (for example "mail" or "dummy").
     */
    public function provider(): string;

    /**
     * Shape the rendered template for this channel (SMS is short, WhatsApp uses light markup).
     *
     * @param  array{subject: string, body: string}  $rendered
     * @return array{subject: string, body: string}
     */
    public function format(array $rendered): array;

    /**
     * Deliver one message to the address and return the provider's message id, if any.
     *
     * @param  array{subject: string, body: string}  $message
     */
    public function deliver(NotificationLog $log, string $address, array $message): ?string;
}
