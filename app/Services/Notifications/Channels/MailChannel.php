<?php

namespace App\Services\Notifications\Channels;

use App\Mail\TemplateMail;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Mail;

/**
 * Email through Laravel's mailer (MAIL_MAILER=log locally, so nothing leaves the machine).
 */
class MailChannel implements MessageChannel
{
    public function name(): string
    {
        return 'mail';
    }

    public function provider(): string
    {
        return 'mail';
    }

    /**
     * Email keeps the template as written.
     *
     * @param  array{subject: string, body: string}  $rendered
     * @return array{subject: string, body: string}
     */
    public function format(array $rendered): array
    {
        return $rendered;
    }

    /**
     * Send the email.
     *
     * @param  array{subject: string, body: string}  $message
     */
    public function deliver(NotificationLog $log, string $address, array $message): ?string
    {
        Mail::to($address)->send(new TemplateMail($message['subject'], $message['body']));

        return null;
    }
}
