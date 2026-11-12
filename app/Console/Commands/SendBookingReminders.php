<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Notifications\Notifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookings:send-reminders')]
#[Description('Send 24-hour and 2-hour reminders for confirmed bookings, once each per scheduled time')]
class SendBookingReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(Notifier $notifier, BookingWorkflow $workflow): int
    {
        $sent = 0;

        $bookings = Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->whereNotNull('scheduled_start')
            ->where('scheduled_start', '>', now())
            ->where('scheduled_start', '<=', now()->addHours(24))
            ->with(['events' => fn ($q) => $q->where('type', 'reminder')])
            ->get();

        foreach ($bookings as $booking) {
            $window = $booking->scheduled_start->lte(now()->addHours(2)) ? '2h' : '24h';
            $scheduledFor = $booking->scheduled_start->toIso8601String();

            $alreadySent = $booking->events->contains(fn ($event) => ($event->meta['window'] ?? null) === $window
                && ($event->meta['scheduled_start'] ?? null) === $scheduledFor);

            if ($alreadySent) {
                continue;
            }

            $log = $notifier->bookingNotice($booking, 'reminder_'.$window);

            $event = $workflow->log($booking, null, null, null, "Reminder ({$window} before) queued for the devotee.", 'internal', 'reminder');
            $event->update(['meta' => ['window' => $window, 'scheduled_start' => $scheduledFor, 'notification_log_id' => $log?->id]]);
            $sent++;
        }

        $this->info("Queued {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
