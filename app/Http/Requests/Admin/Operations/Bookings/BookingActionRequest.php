<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Enums\SlotStatus;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\ProviderBlackout;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * Base request for admin booking actions: permission check plus the optimistic `version`.
 * Used directly for actions without extra input (start review, mark in progress).
 */
class BookingActionRequest extends FormRequest
{
    /**
     * Permission required for this action.
     */
    protected function permission(): Permission
    {
        return Permission::ManageBookings;
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission($this->permission());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['version' => ['required', 'integer', 'min:1'], ...$this->actionRules()];
    }

    /**
     * Action-specific rules.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function actionRules(): array
    {
        return [];
    }

    /**
     * The booking version the operator was looking at.
     */
    public function expectedVersion(): int
    {
        return $this->integer('version');
    }

    /**
     * The booking bound to the route.
     */
    public function booking(): Booking
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');

        return $booking;
    }

    /**
     * Convert a rupee amount field to integer paise.
     */
    public function minorUnits(string $key): int
    {
        $value = $this->input($key);

        if ($value === null || $value === '') {
            return 0;
        }

        return (int) round(((float) $value) * 100);
    }

    /**
     * Rules for choosing either an open slot or a manual date and time (IST).
     *
     * @return array<string, array<mixed>>
     */
    protected function scheduleRules(bool $required = true): array
    {
        return [
            'slot_id' => ['nullable', 'integer', 'exists:availability_slots,id'],
            'starts_on' => [$required ? 'required_without:slot_id' : 'nullable', 'nullable', 'date_format:Y-m-d'],
            'starts_time' => [$required ? 'required_without:slot_id' : 'nullable', 'nullable', 'date_format:H:i'],
        ];
    }

    /**
     * Manual start time as a local string, or null when a slot was chosen.
     */
    public function manualStart(): ?string
    {
        if ($this->filled('slot_id') || ! $this->filled('starts_on') || ! $this->filled('starts_time')) {
            return null;
        }

        return $this->input('starts_on').' '.$this->input('starts_time');
    }

    /**
     * Manual start as UTC, interpreted in the booking timezone.
     */
    public function manualStartUtc(): ?Carbon
    {
        $start = $this->manualStart();

        return $start === null ? null : Carbon::parse($start, $this->booking()->timezone)->utc();
    }

    /**
     * Validate the chosen slot or manual time against the provider's calendar.
     */
    protected function validateSchedule(Validator $validator, ?int $providerId): void
    {
        $booking = $this->booking();

        if ($this->filled('slot_id')) {
            $slot = AvailabilitySlot::find($this->integer('slot_id'));

            if ($slot === null) {
                return;
            }

            if ($providerId !== null && $slot->provider_id !== $providerId) {
                $validator->errors()->add('slot_id', __('That slot belongs to a different provider.'));
            } elseif ($slot->starts_at->isPast()) {
                $validator->errors()->add('slot_id', __('That slot has already started.'));
            } elseif (! $slot->hasCapacity()) {
                $validator->errors()->add('slot_id', __('That slot is blocked or already fully held.'));
            }

            return;
        }

        $start = $this->manualStartUtc();

        if ($start === null || $providerId === null) {
            return;
        }

        if ($start->isPast()) {
            $validator->errors()->add('starts_on', __('Choose a start time in the future.'));

            return;
        }

        $end = $start->copy()->addMinutes($booking->service->duration_minutes);

        if ($conflict = $this->calendarConflict($providerId, $start, $end, $booking->id)) {
            $validator->errors()->add('starts_time', $conflict);
        }
    }

    /**
     * Describe a conflict with blocked/full slots or other confirmed appointments, if any.
     */
    protected function calendarConflict(int $providerId, CarbonInterface $start, CarbonInterface $end, ?string $ignoreBookingId = null): ?string
    {
        $blackout = ProviderBlackout::query()
            ->where('provider_id', $providerId)
            ->overlapping($start->toDateTimeString(), $end->toDateTimeString())
            ->value('reason');

        if ($blackout !== null) {
            return __('The provider is unavailable at this time (blackout: :reason).', ['reason' => $blackout]);
        }

        $slots = AvailabilitySlot::query()
            ->where('provider_id', $providerId)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->get();

        foreach ($slots as $slot) {
            if ($slot->status === SlotStatus::Blocked) {
                return __('The provider has blocked this time.');
            }

            if ($slot->usedCapacity() >= $slot->capacity) {
                return __('The provider is already fully booked at this time.');
            }
        }

        $clash = Booking::query()
            ->where('assigned_provider_id', $providerId)
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::InProgress, BookingStatus::RescheduleRequested, BookingStatus::CancellationRequested])
            ->where('scheduled_start', '<', $end)
            ->where('scheduled_end', '>', $start)
            ->value('reference');

        return $clash ? __('The provider already has booking :reference at this time.', ['reference' => $clash]) : null;
    }
}
