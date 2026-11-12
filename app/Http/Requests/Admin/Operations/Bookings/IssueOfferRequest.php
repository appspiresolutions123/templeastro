<?php

namespace App\Http\Requests\Admin\Operations\Bookings;

use App\Models\Provider;
use Illuminate\Validation\Validator;

class IssueOfferRequest extends BookingActionRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function actionRules(): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:10000000'];

        return [
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
            ...$this->scheduleRules(),
            'mode' => ['nullable', 'string', 'in:home,online,on_site,phone'],
            'base' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'materials' => $money,
            'travel' => $money,
            'platform_fee' => $money,
            'tax' => $money,
            'notes' => ['nullable', 'string', 'max:2000'],
            'expires_in_hours' => ['required', 'integer', 'min:1', 'max:168'],
        ];
    }

    /**
     * Provider must be bookable and linked to the service; the time must be free.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $booking = $this->booking();
                $provider = Provider::find($this->integer('provider_id'));

                if ($provider === null || ! $provider->isBookable()) {
                    $validator->errors()->add('provider_id', __('This provider is not approved for new assignments.'));

                    return;
                }

                if (! $booking->service->providers()->whereKey($provider->id)->exists()) {
                    $validator->errors()->add('provider_id', __('This provider is not linked to the service.'));

                    return;
                }

                if ($this->filled('mode') && ! in_array($this->input('mode'), $booking->service->delivery_modes ?? [], true)) {
                    $validator->errors()->add('mode', __('The service is not offered in that mode.'));
                }

                if ($this->totalMinor() <= 0) {
                    $validator->errors()->add('base', __('The offer total must be greater than zero.'));
                }

                $this->validateSchedule($validator, $provider->id);
            },
        ];
    }

    /**
     * Offer total in paise.
     */
    public function totalMinor(): int
    {
        return $this->minorUnits('base') + $this->minorUnits('materials') + $this->minorUnits('travel')
            + $this->minorUnits('platform_fee') + $this->minorUnits('tax');
    }

    /**
     * Data for QuoteService::issue().
     *
     * @return array{provider_id: int, slot_id: int|null, starts_at: string, mode: string|null, base_minor: int, materials_minor: int, travel_minor: int, platform_fee_minor: int, tax_minor: int, notes: string|null, expires_in_hours: int}
     */
    public function quoteData(): array
    {
        return [
            'provider_id' => $this->integer('provider_id'),
            'slot_id' => $this->filled('slot_id') ? $this->integer('slot_id') : null,
            'starts_at' => (string) $this->manualStart(),
            'mode' => $this->input('mode') ?: null,
            'base_minor' => $this->minorUnits('base'),
            'materials_minor' => $this->minorUnits('materials'),
            'travel_minor' => $this->minorUnits('travel'),
            'platform_fee_minor' => $this->minorUnits('platform_fee'),
            'tax_minor' => $this->minorUnits('tax'),
            'notes' => $this->input('notes') ?: null,
            'expires_in_hours' => $this->integer('expires_in_hours', 48),
        ];
    }
}
