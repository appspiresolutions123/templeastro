<?php

namespace App\Services\Bookings;

use App\Models\BookingEvent;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Booking timeline text in the reader's language. Status changes and notices are written by
 * whoever acted (a Telugu-speaking operator, an English devotee, the system), so the stored
 * sentence is in the actor's language. When the sentence is one of the known timeline messages
 * its translation key and placeholder values are kept in the event meta, and the timeline is
 * rendered again in the viewer's locale at display time.
 *
 * Rows written before keys were stored are recognised by matching the stored sentence against
 * every supported language, so old entries are translated too. Free text (a reason typed by
 * staff, a devotee's message) stays exactly as written.
 */
class TimelineMessages
{
    /**
     * Known timeline sentences (English source keys). A list entry is a sentence made of several
     * keys joined by a space, tried before single keys so the longest match wins.
     *
     * @var list<string|list<string>>
     */
    public const MESSAGES = [
        ['We could not offer this service for your request: :reason', 'Alternatives: :alternatives', 'You have not been charged.'],
        ['We could not offer this service for your request: :reason', 'You have not been charged.'],
        'A new time was proposed. Review and accept it to move your booking.',
        'A payment attempt failed: :reason No money was taken.',
        'A revised offer replaced the previous one.',
        'Meeting details added. Open your booking to see how to join.',
        'Our support team cancelled this booking at your request. Estimated refund: :amount.',
        'Our support team withdrew this request at your request.',
        'Our support team recorded your cancellation request (case :case). An operator will confirm the outcome and any refund.',
        'Our support team recorded your reschedule request (case :case). An operator will confirm a new time.',
        'Our team started reviewing your request.',
        'Our team is reviewing your request.',
        'Our team started reviewing your trip request.',
        'Payment received but the reserved time was no longer available. Our team will rebook or refund you — please do not pay again.',
        'Payment verified. Your booking is confirmed.',
        'Pooja at :temple requested with this trip (:reference).',
        'Refund :ref of :amount sent to your original payment method.',
        'Refund :ref requested for review.',
        'Request submitted. Our team reviews new requests within 24 staffed hours.',
        'That departure no longer has enough seats for your group. Your original departure is still confirmed.',
        'That time was just taken. Your original appointment is still confirmed.',
        'The offer expired before payment. Our team will refresh it — you have not been charged.',
        'The proposed departure no longer had enough seats when you accepted it. Your original departure is unchanged.',
        'The proposed time was taken before you accepted it. Your original appointment is unchanged.',
        'The provider could not attend (:reason). A full refund has been requested; you may also ask us for an alternative.',
        'The provider could not attend. Our team is arranging an alternative or a refund under the accepted policy.',
        'The trip operator started reviewing your request.',
        'Trip request submitted. The operator and our team review it and send an exact offer.',
        'We could not keep your appointment time, so this booking is cancelled and a full refund has been requested.',
        'We need a few more details: :message',
        'We recorded that the appointment could not go ahead because nobody was available to attend. Contact support if this is not right.',
        'You accepted offer v:version.',
        'You asked to move this booking to :date (:window). Your current time stays reserved until a new one is confirmed.',
        'You cancelled this booking. Estimated refund: :amount.',
        'You sent the requested details. Our team is reviewing them.',
        'You withdrew this request.',
        'Your booking is confirmed for the new time you agreed with our team.',
        'Your booking moved to the new time.',
        'Your exact offer is ready for review.',
        'Your service has started.',
        'Your service was marked completed. If anything was not right, open a support case from this booking.',
    ];

    /**
     * Compiled patterns per locale.
     *
     * @var array<string, list<array{keys: list<string>, pattern: string, names: list<string>}>>
     */
    private static array $patterns = [];

    /**
     * The translation keys and placeholder values behind a stored sentence, or null for free text.
     *
     * @return array{keys: list<string>, params: array<string, string>}|null
     */
    public function capture(?string $message, ?string $locale = null): ?array
    {
        if ($message === null || trim($message) === '') {
            return null;
        }

        $locales = array_values(array_unique(array_filter([$locale ?? app()->getLocale(), ...array_keys((array) config('temple.locales', ['en' => []]))])));

        foreach ($locales as $candidate) {
            foreach ($this->patterns($candidate) as $entry) {
                if (preg_match($entry['pattern'], trim($message), $matches) !== 1) {
                    continue;
                }

                $params = [];

                foreach ($entry['names'] as $index => $name) {
                    $params[$name] ??= trim($matches[$index + 1]);
                }

                return ['keys' => $entry['keys'], 'params' => $params];
            }
        }

        return null;
    }

    /**
     * Meta to store with a new event so the sentence can be rendered in any language later.
     *
     * @return array<string, mixed>
     */
    public function meta(?string $message): array
    {
        $captured = $this->capture($message);

        return $captured === null ? [] : ['text' => $captured];
    }

    /**
     * The event's message in a locale (the viewer's by default).
     */
    public function localize(BookingEvent $event, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $text = $event->meta['text'] ?? null;

        if (! is_array($text) || ! isset($text['keys']) || ! is_array($text['keys'])) {
            $text = $this->capture($event->message);
        }

        if ($text === null) {
            return $event->message;
        }

        $params = $this->localizeParams(array_map('strval', (array) ($text['params'] ?? [])), $locale);

        return collect($text['keys'])
            ->map(fn (string $key): string => (string) __($key, $params, $locale))
            ->implode(' ');
    }

    /**
     * Placeholder values that are themselves words: a requested day ("23 Nov 2026") and a time
     * window ("morning") are shown in the reader's language; anything else stays as written.
     *
     * @param  array<string, string>  $params
     * @return array<string, string>
     */
    private function localizeParams(array $params, string $locale): array
    {
        if (isset($params['window']) && in_array(strtolower($params['window']), ['morning', 'afternoon', 'evening'], true)) {
            $params['window'] = (string) __(ucfirst(strtolower($params['window'])), [], $locale);
        }

        if (isset($params['date']) && preg_match('/^\d{1,2} [A-Za-z]{3} \d{4}$/', $params['date']) === 1) {
            try {
                $params['date'] = Carbon::createFromFormat('j M Y', $params['date'])->locale($locale)->translatedFormat('j M Y');
            } catch (Throwable) {
                // Not a date after all: keep the value as written.
            }
        }

        return $params;
    }

    /**
     * Patterns that recognise each known sentence as written in a locale.
     *
     * @return list<array{keys: list<string>, pattern: string, names: list<string>}>
     */
    private function patterns(string $locale): array
    {
        return self::$patterns[$locale] ??= collect(self::MESSAGES)
            ->map(function (string|array $entry) use ($locale): array {
                $keys = (array) $entry;
                $names = [];
                $parts = [];

                foreach ($keys as $key) {
                    $line = (string) __($key, [], $locale);
                    $pieces = preg_split('/:([a-z_]+)/', $line, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$line];
                    $regex = '';

                    foreach ($pieces as $index => $piece) {
                        if ($index % 2 === 1) {
                            $names[] = $piece;
                            $regex .= '(.*?)';
                        } else {
                            $regex .= preg_quote($piece, '/');
                        }
                    }

                    $parts[] = $regex;
                }

                return ['keys' => $keys, 'pattern' => '/^'.implode('\s+', $parts).'$/su', 'names' => $names];
            })
            ->all();
    }
}
