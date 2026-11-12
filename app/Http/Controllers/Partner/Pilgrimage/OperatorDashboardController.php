<?php

namespace App\Http\Controllers\Partner\Pilgrimage;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Models\PartnerSubmission;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\PilgrimageTrip;
use App\Services\Partners\PartnerPortal;
use App\Services\Pilgrimage\OperatorCompliance;
use App\Services\Pilgrimage\TripPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tour operator home: requests waiting for an offer, confirmed trips to acknowledge, the next departures with seats, proposals
 * under review and what to finish before packages can go live.
 */
class OperatorDashboardController extends Controller
{
    use InteractsWithPartner;

    /**
     * Show the operator dashboard.
     */
    public function __invoke(Request $request, PartnerPortal $portal): Response
    {
        $provider = $this->partner($request);
        $presenter = app(TripPresenter::class);
        $today = now('Asia/Kolkata')->toDateString();

        $awaitingQuery = fn () => PilgrimageTrip::query()
            ->where('operator_provider_id', $provider->id)
            ->whereHas('booking', fn ($q) => $q->whereIn('status', [BookingStatus::Submitted, BookingStatus::UnderReview]));
        $awaiting = $awaitingQuery()->with(['booking', 'package', 'departure.departureCity'])->latest('id')->limit(6)->get();

        $toAcknowledgeQuery = fn () => PilgrimageTrip::query()
            ->where('operator_provider_id', $provider->id)
            ->whereHas('booking', fn ($q) => $q->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress])->whereNull('provider_acknowledged_at'));
        $toAcknowledge = $toAcknowledgeQuery()->with(['booking', 'package', 'departure.departureCity'])->latest('id')->limit(6)->get();

        $departuresQuery = fn () => PilgrimageDeparture::query()
            ->whereIn('pilgrimage_package_id', $provider->packages()->select('id'))
            ->where('starts_on', '>', $today)
            ->where('status', '!=', 'cancelled');
        $departures = $departuresQuery()->with(['package', 'departureCity'])->orderBy('starts_on')->limit(6)->get();

        $confirmedTravellers = (int) PilgrimageTrip::query()
            ->where('operator_provider_id', $provider->id)
            ->whereNotNull('seats_committed_at')->whereNull('seats_released_at')
            ->whereHas('departure', fn ($q) => $q->where('starts_on', '>', $today))
            ->selectRaw('coalesce(sum(adults + children), 0) as seats')
            ->value('seats');

        return Inertia::render('partner/pilgrimage/Dashboard', [
            'awaiting' => $awaiting->map(fn (PilgrimageTrip $trip) => $presenter->operatorRow($trip))->values()->all(),
            'toAcknowledge' => $toAcknowledge->map(fn (PilgrimageTrip $trip) => $presenter->operatorRow($trip))->values()->all(),
            'departures' => $departures->map(fn (PilgrimageDeparture $d) => [...$d->toSummary(), 'package' => $d->package?->title])->values()->all(),
            'requests' => $provider->submissions()
                ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($q) => $q->where('status', 'rejected')->where('reviewed_at', '>=', now()->subDays(30))))
                ->latest()->limit(6)->get()
                ->map(fn (PartnerSubmission $submission) => $portal->submissionRow($submission, $submission->subject_type === PartnerSubmission::SUBJECT_PROFILE ? null : (string) ($submission->data['title'] ?? PilgrimagePackage::query()->whereKey($submission->subject_id)->value('title') ?? '')))->values()->all(),
            'checklist' => $portal->completeness($provider),
            'compliance' => app(OperatorCompliance::class)->profile($provider)->toSummary(),
            'stats' => [
                'awaiting_offer' => $awaitingQuery()->count(),
                'to_acknowledge' => $toAcknowledgeQuery()->count(),
                'live_packages' => $provider->packages()->where('status', 'published')->count(),
                'upcoming_departures' => $departuresQuery()->count(),
                'confirmed_travellers' => $confirmedTravellers,
            ],
        ]);
    }
}
