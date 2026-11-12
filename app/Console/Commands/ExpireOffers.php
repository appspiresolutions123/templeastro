<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Models\Booking;
use App\Models\Quote;
use App\Services\Bookings\BookingWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookings:expire-offers')]
#[Description('Expire unaccepted offers and return unpaid accepted offers to review (no charge is ever made)')]
class ExpireOffers extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BookingWorkflow $workflow): int
    {
        $expired = Quote::query()->where('status', QuoteStatus::Issued)->where('expires_at', '<', now())->get();

        foreach ($expired as $quote) {
            $quote->update(['status' => QuoteStatus::Expired]);
            $booking = $quote->booking;

            if ($booking->status === BookingStatus::OfferIssued && $booking->openQuote() === null) {
                $workflow->transition($booking, BookingStatus::Expired, null, __('The offer expired without being accepted. You were not charged — send a new request any time.'));
            }
        }

        $unpaid = Booking::query()->where('status', BookingStatus::AwaitingPayment)->get()
            ->filter(fn (Booking $booking) => $booking->acceptedQuote?->expires_at?->isPast()
                && ! $booking->payments()->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending, PaymentStatus::Captured])->exists());

        foreach ($unpaid as $booking) {
            $workflow->transition($booking, BookingStatus::UnderReview, null, __('The accepted offer expired before payment. Our team will refresh it — you have not been charged.'));
        }

        $this->info("Expired {$expired->count()} offer(s); returned {$unpaid->count()} unpaid booking(s) to review.");

        return self::SUCCESS;
    }
}
