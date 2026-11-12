<?php

namespace App\Services\Notifications;

use App\Enums\DeliveryMode;
use App\Jobs\SendNotification;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Provider;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\Channels\ChannelRegistry;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Versioned service notices with a delivery log. Delivery runs on the queue with
 * retries (SendNotification); failure never changes booking state and surfaces to
 * operators instead (REQ AD04, AC 12).
 *
 * A notice to a devotee goes out by email and on every phone channel they opted in to
 * (MessagingPreferences). Each channel gets its own log row holding the rendered message,
 * which the admin outbox and the non-production dev inbox display.
 */
class Notifier
{
    use Localizable;

    /**
     * Template key for devotee sign-in codes.
     */
    public const LOGIN_CODE = 'login_code';

    /**
     * Template key for new-email verification codes.
     */
    public const EMAIL_CHANGE_CODE = 'email_change_code';

    /**
     * Shown in stored copies instead of a one-time code (production only).
     */
    private const MASKED_SECRET = '••••••';

    /**
     * Create a new notifier.
     */
    public function __construct(private MessagingPreferences $preferences, private ChannelRegistry $channels) {}

    /**
     * Template key for the controlled provider assignment notice.
     */
    public const PROVIDER_ASSIGNMENT = 'provider_assignment';

    /**
     * Template key for the provider notice when a confirmed booking moves or is cancelled.
     */
    public const PROVIDER_UPDATE = 'provider_update';

    /**
     * Send a booking notice using a template key. A confirmation also sends the
     * controlled provider notice when it applies.
     */
    public function bookingNotice(Booking $booking, string $templateKey): ?NotificationLog
    {
        $booking->loadMissing('user', 'service');
        $user = $booking->user;

        if ($user === null) {
            return null;
        }

        $locale = self::localeOf($user);

        // Placeholder values (service title, status, time) are written in the devotee's language.
        $data = $this->withLocale($locale, fn (): array => [
            'name' => $user->name,
            'reference' => $booking->reference,
            'service' => (string) ($booking->service->translated('title') ?? $booking->service->title),
            'status' => __($booking->status->label()),
            'time' => $this->bookingTime($booking, $booking->timezone),
            'link' => url('/'.$locale.'/account/bookings/'.$booking->id),
        ]);

        $log = $this->send($user, $templateKey, $data, $booking->id);

        if ($templateKey === 'booking_confirmed') {
            $this->providerAssignment($booking);
        }

        return $log;
    }

    /**
     * The language a user reads notices in (their saved preference, English by default).
     */
    public static function localeOf(?User $user): string
    {
        $locale = (string) ($user?->preferred_locale ?: 'en');

        return array_key_exists($locale, (array) config('temple.locales', ['en' => []])) ? $locale : 'en';
    }

    /**
     * Email the assigned provider's private contact address the least data needed to
     * attend: service, time (IST), mode and city. Never birth details, address or phone.
     * Sent once per booking and provider; skipped when disabled, unconsented or without email.
     */
    public function providerAssignment(Booking $booking): ?NotificationLog
    {
        $booking->loadMissing('service', 'city', 'assignedProvider');
        $provider = $booking->assignedProvider;

        if (! (bool) Setting::get('notifications.provider_assignment', true) || $provider === null
            || blank($provider->contact_email) || $provider->consent_recorded_at === null) {
            return null;
        }

        $destination = $this->maskEmail((string) $provider->contact_email);

        $alreadySent = NotificationLog::query()
            ->where('booking_id', $booking->id)
            ->where('template', self::PROVIDER_ASSIGNMENT)
            ->where('destination', $destination)
            ->where('status', '!=', 'failed')
            ->exists();

        if ($alreadySent) {
            return null;
        }

        $locale = self::localeOf($provider->user);
        [$rendered, $version] = $this->render(self::PROVIDER_ASSIGNMENT, $locale, $this->withLocale($locale, fn (): array => $this->providerData($booking, $provider)));

        return $this->dispatch(ChannelRegistry::MAIL, null, (string) $provider->contact_email, $destination, self::PROVIDER_ASSIGNMENT, $version, $rendered, $booking->id);
    }

    /**
     * Tell a provider who already received the assignment notice that the confirmed booking moved
     * to a new time or was cancelled, with the same least data (service, time, mode, city). Written
     * in the provider's portal language; skipped when disabled, unconsented or without email.
     *
     * @param  'rescheduled'|'cancelled'  $change
     */
    public function providerUpdate(Booking $booking, string $change, ?Provider $provider = null): ?NotificationLog
    {
        $booking->loadMissing('service', 'city', 'assignedProvider');
        $provider ??= $booking->assignedProvider;

        if (! (bool) Setting::get('notifications.provider_assignment', true) || $provider === null
            || blank($provider->contact_email) || $provider->consent_recorded_at === null) {
            return null;
        }

        $locale = self::localeOf($provider->user);
        $data = $this->withLocale($locale, fn (): array => $this->providerData($booking, $provider));
        $line = fn (string $text): string => __($text, $data, $locale);

        $rendered = $change === 'cancelled'
            ? [
                'subject' => $line('Temple Astro booking :reference cancelled'),
                'body' => implode("\n", [
                    $line('Namaste :provider,'),
                    '',
                    $line(':service (:reference) on :time has been cancelled.'),
                    $line('The time is free in your calendar again. No action is needed.'),
                ]),
            ]
            : [
                'subject' => $line('Temple Astro booking :reference moved to a new time'),
                'body' => implode("\n", [
                    $line('Namaste :provider,'),
                    '',
                    $line(':service (:reference) has moved to a new time.'),
                    $line('New time: :time'),
                    $line('Mode: :mode'),
                    $line('City: :city'),
                    '',
                    $line('Please open the partner portal and acknowledge the new time.'),
                ]),
            ];

        return $this->dispatch(ChannelRegistry::MAIL, null, (string) $provider->contact_email, $this->maskEmail((string) $provider->contact_email), self::PROVIDER_UPDATE, 0, $rendered, $booking->id);
    }

    /**
     * Render and send a template to a user on email plus each opted-in phone channel.
     * Returns the email delivery log.
     *
     * @param  array<string, string>  $data
     */
    public function send(User $user, string $templateKey, array $data, ?string $bookingId = null): NotificationLog
    {
        [$rendered, $version] = $this->render($templateKey, self::localeOf($user), $data);
        $mailLog = null;

        foreach ($this->preferences->channelsFor($user) as $channel) {
            if ($channel === ChannelRegistry::MAIL) {
                $mailLog = $this->dispatch($channel, $user, $user->email, $user->maskedEmail(), $templateKey, $version, $rendered, $bookingId);

                continue;
            }

            // An optional channel that is misconfigured is reported and never blocks the notice.
            try {
                $this->dispatch($channel, $user, (string) MessagingPreferences::normalizePhone($user->phone), MessagingPreferences::maskPhone((string) $user->phone), $templateKey, $version, $rendered, $bookingId);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $mailLog;
    }

    /**
     * Email a devotee sign-in code immediately. Outside production the outbox shows the code;
     * in production the stored copy is redacted.
     */
    public function loginCode(string $email, string $code, int $minutes): NotificationLog
    {
        $user = User::query()->where('email', $email)->first();

        return $this->dispatch(ChannelRegistry::MAIL, $user, $email, $this->maskEmail($email), self::LOGIN_CODE, 0, [
            'subject' => __('Your Temple Astro sign-in code: :code', ['code' => $code]),
            'body' => __('Use :code to sign in. It expires in :minutes minutes. If you did not ask for this, ignore this email.', ['code' => $code, 'minutes' => $minutes]),
        ], null, [$code], true);
    }

    /**
     * Email a verification code to a devotee's new address immediately (sensitive, like sign-in codes).
     */
    public function emailChangeCode(User $user, string $newEmail, string $code, int $minutes): NotificationLog
    {
        return $this->dispatch(ChannelRegistry::MAIL, $user, $newEmail, $this->maskEmail($newEmail), self::EMAIL_CHANGE_CODE, 0, [
            'subject' => __('Confirm your new Temple Astro email: :code', ['code' => $code]),
            'body' => __('Use :code to confirm this address for your Temple Astro account. It expires in :minutes minutes. If you did not ask for this, ignore this email.', ['code' => $code, 'minutes' => $minutes]),
        ], null, [$code], true);
    }

    /**
     * Send an already written email immediately (account security notices), recording it.
     *
     * @param  array{subject: string, body: string}  $rendered
     */
    public function direct(?User $user, string $email, string $templateKey, array $rendered): NotificationLog
    {
        return $this->dispatch(ChannelRegistry::MAIL, $user, $email, $this->maskEmail($email), $templateKey, 0, $rendered, null, [], true);
    }

    /**
     * Render a template (or its fallback) for a locale.
     *
     * @param  array<string, string>  $data
     * @return array{0: array{subject: string, body: string}, 1: int}
     */
    private function render(string $templateKey, string $locale, array $data): array
    {
        $template = NotificationTemplate::active($templateKey, $locale);

        // An active version in the requested language wins; a catalogue translation beats an
        // English-only database version so a Telugu reader never gets English by accident.
        if ($template !== null && ($template->locale === $locale || ! in_array($locale, TemplateCatalog::locales($templateKey), true))) {
            return [$template->render($data), $template->version];
        }

        return [$this->fallback($templateKey, $locale, $data), 0];
    }

    /**
     * Create the log row with the rendered message for the channel and deliver it.
     *
     * @param  array{subject: string, body: string}  $rendered
     * @param  list<string>  $secrets  One-time codes inside the message (redacted from production logs).
     */
    private function dispatch(string $channel, ?User $user, string $address, string $destination, string $templateKey, int $version, array $rendered, ?string $bookingId, array $secrets = [], bool $immediately = false): NotificationLog
    {
        $driver = $this->channels->for($channel);
        $message = $driver->format($rendered);
        $stored = $secrets !== [] && ! NotificationLog::revealsSecrets()
            ? array_map(fn (string $text): string => str_replace($secrets, self::MASKED_SECRET, $text), $message)
            : $message;

        $log = NotificationLog::create([
            'user_id' => $user?->id,
            'booking_id' => $bookingId,
            'channel' => $channel,
            'template' => $templateKey,
            'template_version' => $version,
            'destination' => $destination,
            'subject' => $stored['subject'],
            'body' => $stored['body'],
            'recipient_hash' => NotificationLog::recipientHash($address),
            'is_sensitive' => $secrets !== [],
            'provider' => $driver->provider(),
            'status' => 'queued',
        ]);

        $this->deliver($log, $address, $message, $immediately);

        return $log;
    }

    /**
     * Queue delivery (or deliver now for codes the devotee is waiting for). A failure is recorded
     * on the log and reported here; it never interrupts the caller.
     *
     * @param  array{subject: string, body: string}  $rendered
     */
    public function deliver(NotificationLog $log, string $email, array $rendered, bool $immediately = false): void
    {
        try {
            if ($immediately) {
                SendNotification::dispatchSync($log, $email, $rendered);
            } else {
                SendNotification::dispatch($log, $email, $rendered);
            }
        } catch (Throwable $exception) {
            if ($immediately) {
                $log->refresh()->update(['status' => 'failed', 'last_error' => mb_substr($exception->getMessage(), 0, 500)]);
            }

            report($exception);
        }
    }

    /**
     * Placeholder data for the provider notice.
     *
     * @return array<string, string>
     */
    private function providerData(Booking $booking, Provider $provider): array
    {
        return [
            'provider' => $provider->name,
            'reference' => $booking->reference,
            'service' => $booking->service->title,
            'time' => $this->bookingTime($booking, 'Asia/Kolkata'),
            'mode' => $booking->mode ? (DeliveryMode::tryFrom($booking->mode)?->label() ?? $booking->mode) : __('to be confirmed'),
            'city' => $booking->city?->name ?? __('Online'),
        ];
    }

    /**
     * Scheduled time in a timezone, or "to be confirmed".
     */
    private function bookingTime(Booking $booking, string $timezone): string
    {
        // Before confirmation the time is the one in the open offer or proposal.
        $start = ($booking->scheduled_start ?? $booking->openQuote()?->starts_at)?->copy()->setTimezone($timezone);

        if ($start === null) {
            return __('to be confirmed');
        }

        $zone = $timezone === 'Asia/Kolkata' ? 'IST' : $timezone;

        return $start->locale(app()->getLocale())->translatedFormat('D j M Y, g:i A').' ('.$zone.')';
    }

    /**
     * Catalogue copy when no template is active, or a generic update notice for unknown keys.
     *
     * @param  array<string, string>  $data
     * @return array{subject: string, body: string}
     */
    private function fallback(string $templateKey, string $locale, array $data): array
    {
        return TemplateCatalog::render($templateKey, $locale, $data) ?? $this->withLocale($locale, fn (): array => [
            'subject' => __('Update on your Temple Astro request :reference', ['reference' => $data['reference'] ?? '']),
            'body' => __('Hello :name, there is an update on your request. Open your account to see the next step: :link', [
                'name' => $data['name'] ?? '',
                'link' => $data['link'] ?? '',
            ]),
        ]);
    }

    /**
     * Mask an email for the delivery log.
     */
    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email), 2, '');

        return mb_substr($local, 0, 2).str_repeat('•', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }
}
