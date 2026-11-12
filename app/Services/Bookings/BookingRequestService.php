<?php

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\PolicyVersion;
use App\Models\Service;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns a validated wizard draft into a submitted request, idempotently (F01–F03, AC 02).
 */
class BookingRequestService
{
    /**
     * Create a new service instance.
     */
    public function __construct(private BookingWorkflow $workflow, private Notifier $notifier) {}

    /**
     * Submit the draft. Repeating the same submission key returns the original booking.
     *
     * @param  array{mode: string, city_id?: int|null, postcode?: string|null, address?: string|null, language?: string|null, preferred_date: string, preferred_window: string, requested_provider_id?: int|null, contact_name: string, contact_phone?: string|null, intake: array<string, mixed>, participants?: list<array<string, mixed>>, attachment_ids?: list<string>, participant_consent?: bool}  $draft
     */
    public function submit(User $user, Service $service, array $draft, string $submissionKey): Booking
    {
        $existing = Booking::query()->where('submission_key', $submissionKey)->first();

        if ($existing) {
            if ($existing->user_id !== $user->id) {
                throw DomainRuleException::because('FORBIDDEN', __('This request could not be submitted.'));
            }

            return $existing;
        }

        if (! $service->acceptsRequests()) {
            throw DomainRuleException::because('SERVICE_PAUSED', __('This service is paused for new requests. Your details were not submitted.'));
        }

        $date = Carbon::parse($draft['preferred_date'], 'Asia/Kolkata');

        if ($date->copy()->endOfDay()->lt(now()->addHours($service->lead_time_hours))) {
            throw DomainRuleException::because('LEAD_TIME', __('This service needs at least :hours hours notice. Please choose a later date.', ['hours' => $service->lead_time_hours]));
        }

        $policy = $service->policy ?? PolicyVersion::current('cancellation-refunds');

        return DB::transaction(function () use ($user, $service, $draft, $submissionKey, $policy) {
            $booking = Booking::create([
                'user_id' => $user->id,
                'service_id' => $service->id,
                'domain' => $service->domain,
                'status' => BookingStatus::Draft,
                'requested_provider_id' => $draft['requested_provider_id'] ?? null,
                'mode' => $draft['mode'],
                'city_id' => $draft['city_id'] ?? null,
                'postcode' => $draft['postcode'] ?? null,
                'address' => $draft['address'] ?? null,
                'language' => $draft['language'] ?? null,
                'preferred_date' => $draft['preferred_date'],
                'preferred_window' => $draft['preferred_window'],
                'contact_name' => $draft['contact_name'],
                'contact_phone' => $draft['contact_phone'] ?? null,
                'intake' => $draft['intake'],
                'participants' => $draft['participants'] ?? [],
                'participant_consent_at' => ($draft['participant_consent'] ?? false) ? now() : null,
                'data_use_consent_at' => now(),
                'policy_version_id' => $policy?->id,
                'submission_key' => $submissionKey,
                'timezone' => 'Asia/Kolkata',
            ]);

            Attachment::query()
                ->whereIn('id', $draft['attachment_ids'] ?? [])
                ->where('user_id', $user->id)
                ->whereNull('booking_id')
                ->update(['booking_id' => $booking->id]);

            Consent::record($user, 'booking_data_use', $policy?->id, $booking);

            $booking = $this->workflow->transition($booking, BookingStatus::Submitted, $user, __('Request submitted. Our team reviews new requests within 24 staffed hours.'), [
                'submitted_at' => now(),
            ]);

            $this->notifier->bookingNotice($booking, 'request_received');

            return $booking;
        });
    }
}
