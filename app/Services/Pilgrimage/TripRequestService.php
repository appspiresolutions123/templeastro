<?php

namespace App\Services\Pilgrimage;

use App\Enums\BookingStatus;
use App\Enums\ServiceDomain;
use App\Exceptions\DomainRuleException;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimageTrip;
use App\Models\PolicyVersion;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use App\Services\Bookings\BookingRequestService;
use App\Services\Bookings\BookingWorkflow;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns a devotee's trip request into a submitted pilgrimage booking (and, when asked, a linked
 * pooja request at a destination temple). Both enter the existing request → offer → pay engine:
 * the operator or the Temple Astro team sends the exact trip offer, a priest's offer covers the pooja.
 */
class TripRequestService
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private BookingWorkflow $workflow,
        private Notifier $notifier,
        private BookingRequestService $bookings,
        private PilgrimageCatalog $catalog,
    ) {}

    /**
     * Submit the trip. Repeating the same submission key returns the original booking.
     *
     * @param  array{adults: int, children?: int, seniors?: int, needs?: list<string>, travellers?: list<array{name: string, age?: int|null}>, contact_name: string, contact_phone: string, notes?: string|null, pooja?: array{temple_id: int, service_id: int, provider_id?: int|null, day?: int|null, gotra?: string|null, venue?: string|null}|null}  $data
     */
    public function submit(User $user, PilgrimageDeparture $departure, array $data, string $submissionKey): Booking
    {
        $existing = Booking::query()->where('submission_key', $submissionKey)->first();

        if ($existing) {
            if ($existing->user_id !== $user->id) {
                throw DomainRuleException::because('FORBIDDEN', __('This request could not be submitted.'));
            }

            return $existing;
        }

        $package = $departure->package()->with(['operator.operatorProfile', 'service', 'temples'])->firstOrFail();

        if (! $package->isVisible() || ! $departure->isOpen()) {
            throw DomainRuleException::because('DEPARTURE_UNAVAILABLE', __('This departure is no longer open for requests. Please choose another date.'));
        }

        $adults = (int) $data['adults'];
        $children = (int) ($data['children'] ?? 0);

        if ($adults + $children > $departure->seats_left) {
            throw DomainRuleException::because('SEATS_UNAVAILABLE', __('Only :count seats are left on this departure. Reduce the group size or choose another date.', ['count' => $departure->seats_left]));
        }

        if ($departure->startsAt()->lt(now()->addHours(PilgrimagePackages::LEAD_TIME_HOURS))) {
            throw DomainRuleException::because('LEAD_TIME', __('Trip requests need at least :hours hours before departure. Please choose a later date.', ['hours' => PilgrimagePackages::LEAD_TIME_HOURS]));
        }

        $policy = $package->service?->policy ?? PolicyVersion::current('cancellation-refunds');

        return DB::transaction(function () use ($user, $departure, $package, $data, $submissionKey, $policy, $adults, $children) {
            $booking = Booking::create([
                'user_id' => $user->id,
                'service_id' => $package->service_id,
                'domain' => ServiceDomain::Pilgrimage,
                'status' => BookingStatus::Draft,
                'requested_provider_id' => $package->provider_id,
                'mode' => null,
                'city_id' => $departure->departure_city_id,
                'preferred_date' => $departure->starts_on->toDateString(),
                'preferred_window' => null,
                'language' => null,
                'contact_name' => $data['contact_name'],
                'contact_phone' => $data['contact_phone'],
                'intake' => array_filter([
                    'package' => $package->title,
                    'departure' => $departure->starts_on->toDateString(),
                    'adults' => $adults,
                    'children' => $children,
                    'notes' => $data['notes'] ?? null,
                ], fn ($value) => $value !== null && $value !== ''),
                'participants' => array_values(array_map(fn (array $traveller) => array_filter([
                    'name' => trim((string) $traveller['name']),
                    'age' => isset($traveller['age']) && $traveller['age'] !== '' ? (int) $traveller['age'] : null,
                ], fn ($value) => $value !== null), $data['travellers'] ?? [])),
                'participant_consent_at' => ($data['travellers'] ?? []) !== [] ? now() : null,
                'data_use_consent_at' => now(),
                'policy_version_id' => $policy?->id,
                'submission_key' => $submissionKey,
                'timezone' => 'Asia/Kolkata',
            ]);

            $trip = PilgrimageTrip::create([
                'booking_id' => $booking->id,
                'pilgrimage_package_id' => $package->id,
                'pilgrimage_departure_id' => $departure->id,
                'operator_provider_id' => $package->provider_id,
                'adults' => $adults,
                'children' => $children,
                'seniors' => min($adults, (int) ($data['seniors'] ?? 0)),
                'needs' => array_values(array_intersect($data['needs'] ?? [], array_keys(PilgrimageTrip::NEEDS))),
            ]);

            Consent::record($user, 'booking_data_use', $policy?->id, $booking);

            $booking = $this->workflow->transition($booking, BookingStatus::Submitted, $user, __('Trip request submitted. The operator and our team review it and send an exact offer.'), [
                'submitted_at' => now(),
            ]);

            if (! empty($data['pooja']['service_id'])) {
                $this->addPooja($user, $booking, $trip, $departure, $data, $submissionKey);
            }

            $this->notifier->bookingNotice($booking, 'request_received');

            return $booking;
        });
    }

    /**
     * Request a pooja at a destination temple as a linked booking with its own priest offer.
     *
     * @param  array<string, mixed>  $data
     */
    private function addPooja(User $user, Booking $tripBooking, PilgrimageTrip $trip, PilgrimageDeparture $departure, array $data, string $submissionKey): void
    {
        $pooja = $data['pooja'];
        $package = $trip->package;
        $temple = $package->temples->firstWhere('id', (int) $pooja['temple_id']);

        if (! $temple instanceof Temple) {
            throw DomainRuleException::because('VALIDATION_FAILED', __('Choose one of the temples this trip visits for the pooja.'));
        }

        $options = collect($this->catalog->poojaOptions($package))->firstWhere('temple_id', $temple->id);
        $service = collect($options['services'] ?? [])->firstWhere('id', (int) $pooja['service_id']);

        if ($service === null) {
            throw DomainRuleException::because('VALIDATION_FAILED', __('This pooja is not offered near :temple. Please choose another.', ['temple' => $temple->translated('name')]));
        }

        $providerId = isset($pooja['provider_id']) && $pooja['provider_id'] ? (int) $pooja['provider_id'] : null;

        if ($providerId !== null && ! collect($service['priests'])->contains('id', $providerId)) {
            throw DomainRuleException::because('VALIDATION_FAILED', __('Choose a priest who serves this temple, or leave the choice to our team.'));
        }

        $day = max(1, min((int) ($pooja['day'] ?? 1), (int) $package->duration_days));
        $date = Carbon::parse($departure->starts_on->toDateString(), 'Asia/Kolkata')->addDays($day - 1);
        $model = Service::query()->findOrFail($service['id']);
        $names = collect($data['travellers'] ?? [])->pluck('name')->filter()->values();
        $venue = array_key_exists((string) ($pooja['venue'] ?? ''), PilgrimageTrip::POOJA_VENUES) ? (string) $pooja['venue'] : 'temple';
        $templeAddress = trim($temple->name.', '.($temple->address ?? ''), ', ');

        // A pooja during a trip is always performed at the destination — never at the devotee's
        // home address — so it is requested on site, at the temple or where the group stays nearby.
        $poojaBooking = $this->bookings->submit($user, $model, [
            'mode' => 'on_site',
            'city_id' => $temple->city_id,
            'address' => $venue === 'stay'
                ? __('Where the group stays near :temple (address shared with the priest after the offer)', ['temple' => $temple->name])
                : $templeAddress,
            'preferred_date' => $date->toDateString(),
            'preferred_window' => 'morning',
            'requested_provider_id' => $providerId,
            'contact_name' => $data['contact_name'],
            'contact_phone' => $data['contact_phone'],
            'intake' => array_filter([
                'purpose' => __('Pooja during the pilgrimage to :temple (trip :reference)', ['temple' => $temple->name, 'reference' => $tripBooking->reference]),
                'temple' => $temple->name,
                'venue' => $venue === 'stay'
                    ? __('Where the group stays near :temple', ['temple' => $temple->name])
                    : __('At or near :temple (the priest confirms the exact spot)', ['temple' => $temple->name]),
                'notes' => $data['notes'] ?? null,
            ]),
            'participants' => $names->map(fn (string $name, int $index) => array_filter([
                'name' => $name,
                'gotra' => $index === 0 ? ($pooja['gotra'] ?? null) : null,
            ]))->all(),
            'participant_consent' => $names->isNotEmpty(),
        ], $submissionKey.'-pooja');

        $trip->forceFill(['pooja_booking_id' => $poojaBooking->id, 'pooja_temple_id' => $temple->id])->save();

        $this->workflow->log($tripBooking, null, null, $user, __('Pooja at :temple requested with this trip (:reference).', ['temple' => $temple->translated('name'), 'reference' => $poojaBooking->reference]), 'public', 'note');
    }
}
