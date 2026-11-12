<?php

use App\Enums\BookingStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\Refund;
use App\Models\SupportCase;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CitySeeder;
use Database\Seeders\DemoBookingSeeder;
use Database\Seeders\DevoteeSeeder;
use Database\Seeders\PolicySeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\StaffSeeder;

test('demo bookings reach every operational state through the domain services', function () {
    $this->seed([CitySeeder::class, StaffSeeder::class, DevoteeSeeder::class, PolicySeeder::class, SettingSeeder::class, CatalogSeeder::class, DemoBookingSeeder::class]);

    $statuses = Booking::query()->pluck('status')->map->value->unique()->values()->all();

    expect($statuses)->toContain(
        BookingStatus::Submitted->value,
        BookingStatus::UnderReview->value,
        BookingStatus::AwaitingClarification->value,
        BookingStatus::OfferIssued->value,
        BookingStatus::AwaitingPayment->value,
        BookingStatus::Confirmed->value,
        BookingStatus::Completed->value,
        BookingStatus::Cancelled->value,
        BookingStatus::PaidNeedsResolution->value,
        BookingStatus::RescheduleRequested->value,
        BookingStatus::FulfilmentException->value,
    );

    $confirmed = Booking::query()->where('status', BookingStatus::Confirmed)->first();
    expect($confirmed->capturedPayment())->not->toBeNull()
        ->and($confirmed->holds()->where('status', 'committed')->exists())->toBeTrue()
        ->and($confirmed->events()->count())->toBeGreaterThan(3);

    $operator = User::where('email', 'operator@templeastro.test')->first();
    expect(Refund::query()->where('status', RefundStatus::Requested)->where('requested_by', $operator->id)->exists())->toBeTrue()
        ->and(Refund::query()->where('status', RefundStatus::Succeeded)->exists())->toBeTrue()
        ->and(NotificationLog::query()->where('status', 'failed')->exists())->toBeTrue()
        ->and(SupportCase::query()->where('priority', 'urgent')->exists())->toBeTrue();

    $this->seed(DemoBookingSeeder::class);
    expect(Booking::query()->where('submission_key', 'like', 'demo-%')->count())->toBe(14);
});
