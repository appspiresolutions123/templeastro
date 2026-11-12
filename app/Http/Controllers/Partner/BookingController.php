<?php

namespace App\Http\Controllers\Partner;

use App\Enums\BookingStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Service;
use App\Services\Partners\PartnerBookingPresenter;
use App\Services\Partners\PartnerPortal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bookings assigned to the partner, with the least data required to deliver them.
 */
class BookingController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PartnerBookingPresenter $presenter) {}

    /** Booking list tabs. */
    public const TABS = ['upcoming', 'action', 'past', 'cancelled'];

    /**
     * Assigned bookings by tab, with search, date range, service, mode and sort filters.
     */
    public function index(Request $request, PartnerPortal $portal): Response
    {
        $provider = $this->partner($request);
        $timezone = $provider->timezone ?: 'Asia/Kolkata';
        $filters = $this->listFilters($request, [
            'tab' => [Rule::in(self::TABS)],
            'q' => ['string', 'max:80'],
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d'],
            'service' => ['integer', 'min:1'],
            'mode' => [Rule::in($portal->modeValues($provider->type))],
            'sort' => [Rule::in(['soonest', 'latest'])],
        ]);
        $filters['tab'] = $filters['tab'] ?: 'upcoming';

        if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['to'] < $filters['from']) {
            $filters['to'] = '';
        }

        $filtered = fn () => $this->presenter->assigned($provider)
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('reference', 'like', '%'.$filters['q'].'%')
                ->orWhereHas('service', fn (Builder $q) => $q->where('title', 'like', '%'.$filters['q'].'%'))))
            ->when($filters['service'] !== '', fn (Builder $q) => $q->where('service_id', (int) $filters['service']))
            ->when($filters['mode'] !== '', fn (Builder $q) => $q->where('mode', $filters['mode']))
            ->when($filters['from'] !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('scheduled_start', '>=', $this->dayStart($filters['from'], $timezone))
                ->orWhere(fn (Builder $q) => $q->whereNull('scheduled_start')->where('preferred_date', '>=', $filters['from']))))
            ->when($filters['to'] !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('scheduled_start', '<=', $this->dayEnd($filters['to'], $timezone))
                ->orWhere(fn (Builder $q) => $q->whereNull('scheduled_start')->where('preferred_date', '<', CarbonImmutable::parse($filters['to'])->addDay()->toDateString()))));

        $query = $this->scopeTab($filtered()->with(['service', 'city', 'acceptedQuote']), $filters['tab']);
        $latestFirst = $filters['sort'] === 'latest' || ($filters['sort'] === '' && in_array($filters['tab'], ['past', 'cancelled'], true));
        $latestFirst
            ? $query->orderByDesc('scheduled_start')->orderByDesc('preferred_date')
            : $query->orderByRaw('scheduled_start is null')->orderBy('scheduled_start')->orderBy('preferred_date');

        $bookings = $query->paginate(20)->withQueryString();

        return Inertia::render('partner/bookings/Index', [
            'tab' => $filters['tab'],
            'filters' => Arr::except($filters, 'tab'),
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $tab) => [$tab => $this->scopeTab($filtered(), $tab)->count()])->all(),
            'options' => [
                'services' => Service::query()
                    ->whereIn('id', $this->presenter->assigned($provider)->select('service_id'))
                    ->orderBy('title')->get()
                    ->map(fn (Service $service) => ['value' => $service->id, 'label' => (string) $service->translated('title')])
                    ->values()->all(),
                'modes' => $portal->modeOptions($provider->type),
            ],
            'bookings' => collect($bookings->items())->map(fn (Booking $booking) => $this->presenter->row($booking))->values()->all(),
            'pagination' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'prev_page_url' => $bookings->previousPageUrl(),
                'next_page_url' => $bookings->nextPageUrl(),
                'total' => $bookings->total(),
            ],
        ]);
    }

    /**
     * Limit the query to one booking tab.
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    private function scopeTab(Builder $query, string $tab): Builder
    {
        $cancelled = [BookingStatus::Cancelled, BookingStatus::Rejected, BookingStatus::Withdrawn, BookingStatus::Expired];
        $done = [BookingStatus::Completed, BookingStatus::NoShow];
        $cutoff = now()->subHours(12);
        $current = fn (Builder $q) => $q->whereNull('scheduled_start')->orWhere('scheduled_start', '>=', $cutoff);

        return match ($tab) {
            'action' => $query->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested])
                ->whereNull('provider_acknowledged_at')
                ->where($current),
            'past' => $query->whereNotIn('status', $cancelled)
                ->where(fn (Builder $q) => $q->whereIn('status', $done)->orWhere('scheduled_start', '<', $cutoff)),
            'cancelled' => $query->whereIn('status', $cancelled),
            default => $query->whereNotIn('status', [...$cancelled, ...$done])->where($current),
        };
    }

    /**
     * One assigned booking. Other providers' or unassigned bookings are not found.
     */
    public function show(Request $request, Booking $booking): Response
    {
        $this->ensureAssigned($request, $booking);
        $booking->load(['service', 'city', 'acceptedQuote']);

        if ($booking->status->isConfirmedBooking()) {
            AuditEvent::record('partner.booking_viewed', $booking, null, ['provider_id' => $booking->assigned_provider_id], $request->user());
        }

        return Inertia::render('partner/bookings/Show', [
            'booking' => $this->presenter->detail($booking),
        ]);
    }

    /**
     * The assigned partner acknowledges the confirmed appointment (REQ AD04).
     */
    public function acknowledge(Request $request, Booking $booking): RedirectResponse
    {
        $this->ensureAssigned($request, $booking);
        $provider = $this->partner($request);

        DB::transaction(function () use ($request, $booking, $provider): void {
            /** @var Booking $locked */
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if (! $this->presenter->canAcknowledge($locked)) {
                throw DomainRuleException::because('INVALID_TRANSITION', __('Only confirmed bookings that you have not yet acknowledged can be acknowledged.'));
            }

            $locked->forceFill(['provider_acknowledged_at' => now(), 'version' => $locked->version + 1])->save();

            $locked->events()->create([
                'type' => 'provider_acknowledged',
                'actor_id' => $request->user()->id,
                'actor_type' => 'provider',
                'visibility' => 'internal',
                'message' => "Provider {$provider->name} acknowledged the appointment (partner portal).",
                'meta' => ['provider_id' => $provider->id, 'channel' => 'portal'],
                'created_at' => now(),
            ]);

            AuditEvent::record('partner.booking_acknowledged', $locked, null, ['provider_id' => $provider->id], $request->user());
        });

        return $this->backWithToast(__('Thank you. The Temple Astro team can see that you acknowledged this booking.'));
    }

    /**
     * Only bookings assigned to the signed-in partner are visible.
     */
    private function ensureAssigned(Request $request, Booking $booking): void
    {
        abort_unless(
            (int) $booking->assigned_provider_id === $this->partner($request)->id && $booking->status !== BookingStatus::Draft,
            404,
        );
    }
}
