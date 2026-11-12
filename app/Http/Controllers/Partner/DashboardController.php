<?php

namespace App\Http\Controllers\Partner;

use App\Enums\BookingStatus;
use App\Enums\SlotStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Pilgrimage\OperatorDashboardController;
use App\Models\Booking;
use App\Models\PartnerSubmission;
use App\Models\Service;
use App\Services\Partners\PartnerBookingPresenter;
use App\Services\Partners\PartnerPerformance;
use App\Services\Partners\PartnerPortal;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Partner home: what needs action now, the coming week, this month's performance, requests awaiting
 * or returned by an admin, and what to finish next.
 */
class DashboardController extends Controller
{
    use InteractsWithPartner;

    /**
     * Show the partner dashboard.
     */
    public function __invoke(Request $request, PartnerPortal $portal, PartnerBookingPresenter $presenter, PartnerPerformance $performance): Response
    {
        $provider = $this->partner($request);

        if ($provider->type->isTourOperator()) {
            return app(OperatorDashboardController::class)($request, $portal);
        }

        $timezone = $provider->timezone ?: 'Asia/Kolkata';
        $ended = [BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Withdrawn, BookingStatus::Expired, BookingStatus::Completed, BookingStatus::NoShow];

        $upcoming = $presenter->assigned($provider)
            ->with(['service', 'city', 'acceptedQuote'])
            ->whereNotIn('status', $ended)
            ->where(fn ($q) => $q->whereBetween('scheduled_start', [now()->subHours(2), now()->addDays(7)])
                ->orWhere(fn ($q) => $q->whereNull('scheduled_start')
                    ->whereIn('status', [BookingStatus::AwaitingPayment, BookingStatus::PaidNeedsResolution])
                    ->whereHas('acceptedQuote', fn ($quote) => $quote->whereBetween('starts_at', [now()->subHours(2), now()->addDays(7)]))))
            ->orderByRaw('scheduled_start is null')->orderBy('scheduled_start')
            ->limit(20)
            ->get()
            ->sortBy(fn (Booking $booking) => $booking->scheduled_start ?? $booking->acceptedQuote?->starts_at)
            ->values();

        $toAcknowledge = $presenter->assigned($provider)
            ->with(['service', 'city', 'acceptedQuote'])
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested])
            ->whereNull('provider_acknowledged_at')
            ->where(fn ($q) => $q->whereNull('scheduled_start')->orWhere('scheduled_start', '>=', now()->subHours(12)))
            ->orderByRaw('scheduled_start is null')->orderBy('scheduled_start')
            ->limit(6)
            ->get();

        $requests = $provider->submissions()
            ->where(fn ($query) => $query->where('status', 'pending')
                ->orWhere(fn ($query) => $query->where('status', 'rejected')->where('reviewed_at', '>=', now()->subDays(30))))
            ->latest()
            ->limit(6)
            ->get();

        $todayStart = now($timezone)->startOfDay()->utc();

        return Inertia::render('partner/Dashboard', [
            'today' => now($timezone)->toDateString(),
            'timezone' => $timezone,
            'upcoming' => $upcoming->map(fn (Booking $booking) => $presenter->row($booking))->values()->all(),
            'attention' => $toAcknowledge->map(fn (Booking $booking) => $presenter->row($booking))->values()->all(),
            'requests' => $requests->map(fn (PartnerSubmission $submission) => $portal->submissionRow($submission, $this->subjectTitle($submission)))->values()->all(),
            'checklist' => $portal->completeness($provider),
            'performance' => $performance->summary($provider),
            'stats' => [
                'today' => $presenter->assigned($provider)->whereNotIn('status', $ended)->whereBetween('scheduled_start', [$todayStart, $todayStart->addDay()])->count(),
                'upcoming' => $presenter->assigned($provider)->whereNotIn('status', $ended)->whereBetween('scheduled_start', [now(), now()->addDays(7)])->count(),
                'unacknowledged' => $presenter->assigned($provider)
                    ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested])
                    ->whereNull('provider_acknowledged_at')
                    ->where(fn ($q) => $q->whereNull('scheduled_start')->orWhere('scheduled_start', '>=', now()->subHours(12)))
                    ->count(),
                'open_slots' => $provider->slots()->where('status', SlotStatus::Open)->whereBetween('starts_at', [now(), now()->addDays(7)])->count(),
                'pending_requests' => $provider->submissions()->pending()->count(),
            ],
        ]);
    }

    /**
     * Title of the service a request is about (or the proposed title for a new service).
     */
    private function subjectTitle(PartnerSubmission $submission): ?string
    {
        if ($submission->subject_type === PartnerSubmission::SUBJECT_PROFILE) {
            return null;
        }

        return $submission->subject_id !== null
            ? Service::query()->whereKey($submission->subject_id)->value('title')
            : (string) ($submission->data['title'] ?? '');
    }
}
