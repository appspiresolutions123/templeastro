<?php

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Provider;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Exact offers issued by operators and accepted by devotees (REQ AD02, PAY01).
 */
class QuoteService
{
    /**
     * Create a new service instance.
     */
    public function __construct(private BookingWorkflow $workflow, private Notifier $notifier) {}

    /**
     * Issue an exact, expiring offer. Supersedes any previous open quote.
     *
     * @param  array{provider_id: int, slot_id?: int|null, starts_at: string, mode?: string|null, base_minor: int, materials_minor?: int, travel_minor?: int, platform_fee_minor?: int, tax_minor?: int, notes?: string|null, expires_in_hours?: int}  $data
     */
    public function issue(Booking $booking, array $data, User $operator): Quote
    {
        $provider = Provider::findOrFail($data['provider_id']);

        if (! $provider->isBookable()) {
            throw DomainRuleException::because('PROVIDER_UNAVAILABLE', __('This provider is not approved for new assignments.'));
        }

        $slot = isset($data['slot_id']) ? AvailabilitySlot::find($data['slot_id']) : null;
        $startsAt = $slot?->starts_at ?? Carbon::parse($data['starts_at'], $booking->timezone)->utc();
        $endsAt = $slot?->ends_at ?? $startsAt->copy()->addMinutes($booking->service->duration_minutes);

        $total = (int) $data['base_minor'] + (int) ($data['materials_minor'] ?? 0) + (int) ($data['travel_minor'] ?? 0)
            + (int) ($data['platform_fee_minor'] ?? 0) + (int) ($data['tax_minor'] ?? 0);

        return DB::transaction(function () use ($booking, $data, $operator, $provider, $slot, $startsAt, $endsAt, $total) {
            $booking->quotes()->where('status', QuoteStatus::Issued)->update(['status' => QuoteStatus::Superseded]);

            $quote = $booking->quotes()->create([
                'version' => (int) $booking->quotes()->max('version') + 1,
                'provider_id' => $provider->id,
                'slot_id' => $slot?->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'mode' => $data['mode'] ?? $booking->mode,
                'base_minor' => (int) $data['base_minor'],
                'materials_minor' => (int) ($data['materials_minor'] ?? 0),
                'travel_minor' => (int) ($data['travel_minor'] ?? 0),
                'platform_fee_minor' => (int) ($data['platform_fee_minor'] ?? 0),
                'tax_minor' => (int) ($data['tax_minor'] ?? 0),
                'total_minor' => $total,
                'currency' => $booking->service->currency,
                'notes' => $data['notes'] ?? null,
                'policy_version_id' => $booking->service->policy_version_id ?? $booking->policy_version_id,
                'status' => QuoteStatus::Issued,
                'expires_at' => now()->addHours($data['expires_in_hours'] ?? 48),
                'issued_by' => $operator->id,
            ]);

            $target = $booking->status === BookingStatus::OfferIssued ? null : BookingStatus::OfferIssued;

            if ($booking->status === BookingStatus::AwaitingPayment) {
                $this->workflow->transition($booking, BookingStatus::OfferIssued, $operator, __('A revised offer replaced the previous one.'));
            } elseif ($target) {
                $this->workflow->transition($booking, $target, $operator, __('Your exact offer is ready for review.'));
            } else {
                $this->workflow->log($booking, BookingStatus::OfferIssued, BookingStatus::OfferIssued, $operator, __('A revised offer replaced the previous one.'));
            }

            $this->notifier->bookingNotice($booking, 'offer_issued');

            return $quote;
        });
    }

    /**
     * Fee and tax defaults from the service, used to pre-fill the operator's offer form.
     *
     * @return array{platform_fee_minor: int, materials_minor: int, tax_percent: float}
     */
    public function defaultsFor(Service $service): array
    {
        return [
            'platform_fee_minor' => (int) $service->platform_fee_minor,
            'materials_minor' => (int) ($service->materials_fee_minor ?? 0),
            'tax_percent' => (float) $service->tax_percent,
        ];
    }

    /**
     * Tax in paise for a pre-tax subtotal at the service's tax rate.
     */
    public function taxFor(Service $service, int $subtotalMinor): int
    {
        return (int) round($subtotalMinor * ((float) $service->tax_percent) / 100);
    }

    /**
     * Devotee accepts the exact offer and its policy snapshot.
     */
    public function accept(Booking $booking, Quote $quote, User $user): Booking
    {
        if ($quote->booking_id !== $booking->id || $quote->status !== QuoteStatus::Issued) {
            throw DomainRuleException::because('OFFER_EXPIRED', __('This offer is no longer current. Please review the latest offer.'));
        }

        if ($quote->expires_at->isPast()) {
            $quote->update(['status' => QuoteStatus::Expired]);

            throw DomainRuleException::because('OFFER_EXPIRED', __('This offer has expired. Our team has been asked to refresh it.'));
        }

        return DB::transaction(function () use ($booking, $quote, $user) {
            $quote->update(['status' => QuoteStatus::Accepted, 'accepted_at' => now()]);

            return $this->workflow->transition($booking, BookingStatus::AwaitingPayment, $user, __('You accepted offer v:version.', ['version' => $quote->version]), [
                'accepted_quote_id' => $quote->id,
                'assigned_provider_id' => $quote->provider_id,
                'slot_id' => $quote->slot_id,
                'policy_version_id' => $quote->policy_version_id ?? $booking->policy_version_id,
            ]);
        });
    }
}
