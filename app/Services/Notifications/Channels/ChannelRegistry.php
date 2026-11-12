<?php

namespace App\Services\Notifications\Channels;

use InvalidArgumentException;

/**
 * Resolves the configured driver for a channel (config temple.messaging.{channel}).
 */
class ChannelRegistry
{
    public const MAIL = 'mail';

    public const SMS = 'sms';

    public const WHATSAPP = 'whatsapp';

    /**
     * Every channel, in display order.
     *
     * @var list<string>
     */
    public const CHANNELS = [self::MAIL, self::SMS, self::WHATSAPP];

    /**
     * Human readable channel labels.
     *
     * @var array<string, string>
     */
    public const LABELS = [self::MAIL => 'Email', self::SMS => 'SMS', self::WHATSAPP => 'WhatsApp'];

    /**
     * The driver instance for a channel.
     */
    public function for(string $channel): MessageChannel
    {
        $driver = (string) config("temple.messaging.{$channel}");
        $class = config("temple.messaging.drivers.{$channel}.{$driver}");

        if (! is_string($class) || ! is_a($class, MessageChannel::class, true)) {
            throw new InvalidArgumentException("No messaging driver [{$driver}] is configured for the [{$channel}] channel.");
        }

        return app($class);
    }
}
