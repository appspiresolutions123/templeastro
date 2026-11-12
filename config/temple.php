<?php

use App\Services\Notifications\Channels\DummySmsChannel;
use App\Services\Notifications\Channels\DummyWhatsAppChannel;
use App\Services\Notifications\Channels\MailChannel;

return [

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    |
    | Every public route is prefixed with a supported locale (PRD section 03).
    |
    */

    'locales' => [
        'en' => ['label' => 'English', 'native' => 'English'],
        'te' => ['label' => 'Telugu', 'native' => 'తెలుగు'],
    ],

    'default_locale' => 'en',

    'default_city' => env('TEMPLE_DEFAULT_CITY', 'hyderabad'),

    /*
    |--------------------------------------------------------------------------
    | Staff security
    |--------------------------------------------------------------------------
    |
    | Production requires confirmed two-factor authentication for every staff
    | account (REQ 04). Local demos may relax it; the admin shows a warning.
    |
    */

    'admin_requires_mfa' => (bool) env('ADMIN_REQUIRE_MFA', env('APP_ENV') === 'production'),

    'support' => [
        'email' => env('SUPPORT_EMAIL', 'care@templeastro.test'),
        'hours' => 'Mon–Sat, 8:00 AM – 8:00 PM IST',
        'urgent_phone' => env('SUPPORT_URGENT_PHONE'),
    ],

    'draft_ttl_hours' => 24,

    /*
    |--------------------------------------------------------------------------
    | Refund approval limits
    |--------------------------------------------------------------------------
    |
    | Finance approvers may approve refunds up to this amount (in paise). Larger
    | refunds need a super admin ("approve refunds within delegated limits").
    |
    */

    'refunds' => [
        'approval_limit_minor' => (int) env('REFUND_APPROVAL_LIMIT_MINOR', 2500000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Messaging channels
    |--------------------------------------------------------------------------
    |
    | The driver used for each delivery channel. Email goes through Laravel's
    | mailer (MAIL_MAILER). SMS and WhatsApp use dummy drivers that never leave
    | the machine: they only keep the rendered message on the delivery log. A
    | real provider is added as another driver class and selected here.
    |
    */

    'messaging' => [
        'mail' => env('MESSAGING_MAIL_DRIVER', 'mail'),
        'sms' => env('MESSAGING_SMS_DRIVER', 'dummy'),
        'whatsapp' => env('MESSAGING_WHATSAPP_DRIVER', 'dummy'),

        'drivers' => [
            'mail' => [
                'mail' => MailChannel::class,
            ],
            'sms' => [
                'dummy' => DummySmsChannel::class,
            ],
            'whatsapp' => [
                'dummy' => DummyWhatsAppChannel::class,
            ],
        ],

        // Longest SMS body kept by the SMS channel (about three concatenated segments).
        'sms_max_length' => 459,
    ],

    /*
    |--------------------------------------------------------------------------
    | Calculated (demo) Panchangam
    |--------------------------------------------------------------------------
    |
    | Days ahead covered by the seeder and panchangam:generate. Calculated days
    | only fill gaps; reviewed manual or imported records are never replaced.
    |
    */

    'panchangam' => [
        'seed_days' => (int) env('PANCHANGAM_SEED_DAYS', 365),
    ],

];
