<?php

namespace App\Http\Requests\Partner;

use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The partner's own time off (leave, travel), entered in their timezone.
 */
class StorePartnerBlackoutRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->attributes->get('partnerProvider') instanceof Provider;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'starts_time' => ['required', 'date_format:H:i'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'ends_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ];
    }

    /**
     * The period must start in the future, end after it starts and span at most 180 days.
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

                if ($start->lte(now())) {
                    $validator->errors()->add('starts_on', __('Time off must start in the future.'));
                } elseif ($end->lte($start)) {
                    $validator->errors()->add('ends_on', __('Time off must end after it starts.'));
                } elseif ($start->diffInDays($end) > 180) {
                    $validator->errors()->add('ends_on', __('Time off can cover at most 180 days.'));
                }
            },
        ];
    }

    /**
     * The period in UTC, interpreted in the partner's timezone.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(): array
    {
        /** @var Provider $provider */
        $provider = $this->attributes->get('partnerProvider');
        $timezone = $provider->timezone ?: 'Asia/Kolkata';

        return [
            CarbonImmutable::parse($this->input('starts_on').' '.$this->input('starts_time'), $timezone)->utc(),
            CarbonImmutable::parse($this->input('ends_on').' '.$this->input('ends_time'), $timezone)->utc(),
        ];
    }
}
