<?php

use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\Payments\SandboxGateway;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CitySeeder;
use Database\Seeders\DevoteeSeeder;
use Database\Seeders\PartnerSeeder;
use Database\Seeders\PolicySeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\StaffSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Shared fixtures for the cross-role journey tests (loaded with require_once by each test file).
 * Journeys run against the real demo seed (staff, devotees, catalog and partner logins) and are
 * driven through HTTP routes so they catch wiring bugs between the public, account, partner and
 * admin areas.
 */

if (! function_exists('seedJourneyWorld')) {
    /**
     * Seed the demo world every journey starts from, plus any extra seeders.
     *
     * @param  list<class-string>  $extra
     */
    function seedJourneyWorld(array $extra = []): void
    {
        test()->withoutVite();
        test()->seed([
            CitySeeder::class,
            StaffSeeder::class,
            DevoteeSeeder::class,
            PolicySeeder::class,
            SettingSeeder::class,
            CatalogSeeder::class,
            PartnerSeeder::class,
            ...$extra,
        ]);
    }

    /**
     * A seeded demo account by the local part of its email (admin, pandit, travel...).
     */
    function demoUser(string $login): User
    {
        return User::query()->where('email', $login.'@templeastro.test')->firstOrFail();
    }

    /**
     * Inertia props of the last rendered page.
     *
     * @return array<string, mixed>
     */
    function pageProps(TestResponse $response): array
    {
        return $response->viewData('page')['props'];
    }

    /**
     * Accept the open offer as the booking owner and pay it through the sandbox gateway's signed
     * webhook. Returns the captured attempt.
     */
    function payOpenOffer(Booking $booking): PaymentAttempt
    {
        return captureSandboxPayment(acceptOpenOffer($booking));
    }

    /**
     * Accept the open offer at checkout as the booking owner; returns the pending gateway attempt.
     */
    function acceptOpenOffer(Booking $booking): PaymentAttempt
    {
        $booking->refresh();

        test()->actingAs($booking->user)
            ->post('/'.($booking->user->preferred_locale ?: 'en')."/checkout/{$booking->id}", [
                'quote_id' => $booking->openQuote()?->id,
                'accept' => true,
            ])
            ->assertRedirectContains('/sandbox-gateway/order_');

        return $booking->payments()->where('status', PaymentStatus::Pending)->latest('id')->firstOrFail();
    }

    /**
     * Deliver a signed "payment.captured" sandbox webhook for a pending attempt.
     */
    function captureSandboxPayment(PaymentAttempt $attempt): PaymentAttempt
    {
        $eventId = 'evt_'.Str::lower(Str::random(12));
        $raw = (string) json_encode(['event_id' => $eventId, 'type' => 'payment.captured', 'payload' => [
            'order_id' => $attempt->gateway_order_id,
            'payment_id' => 'pay_'.$eventId,
            'method' => 'upi',
            'amount' => $attempt->amount_minor,
        ]]);

        test()->call('POST', '/webhooks/payments/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => SandboxGateway::sign($raw),
        ], $raw)->assertSuccessful();

        return $attempt->refresh();
    }

    /**
     * Templates of the notices sent for a booking, oldest first, optionally to one destination.
     *
     * @return list<string>
     */
    function bookingTemplates(Booking $booking, ?string $channel = 'mail'): array
    {
        return NotificationLog::query()
            ->where('booking_id', $booking->id)
            ->when($channel, fn ($q) => $q->where('channel', $channel))
            ->orderBy('id')
            ->pluck('template')
            ->all();
    }
}
