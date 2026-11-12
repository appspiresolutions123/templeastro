<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Http\Requests\Partner\CopyPartnerWeekRequest;
use App\Http\Requests\Partner\PartnerSlotNoteRequest;
use App\Http\Requests\Partner\StorePartnerBlackoutRequest;
use App\Http\Requests\Partner\StorePartnerRecurringSlotsRequest;
use App\Http\Requests\Partner\StorePartnerSlotRequest;
use App\Http\Requests\Partner\UpdatePartnerSlotRequest;
use App\Models\AvailabilitySlot;
use App\Models\ProviderBlackout;
use App\Services\Partners\PartnerAvailability;
use App\Services\Partners\PartnerPortal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The partner's own calendar. Availability changes are immediate (no admin approval).
 */
class AvailabilityController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * Create a new controller instance.
     */
    public function __construct(private PartnerAvailability $availability) {}

    /**
     * Week view, optionally jumped to any date and narrowed to one slot status.
     */
    public function index(Request $request, PartnerPortal $portal): Response
    {
        $provider = $this->partner($request);
        $filters = $this->listFilters($request, [
            'week' => ['date_format:Y-m-d'],
            'status' => [Rule::in(['open', 'held', 'booked', 'blocked'])],
        ]);
        $week = $this->availability->week($provider, $filters['week'] ?: null, $request->user());
        $slots = collect($week['slots']);

        return Inertia::render('partner/Availability', [
            ...$week,
            'slots' => $filters['status'] === '' ? $week['slots'] : $slots->where('status', $filters['status'])->values()->all(),
            'status' => $filters['status'],
            'counts' => collect(['open', 'held', 'booked', 'blocked'])->mapWithKeys(fn (string $status) => [$status => $slots->where('status', $status)->count()])->all(),
            'modes' => $portal->modeOptions($provider->type),
        ]);
    }

    /**
     * Add one slot.
     */
    public function store(StorePartnerSlotRequest $request): RedirectResponse
    {
        $this->availability->createSlot($this->partner($request), $request->user(), $request->validated());

        return $this->backWithToast(__('Slot added. Devotees can now be offered this time.'));
    }

    /**
     * Add a weekly pattern.
     */
    public function storeRecurring(StorePartnerRecurringSlotsRequest $request): RedirectResponse
    {
        $result = $this->availability->createPattern($this->partner($request), $request->user(), $request->validated());

        return $this->backWithToast(
            __('Created :created slot(s); skipped :skipped past, blacked-out or overlapping time(s).', $result),
            $result['created'] === 0 ? 'warning' : 'success',
        );
    }

    /**
     * Copy one week's slots to the following week(s).
     */
    public function copyWeek(CopyPartnerWeekRequest $request): RedirectResponse
    {
        $result = $this->availability->copyWeek($this->partner($request), $request->user(), (string) $request->validated('week'), (int) $request->validated('weeks'));

        return $this->backWithToast(
            __('Copied :created slot(s); skipped :skipped past, time-off or overlapping time(s).', $result),
            $result['created'] === 0 ? 'warning' : 'success',
        );
    }

    /**
     * Change the time or note of one of the partner's open, never-reserved slots.
     */
    public function update(UpdatePartnerSlotRequest $request, AvailabilitySlot $slot): RedirectResponse
    {
        $this->ensureOwn($request, $slot);
        $this->availability->updateSlot($slot, $request->user(), $request->validated());

        return $this->backWithToast(__('Slot updated.'));
    }

    /**
     * Add the partner's own time off.
     */
    public function storeBlackout(StorePartnerBlackoutRequest $request): RedirectResponse
    {
        [$start, $end] = $request->window();
        $result = $this->availability->addBlackout($this->partner($request), $request->user(), $start, $end, (string) $request->validated('reason'));

        return $this->backWithToast(__('Time off added. :count open slot(s) in this period were blocked.', ['count' => $result['blocked']]));
    }

    /**
     * Remove time off the partner added themselves.
     */
    public function destroyBlackout(Request $request, ProviderBlackout $blackout): RedirectResponse
    {
        abort_unless((int) $blackout->provider_id === $this->partner($request)->id, 404);
        $reopened = $this->availability->removeBlackout($blackout, $request->user());

        return $this->backWithToast(__('Time off removed. :count slot(s) re-opened.', ['count' => $reopened]));
    }

    /**
     * Block one of the partner's slots.
     */
    public function block(PartnerSlotNoteRequest $request, AvailabilitySlot $slot): RedirectResponse
    {
        $this->ensureOwn($request, $slot);
        $this->availability->block($slot, $request->user(), (string) $request->validated('note'));

        return $this->backWithToast(__('Slot blocked.'));
    }

    /**
     * Re-open one of the partner's blocked slots.
     */
    public function unblock(PartnerSlotNoteRequest $request, AvailabilitySlot $slot): RedirectResponse
    {
        $this->ensureOwn($request, $slot);
        $this->availability->unblock($slot, $request->user(), $request->validated('note'));

        return $this->backWithToast(__('Slot re-opened.'));
    }

    /**
     * Delete one of the partner's open, never-reserved slots.
     */
    public function destroy(Request $request, AvailabilitySlot $slot): RedirectResponse
    {
        $this->ensureOwn($request, $slot);
        $this->availability->delete($slot, $request->user());

        return $this->backWithToast(__('Slot deleted.'));
    }

    /**
     * Another provider's slot is not found.
     */
    private function ensureOwn(Request $request, AvailabilitySlot $slot): void
    {
        abort_unless((int) $slot->provider_id === $this->partner($request)->id, 404);
    }
}
