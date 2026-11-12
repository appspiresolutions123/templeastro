<?php

namespace App\Services\Notifications;

/**
 * Starting copy for every notification template, in English and Telugu. The seeder creates
 * version 1 from it (only where a key and locale has no version yet, so admin edits survive),
 * and the Notifier falls back to it when the database holds no active version.
 *
 * Placeholders use braces, for example {reference}. Booking notices receive name, reference,
 * service, status, time and link; reminders and provider notices receive their own keys.
 */
class TemplateCatalog
{
    /**
     * Subject and body per template key and locale.
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     */
    private const TEMPLATES = [
        'request_received' => [
            'en' => ['We received your request {reference}', "Namaste {name},\n\nThanks for your request for {service} ({reference}). Our team reviews new requests within 24 staffed hours and will send you an exact offer with provider, time and total price.\n\nTrack it here: {link}"],
            'te' => ['మీ అభ్యర్థన {reference} మాకు అందింది', "నమస్తే {name} గారు,\n\n{service} ({reference}) కోసం మీ అభ్యర్థనకు ధన్యవాదాలు. మా బృందం కొత్త అభ్యర్థనలను 24 పని గంటల్లో పరిశీలించి, సేవ అందించేవారు, సమయం, మొత్తం ధరతో కూడిన ఖచ్చితమైన ఆఫర్‌ను పంపుతుంది.\n\nస్థితిని ఇక్కడ చూడండి: {link}"],
        ],
        'offer_issued' => [
            'en' => ['Your offer for {reference} is ready', "Namaste {name},\n\nYour exact offer for {service} is ready: {time}. Review the provider, price and cancellation policy, then accept to pay.\n\n{link}"],
            'te' => ['{reference} కోసం మీ ఆఫర్ సిద్ధంగా ఉంది', "నమస్తే {name} గారు,\n\n{service} కోసం మీ ఖచ్చితమైన ఆఫర్ సిద్ధంగా ఉంది.\nసమయం: {time}\n\nసేవ అందించేవారు, ధర, రద్దు విధానం చూసి, అంగీకరించి చెల్లించండి.\n\n{link}"],
        ],
        'booking_confirmed' => [
            'en' => ['Confirmed: {service} on {time}', "Namaste {name},\n\nPayment verified — {service} ({reference}) is confirmed for {time}. Preparation steps and your receipt are in your account.\n\n{link}"],
            'te' => ['నిర్ధారించబడింది: {service}', "నమస్తే {name} గారు,\n\nచెల్లింపు ధృవీకరించబడింది — {service} ({reference}) నిర్ధారించబడింది.\nసమయం: {time}\n\nసిద్ధం కావాల్సిన విషయాలు, మీ రసీదు మీ ఖాతాలో ఉన్నాయి.\n\n{link}"],
        ],
        'booking_cancelled' => [
            'en' => ['Booking {reference} cancelled', "Namaste {name},\n\n{service} ({reference}) has been cancelled. Any refund status is shown in your account.\n\n{link}"],
            'te' => ['బుకింగ్ {reference} రద్దు చేయబడింది', "నమస్తే {name} గారు,\n\n{service} ({reference}) రద్దు చేయబడింది. రీఫండ్ ఉంటే దాని స్థితి మీ ఖాతాలో కనిపిస్తుంది.\n\n{link}"],
        ],
        'reschedule_proposed' => [
            'en' => ['New time proposed for {reference}', "Namaste {name},\n\nWe found a new time for {service}. Your original appointment stays reserved until you accept.\n\n{link}"],
            'te' => ['{reference} కోసం కొత్త సమయం ప్రతిపాదించబడింది', "నమస్తే {name} గారు,\n\n{service} కోసం మేము కొత్త సమయాన్ని కనుగొన్నాము. మీరు అంగీకరించే వరకు మీ అసలు అపాయింట్‌మెంట్ రిజర్వ్‌లోనే ఉంటుంది.\n\n{link}"],
        ],
        'clarification_requested' => [
            'en' => ['We need a detail for {reference}', "Namaste {name},\n\nTo prepare your offer for {service}, our team needs a little more information.\n\n{link}"],
            'te' => ['{reference} కోసం మాకు ఒక వివరం కావాలి', "నమస్తే {name} గారు,\n\n{service} కోసం మీ ఆఫర్‌ను సిద్ధం చేయడానికి మా బృందానికి మరికొంత సమాచారం కావాలి.\n\n{link}"],
        ],
        'booking_completed' => [
            'en' => ['Thank you — {service} completed', "Namaste {name},\n\n{service} ({reference}) is marked completed. If anything was not right, open a support case from your booking.\n\n{link}"],
            'te' => ['ధన్యవాదాలు — {service} పూర్తయింది', "నమస్తే {name} గారు,\n\n{service} ({reference}) పూర్తయినట్లు నమోదు చేశాము. ఏదైనా సరిగా జరగకపోతే, మీ బుకింగ్ నుండి సహాయ అభ్యర్థనను తెరవండి.\n\n{link}"],
        ],
        'refund_sent' => [
            'en' => ['Refund sent for {reference}', "Namaste {name},\n\nYour refund for {service} ({reference}) has been sent to your original payment method. Banks usually take 5–7 working days to show it.\n\n{link}"],
            'te' => ['{reference} కోసం రీఫండ్ పంపబడింది', "నమస్తే {name} గారు,\n\n{service} ({reference}) కోసం మీ రీఫండ్ మీ అసలు చెల్లింపు పద్ధతికి పంపబడింది. బ్యాంకులో కనిపించడానికి సాధారణంగా 5–7 పని దినాలు పడుతుంది.\n\n{link}"],
        ],
        'request_rejected' => [
            'en' => ['Update on your request {reference}', "Namaste {name},\n\nWe could not offer {service} for your request. You have not been charged. See alternatives in your account.\n\n{link}"],
            'te' => ['మీ అభ్యర్థన {reference} గురించి తాజా సమాచారం', "నమస్తే {name} గారు,\n\nమీ అభ్యర్థనకు {service} అందించలేకపోయాము. మీ నుండి ఎలాంటి చార్జీ తీసుకోలేదు. ప్రత్యామ్నాయాలను మీ ఖాతాలో చూడండి.\n\n{link}"],
        ],
        'reminder_24h' => [
            'en' => ['Reminder: {service} tomorrow', "Namaste {name},\n\nThis is a reminder that {service} ({reference}) is scheduled for {time}. Preparation steps are in your account.\n\n{link}"],
            'te' => ['రిమైండర్: రేపు {service}', "నమస్తే {name} గారు,\n\n{service} ({reference}) రేపు జరగనుంది.\nసమయం: {time}\n\nసిద్ధం కావాల్సిన విషయాలు మీ ఖాతాలో ఉన్నాయి.\n\n{link}"],
        ],
        'reminder_2h' => [
            'en' => ['Starting soon: {service}', "Namaste {name},\n\n{service} ({reference}) starts at {time}. Open your booking for joining or arrival details.\n\n{link}"],
            'te' => ['త్వరలో ప్రారంభం: {service}', "నమస్తే {name} గారు,\n\n{service} ({reference}) త్వరలో ప్రారంభమవుతుంది.\nసమయం: {time}\n\nఆన్‌లైన్‌లో చేరే వివరాలు లేదా రావాల్సిన చోటు కోసం మీ బుకింగ్ తెరవండి.\n\n{link}"],
        ],
        'provider_assignment' => [
            'en' => ['Temple Astro assignment {reference}: {service}', "Namaste {provider},\n\nYou are assigned to {service} ({reference}).\nTime: {time}\nMode: {mode}\nCity: {city}\n\nOur operations team will share anything else you need. Please reply to confirm you can attend."],
            'te' => ['Temple Astro కేటాయింపు {reference}: {service}', "నమస్తే {provider} గారు,\n\nమీకు {service} ({reference}) కేటాయించబడింది.\nసమయం: {time}\nవిధానం: {mode}\nనగరం: {city}\n\nమీకు కావాల్సిన ఇతర వివరాలను మా ఆపరేషన్స్ బృందం పంచుకుంటుంది. మీరు హాజరు కాగలరని నిర్ధారించడానికి దయచేసి ప్రత్యుత్తరం ఇవ్వండి."],
        ],
        'reminder_festival' => [
            'en' => ['Reminder: {festival} is {when}', "Namaste {name},\n\nYou asked us to remind you: {festival} is {when}, {date}.\nRegion: {region}\nConvention: {convention}\n\nCustoms vary by family and region. Read about the observance here: {link}\n\nYou are receiving this because you turned on this reminder. Pause or delete it any time: {manage}"],
            'te' => ['రిమైండర్: {festival} {when}', "నమస్తే {name} గారు,\n\nమీరు కోరిన రిమైండర్: {festival} {when}, {date}.\nప్రాంతం: {region}\nసంప్రదాయం: {convention}\n\nఆచారాలు కుటుంబాన్ని, ప్రాంతాన్ని బట్టి మారుతాయి. ఈ పండుగ గురించి ఇక్కడ చదవండి: {link}\n\nమీరు ఈ రిమైండర్‌ను ఆన్ చేసినందున ఇది మీకు వస్తోంది. ఎప్పుడైనా ఆపవచ్చు లేదా తొలగించవచ్చు: {manage}"],
        ],
        'reminder_panchangam' => [
            'en' => ['Panchangam for {city} · {date}', "Namaste {name},\n\nToday's Panchangam for {city} ({timezone}):\nTithi: {tithi}\nNakshatra: {nakshatra}\nSunrise: {sunrise}\nSunset: {sunset}\nRahu kalam: {rahu_kalam}\n\n{demo_notice}\n\nFull details and sources: {link}\n\nYou are receiving this daily summary because you turned it on. Pause or delete it any time: {manage}"],
            'te' => ['{city} పంచాంగం · {date}', "నమస్తే {name} గారు,\n\n{city} నేటి పంచాంగం ({timezone}):\nతిథి: {tithi}\nనక్షత్రం: {nakshatra}\nసూర్యోదయం: {sunrise}\nసూర్యాస్తమయం: {sunset}\nరాహు కాలం: {rahu_kalam}\n\n{demo_notice}\n\nపూర్తి వివరాలు, ఆధారాలు: {link}\n\nమీరు ఈ రోజువారీ సారాంశాన్ని ఆన్ చేసినందున ఇది మీకు వస్తోంది. ఎప్పుడైనా ఆపవచ్చు లేదా తొలగించవచ్చు: {manage}"],
        ],
        'reminder_family_date' => [
            'en' => ['Reminder: {label} is {when}', "Namaste {name},\n\nYou asked us to remind you: {label} is {when}, {date}.\n{rule}\n\n{link}\n\nPause or delete this reminder any time: {manage}"],
            'te' => ['రిమైండర్: {label} {when}', "నమస్తే {name} గారు,\n\nమీరు కోరిన రిమైండర్: {label} {when}, {date}.\n{rule}\n\n{link}\n\nఈ రిమైండర్‌ను ఎప్పుడైనా ఆపవచ్చు లేదా తొలగించవచ్చు: {manage}"],
        ],
    ];

    /**
     * Every template key in the catalogue.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::TEMPLATES);
    }

    /**
     * Locales with starting copy for a key.
     *
     * @return list<string>
     */
    public static function locales(string $key): array
    {
        return array_keys(self::TEMPLATES[$key] ?? []);
    }

    /**
     * Subject and body for a key in a locale, falling back to English; null for unknown keys.
     *
     * @return array{subject: string, body: string}|null
     */
    public static function get(string $key, string $locale = 'en'): ?array
    {
        $copy = self::TEMPLATES[$key][$locale] ?? self::TEMPLATES[$key]['en'] ?? null;

        return $copy === null ? null : ['subject' => $copy[0], 'body' => $copy[1]];
    }

    /**
     * Render a key's starting copy with placeholder values, or null for unknown keys.
     *
     * @param  array<string, string>  $data
     * @return array{subject: string, body: string}|null
     */
    public static function render(string $key, string $locale, array $data): ?array
    {
        $copy = self::get($key, $locale);

        if ($copy === null) {
            return null;
        }

        $replace = collect($data)->mapWithKeys(fn ($value, $name) => ['{'.$name.'}' => (string) $value])->all();

        return ['subject' => strtr($copy['subject'], $replace), 'body' => strtr($copy['body'], $replace)];
    }
}
