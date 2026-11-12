<?php

namespace App\Http\Requests\Admin\Operations\Availability;

use App\Enums\Permission;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A blackout range entered in the provider's timezone (AD S07).
 */
class StoreBlackoutRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(Permission::ManageAvailability) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'starts_time' => ['required', 'date_format:H:i'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'ends_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ];
    }

    /**
     * The range must end after it starts, end in the future and span at most 180 days.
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

                [$start, $end] = $this->window();

                if ($end->lte($start)) {
                    $validator->errors()->add('ends_on', 'The blackout must end after it starts.');
                } elseif ($end->lte(now())) {
                    $validator->errors()->add('ends_on', 'The blackout must end in the future.');
                } elseif ($start->diffInDays($end) > 180) {
                    $validator->errors()->add('ends_on', 'A blackout can cover at most 180 days.');
                }
            },
        ];
    }

    /**
     * The provider the blackout applies to.
     */
    public function provider(): Provider
    {
        return Provider::findOrFail($this->integer('provider_id'));
    }

    /**
     * The range in UTC, interpreted in the provider's timezone.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(): array
    {
        $timezone = $this->provider()->timezone;

        return [
            CarbonImmutable::parse($this->input('starts_on').' '.$this->input('starts_time'), $timezone)->utc(),
            CarbonImmutable::parse($this->input('ends_on').' '.$this->input('ends_time'), $timezone)->utc(),
        ];
    }
}
