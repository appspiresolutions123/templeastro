<?php

namespace App\Providers;

use App\Enums\BookingStatus;
use App\Enums\ServiceDomain;
use App\Models\Booking;
use App\Services\Pilgrimage\TripSeats;
use Illuminate\Support\ServiceProvider;

/**
 * Pilgrimage & travel module wiring: departure seats follow the trip booking lifecycle
 * without changing the shared booking, quote or payment services.
 */
class PilgrimageServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Booking::updating(function (Booking $booking): void {
            if ($booking->domain === ServiceDomain::Pilgrimage && $booking->isDirty('status') && $booking->status === BookingStatus::AwaitingPayment) {
                app(TripSeats::class)->guardAcceptance($booking);
            }

            // An accepted reschedule proposal (new accepted quote) moves the party's seats to the
            // proposed departure in the same transaction; a refusal rolls the acceptance back.
            if ($booking->domain === ServiceDomain::Pilgrimage
                && $booking->isDirty('status')
                && $booking->status === BookingStatus::Confirmed
                && $booking->getOriginal('status') === BookingStatus::RescheduleRequested
                && $booking->isDirty('accepted_quote_id')) {
                app(TripSeats::class)->moveForReschedule($booking);
            }
        });

        Booking::updated(function (Booking $booking): void {
            if ($booking->domain === ServiceDomain::Pilgrimage && $booking->wasChanged('status')) {
                app(TripSeats::class)->handleStatusChange($booking);
            }
        });
    }
}
