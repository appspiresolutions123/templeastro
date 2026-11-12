<?php

namespace App\Http\Controllers\Partner\Pilgrimage;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Http\Requests\Pilgrimage\TripOfferRequest;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimageTrip;
use App\Services\Pilgrimage\TripOffers;
use App\Services\Pilgrimage\TripPresenter;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trip requests for the operator's packages, with the least devotee data needed. Operators send
 * the exact offer and acknowledge confirmed trips; payments and contact email stay hidden.
 */
class TripController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * Create a new controller instance.
     */
    public function __construct(private TripPresenter $presenter) {}

    /**
     * Trip requests by tab (needing an offer, confirmed, closed), filtered by departure and search.
     */
    public function index(Request $request): Response
    {
        $provider = $this->partner($request);
        $filters = $this->listFilters($request, [
            'tab' => [Rule::in(['open', 'confirmed', 'closed'])],
            'q' => ['string', 'max:80'],
            'departure' => ['integer', 'min:1'],
            'sort' => [Rule::in(['soonest', 'latest', 'newest'])],
        ]);
        $tab = $filters['tab'] ?: 'open';
        $ended = array_map(fn (BookingStatus $s) => $s->value, array_filter(BookingStatus::cases(), fn (BookingStatus $s) => $s->isTerminal()));
        $confirmed = [BookingStatus::Confirmed->value, BookingStatus::InProgress->value, BookingStatus::RescheduleRequested->value, BookingStatus::CancellationRequested->value, BookingStatus::PaidNeedsResolution->value];
        $scope = fn (string $tab) => fn ($q) => match ($tab) {
            'confirmed' => $q->whereIn('status', $confirmed),
            'closed' => $q->whereIn('status', $ended),
            default => $q->whereNotIn('status', [...$ended, ...$confirmed, BookingStatus::Draft->value]),
        };

        $filtered = fn () => PilgrimageTrip::query()
            ->where('operator_provider_id', $provider->id)
            ->when($filters['departure'] !== '', fn ($q) => $q->where('pilgrimage_departure_id', (int) $filters['departure']))
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('booking', fn ($q) => $q->where('reference', 'like', '%'.$filters['q'].'%'))
                ->orWhereHas('package', fn ($q) => $q->where('title', 'like', '%'.$filters['q'].'%'))));

        $sort = $filters['sort'] ?: ($tab === 'closed' ? 'latest' : 'soonest');
        $query = $filtered()
            ->whereHas('booking', $scope($tab))
            ->with(['booking', 'package', 'departure.departureCity'])
            ->join('pilgrimage_departures', 'pilgrimage_departures.id', '=', 'pilgrimage_trips.pilgrimage_departure_id')
            ->select('pilgrimage_trips.*');
        $sort === 'newest'
            ? $query->orderByDesc('pilgrimage_trips.id')
            : $query->orderBy('pilgrimage_departures.starts_on', $sort === 'latest' ? 'desc' : 'asc');

        $trips = $query->paginate(20)->withQueryString();

        return Inertia::render('partner/pilgrimage/Trips', [
            'tab' => $tab,
            'trips' => collect($trips->items())->map(fn (PilgrimageTrip $trip) => $this->presenter->operatorRow($trip))->values()->all(),
            'pagination' => [
                'current_page' => $trips->currentPage(),
                'last_page' => $trips->lastPage(),
                'prev_page_url' => $trips->previousPageUrl(),
                'next_page_url' => $trips->nextPageUrl(),
                'total' => $trips->total(),
            ],
            'filters' => Arr::except($filters, 'tab'),
            'counts' => collect(['open', 'confirmed', 'closed'])->mapWithKeys(fn (string $tab) => [$tab => $filtered()->whereHas('booking', $scope($tab))->count()])->all(),
            'departures' => PilgrimageDeparture::query()
                ->whereIn('id', PilgrimageTrip::query()->where('operator_provider_id', $provider->id)->select('pilgrimage_departure_id'))
                ->with('package')->orderByDesc('starts_on')->limit(100)->get()
                ->map(fn (PilgrimageDeparture $d) => ['value' => $d->id, 'starts_on' => $d->starts_on->toDateString(), 'package' => (string) $d->package?->translated('title')])
                ->values()->all(),
        ]);
    }

    /**
     * One trip assigned to this operator.
     */
    public function show(Request $request, Booking $booking): Response
    {
        $trip = $this->ownTrip($request, $booking);

        if ($booking->status->isConfirmedBooking()) {
            AuditEvent::record('partner.trip_viewed', $booking, null, ['provider_id' => $trip->operator_provider_id], $request->user());
        }

        return Inertia::render('partner/pilgrimage/TripShow', [
            'trip' => $this->presenter->operatorDetail($trip),
        ]);
    }

    /**
     * Send the exact trip offer to the devotee.
     */
    public function offer(TripOfferRequest $request, Booking $booking, TripOffers $offers): RedirectResponse
    {
        $this->ownTrip($request, $booking);
        $quote = $offers->issue($booking, $request->offer(), $request->user());

        return $this->backWithToast(__('Offer v:version for :total sent to the devotee.', ['version' => $quote->version, 'total' => Money::format($quote->total_minor)]));
    }

    /**
     * Acknowledge a confirmed trip.
     */
    public function acknowledge(Request $request, Booking $booking): RedirectResponse
    {
        $trip = $this->ownTrip($request, $booking);
        $provider = $this->partner($request);

        DB::transaction(function () use ($request, $booking, $provider): void {
            /** @var Booking $locked */
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($locked->provider_acknowledged_at !== null || ! in_array($locked->status, [BookingStatus::Confirmed, BookingStatus::InProgress], true)) {
                throw DomainRuleException::because('INVALID_TRANSITION', __('Only confirmed trips that you have not yet acknowledged can be acknowledged.'));
            }

            $locked->forceFill(['provider_acknowledged_at' => now(), 'version' => $locked->version + 1])->save();
            $locked->events()->create([
                'type' => 'provider_acknowledged',
                'actor_id' => $request->user()->id,
                'actor_type' => 'provider',
                'visibility' => 'internal',
                'message' => "Tour operator {$provider->name} acknowledged the trip (partner portal).",
                'meta' => ['provider_id' => $provider->id, 'channel' => 'portal'],
                'created_at' => now(),
            ]);

            AuditEvent::record('partner.trip_acknowledged', $locked, null, ['provider_id' => $provider->id], $request->user());
        });

        return $this->backWithToast(__('Thank you. The Temple Astro team can see that you acknowledged this trip.'));
    }

    /**
     * Trips of other operators are not found.
     */
    private function ownTrip(Request $request, Booking $booking): PilgrimageTrip
    {
        $trip = PilgrimageTrip::query()->with(['booking', 'package', 'departure.departureCity', 'departure.package', 'poojaTemple'])->where('booking_id', $booking->id)->first();

        abort_unless($trip !== null && (int) $trip->operator_provider_id === $this->partner($request)->id && $booking->status !== BookingStatus::Draft, 404);

        return $trip;
    }
}
