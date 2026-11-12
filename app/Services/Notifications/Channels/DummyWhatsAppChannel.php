<?php

namespace App\Services\Notifications\Channels;

/**
 * Dummy WhatsApp gateway: the subject in bold (WhatsApp markup) above the full body.
 */
class DummyWhatsAppChannel extends DummyChannel
{
    public function name(): string
    {
        return 'whatsapp';
    }

    /**
     * WhatsApp text with a bold heading.
     *
     * @param  array{subject: string, body: string}  $rendered
     * @return array{subject: string, body: string}
     */
    public function format(array $rendered): array
    {
        return [
            'subject' => $rendered['subject'],
            'body' => '*'.str_replace('*', '', $rendered['subject'])."*\n\n".$this->compact($rendered['body']),
        ];
    }
}
