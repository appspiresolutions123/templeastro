<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\CaseCategory;
use App\Enums\CaseStatus;
use App\Enums\QuoteStatus;
use App\Models\Booking;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\SupportCase;
use App\Services\Bookings\BookingWorkflow;
use App\Support\StaffedHours;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

#[Signature('bookings:escalate')]
#[Description('Escalate overdue reviews, offers about to expire and unacknowledged appointments to an internal priority case (once each)')]
class EscalateBookings extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BookingWorkflow $workflow): int
    {
        $escalated = 0;
        $slaHours = max(1, (int) Setting::get('operations.review_sla_hours', 24));

        $reviews = Booking::query()
            ->whereIn('status', [BookingStatus::Submitted, BookingStatus::UnderReview])
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '<', now()->subHours($slaHours))
            ->get()
            ->filter(fn (Booking $booking) => StaffedHours::addTo($booking->submitted_at, $slaHours)->isPast());

        foreach ($reviews as $booking) {
            $escalated += (int) $this->escalate($workflow, $booking, 'review_overdue', 'review_overdue',
                "Review is past the {$slaHours} staffed-hour target. Review the request or send an offer.");
        }

        $offers = Quote::query()
            ->where('status', QuoteStatus::Issued)
            ->whereBetween('expires_at', [now(), now()->addHours(6)])
            ->whereHas('booking', fn (Builder $q) => $q->where('status', BookingStatus::OfferIssued))
            ->with('booking')
            ->get();

        foreach ($offers as $quote) {
            $escalated += (int) $this->escalate($workflow, $quote->booking, 'offer_expiring', 'offer_expiring:'.$quote->id,
                "Offer v{$quote->version} expires at ".$quote->expires_at->copy()->setTimezone(StaffedHours::TIMEZONE)->format('j M, g:i A').' IST without acceptance. Contact the devotee or refresh the offer.');
        }

        $appointments = Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::RescheduleRequested])
            ->whereNull('provider_acknowledged_at')
            ->whereBetween('scheduled_start', [now(), now()->addHours(24)])
            ->get();

        foreach ($appointments as $booking) {
            $escalated += (int) $this->escalate($workflow, $booking, 'provider_unacknowledged', 'provider_unacknowledged:'.$booking->scheduled_start->toIso8601String(),
                'Appointment starts within 24 hours and the provider has not acknowledged it. Call the provider or arrange a replacement.');
        }

        $this->info("Escalated {$escalated} booking issue(s).");

        return self::SUCCESS;
    }

    /**
     * Open (or add to) the booking's internal escalation case and leave an internal note, once per key.
     */
    private function escalate(BookingWorkflow $workflow, Booking $booking, string $reason, string $key, string $message): bool
    {
        $exists = $booking->events()->where('type', 'escalation')->get()
            ->contains(fn ($event) => ($event->meta['key'] ?? null) === $key);

        if ($exists) {
            return false;
        }

        DB::transaction(function () use ($workflow, $booking, $reason, $key, $message): void {
            $case = SupportCase::query()
                ->where('booking_id', $booking->id)
                ->where('source', 'escalation')
                ->whereIn('status', [CaseStatus::Open, CaseStatus::InProgress])
                ->latest()
                ->first();

            if ($case === null) {
                $case = SupportCase::create([
                    'user_id' => null,
                    'booking_id' => $booking->id,
                    'category' => CaseCategory::Booking,
                    'subject' => "Escalation: {$booking->reference}",
                    'status' => CaseStatus::Open,
                    'priority' => $reason === 'review_overdue' ? 'high' : 'urgent',
                    'source' => 'escalation',
                    'due_at' => now()->addHours(2),
                    'contact_permission' => false,
                ]);
            } elseif ($reason !== 'review_overdue' && $case->priority !== 'urgent') {
                $case->update(['priority' => 'urgent']);
            }

            $case->messages()->create(['author_type' => 'system', 'body' => $message, 'is_internal' => true]);

            $event = $workflow->log($booking, null, null, null, "Escalated ({$case->reference}): {$message}", 'internal', 'escalation');
            $event->update(['meta' => ['reason' => $reason, 'key' => $key, 'support_case_id' => $case->id]]);
        });

        return true;
    }
}
