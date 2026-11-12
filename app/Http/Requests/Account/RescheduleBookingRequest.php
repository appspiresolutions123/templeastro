<?php

namespace App\Http\Requests\Account;

use App\Enums\ServiceDomain;
use App\Models\Booking;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RescheduleBookingRequest extends FormRequest
{
    /**
     * Preferred time-of-day windows (IST).
     *
     * @var list<string>
     */
    public const WINDOWS = ['morning', 'afternoon', 'evening'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->isTrip()) {
            return [
                'departure_id' => ['required', 'integer'],
                'note' => ['nullable', 'string', 'max:500'],
                'confirm' => ['accepted'],
                'version' => ['required', 'integer', 'min:1'],
            ];
        }

        return [
            'preferred_date' => ['required', 'date_format:Y-m-d', 'after:'.now('Asia/Kolkata')->addDay()->toDateString(), 'before_or_equal:'.now('Asia/Kolkata')->addDays(90)->toDateString()],
            'preferred_window' => ['required', Rule::in(self::WINDOWS)],
            'note' => ['nullable', 'string', 'max:500'],
            'confirm' => ['accepted'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'preferred_date.required' => __('Choose a new preferred date.'),
            'preferred_date.after' => __('Choose a date at least two days from today.'),
            'preferred_date.before_or_equal' => __('Choose a date within the next 90 days.'),
            'preferred_window.required' => __('Choose a time window.'),
            'departure_id.required' => __('Choose the departure you would like to move to.'),
            'confirm.accepted' => __('Confirm that you understand your current time stays reserved until a new one is confirmed.'),
        ];
    }

    /**
     * Whether the booking is a pilgrimage trip (moves between departures instead of dates).
     */
    public function isTrip(): bool
    {
        $booking = $this->route('booking');

        return $booking instanceof Booking && $booking->domain === ServiceDomain::Pilgrimage;
    }
}
