<?php

namespace App\Services\Notifications\Channels;

/**
 * Dummy SMS gateway: plain text, subject first, trimmed to a few concatenated segments.
 */
class DummySmsChannel extends DummyChannel
{
    public function name(): string
    {
        return 'sms';
    }

    /**
     * SMS text: "Temple Astro: <subject>" followed by the body, within the configured length.
     *
     * @param  array{subject: string, body: string}  $rendered
     * @return array{subject: string, body: string}
     */
    public function format(array $rendered): array
    {
        $text = 'Temple Astro: '.$rendered['subject']."\n".$this->compact($rendered['body']);

        return [
            'subject' => $rendered['subject'],
            'body' => mb_strimwidth($text, 0, (int) config('temple.messaging.sms_max_length', 459), '…'),
        ];
    }
}
