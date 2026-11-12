<?php

namespace App\Http\Requests\Booking;

use App\Enums\BirthTimeCertainty;
use App\Enums\DeliveryMode;
use App\Enums\ServiceDomain;
use App\Models\City;
use App\Models\Service;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Service-specific intake for the booking wizard (P S06, A S05, V S05).
 *
 * Only the data needed to fulfil the service is collected: address only for
 * home/on-site modes, gotra and birth time may be unknown (AC 15).
 */
class StoreBookingDetailsRequest extends FormRequest
{
    public const PROPERTY_TYPES = ['apartment', 'independent_house', 'villa', 'plot', 'shop', 'office'];

    public const DIRECTIONS = ['n', 'ne', 'e', 'se', 's', 'sw', 'w', 'nw', 'unknown'];

    private ?Service $resolvedService = null;

    /**
     * Anyone may fill the details step; submission requires sign-in later.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The service being booked.
     */
    public function service(): Service
    {
        return $this->resolvedService ??= Service::query()
            ->whereIn('status', ['published', 'paused'])
            ->findOrFail((int) $this->route('serviceId'));
    }

    /**
     * Whether the chosen mode needs a physical address.
     */
    public function needsAddress(): bool
    {
        return (bool) DeliveryMode::tryFrom((string) $this->input('mode'))?->needsAddress();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $service = $this->service();
        $needsAddress = $this->needsAddress();

        $rules = [
            'mode' => ['required', 'string', Rule::in($service->delivery_modes ?? [])],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'string', 'regex:/^\+?[0-9][0-9\s\-()]{6,19}$/'],
            // A service that lists no languages does not ask for one.
            'language' => $service->languages ? ['required', 'string', Rule::in($service->languages)] : ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'city_id' => $needsAddress
                ? ['required', 'integer', Rule::exists('cities', 'id')]
                : ['nullable', 'integer', Rule::exists('cities', 'id')],
            'postcode' => $needsAddress ? ['required', 'regex:/^\d{6}$/'] : ['nullable', 'regex:/^\d{6}$/'],
            'address' => $needsAddress ? ['required', 'string', 'min:8', 'max:500'] : ['nullable', 'string', 'max:500'],
        ];

        return [...$rules, ...$this->answerRules($service), ...match ($service->domain) {
            ServiceDomain::Pooja => $this->poojaRules($service),
            ServiceDomain::Astrology => $this->astrologyRules($service),
            ServiceDomain::Vastu => $this->vastuRules(),
        }];
    }

    /**
     * Rules for the service's own intake questions (AD S09): required ones are enforced here.
     *
     * @return array<string, array<mixed>>
     */
    private function answerRules(Service $service): array
    {
        $rules = ['answers' => ['nullable', 'array']];

        foreach ($service->intake_questions ?? [] as $question) {
            $key = 'answers.'.$question['key'];
            $presence = ($question['required'] ?? false) ? 'required' : 'nullable';

            $rules[$key] = match ($question['type'] ?? 'text') {
                'textarea' => [$presence, 'string', 'max:2000'],
                'select' => [$presence, 'string', Rule::in($question['options'] ?? [])],
                'yes_no' => [$presence, Rule::in(['yes', 'no'])],
                default => [$presence, 'string', 'max:300'],
            };
        }

        return $rules;
    }

    /**
     * Postcode coverage is checked before the address is accepted (F01 step 1, F03).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->needsAddress() || $validator->errors()->hasAny(['mode', 'city_id', 'postcode'])) {
                    return;
                }

                $service = $this->service();
                $city = City::find((int) $this->input('city_id'));
                $covered = $city !== null
                    && in_array($city->id, $service->service_city_ids ?? [], true)
                    && $city->coversPostcode((string) $this->input('postcode'));

                if ($covered) {
                    return;
                }

                $validator->errors()->add('postcode', in_array('online', $service->delivery_modes ?? [], true)
                    ? __('We do not serve this postcode for visits yet. You can switch to the online option — your other details stay as entered.')
                    : __('We do not serve this postcode for visits yet. Choose another supported city or contact support.'));
            },
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $answers = collect($this->service()->intake_questions ?? [])
            ->mapWithKeys(fn (array $question) => ['answers.'.$question['key'] => app()->getLocale() === 'te' && filled($question['label_te'] ?? null) ? $question['label_te'] : $question['label']])
            ->all();

        return [
            ...$answers,
            'mode' => __('Mode'),
            'contact_name' => __('Contact name'),
            'contact_phone' => __('Phone number'),
            'language' => __('Language'),
            'city_id' => __('City'),
            'postcode' => __('Postcode'),
            'address' => __('Address'),
            'participants' => __('Participants'),
            'participants.*.name' => __('Participant name'),
            'goal' => __('Consultation goal'),
            'questions.*' => __('Question'),
            'participant.name' => __('Name'),
            'participant.birth_date' => __('Birth date'),
            'participant.birth_time' => __('Birth time'),
            'participant.birth_time_certainty' => __('Birth time certainty'),
            'participant.birth_place_text' => __('Birthplace'),
            'property_type' => __('Property type'),
            'broad_location' => __('Area or locality'),
            'entrance_facing' => __('Main entrance facing'),
            'plan_north' => __('North on the plan'),
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_phone.regex' => __('Enter a phone number with 7 to 20 digits, e.g. +91 98765 43210.'),
            'postcode.regex' => __('Enter a 6-digit PIN code.'),
            'participant.birth_date.before_or_equal' => __('Birth date cannot be in the future.'),
            'participant.birth_time.required_unless' => __('Enter the birth time, or choose “Unknown”.'),
            'participant.birth_place_text.required_without' => __('Choose a birthplace city or type the place name.'),
            'participant_permission.accepted' => __('Confirm you have permission to share this person’s details.'),
            'participants.required' => __('Add at least one participant.'),
            'participants.min' => __('This service needs at least :min participants.'),
            'participants.max' => __('This service allows at most :max participants.'),
            'answers.*.required' => __('Please answer this question.'),
            'answers.*.in' => __('Choose one of the listed options.'),
        ];
    }

    /**
     * Pooja intake: participants with optional gotra, tradition only when relevant.
     *
     * @return array<string, mixed>
     */
    private function poojaRules(Service $service): array
    {
        $min = max(1, (int) ($service->eligibility['min_participants'] ?? 1));
        $max = min(8, (int) ($service->eligibility['max_participants'] ?? 8));

        return [
            'participants' => ['required', 'array', 'min:'.$min, 'max:'.max($min, $max)],
            'participants.*.name' => ['required', 'string', 'max:80'],
            'participants.*.relation' => ['nullable', 'string', 'max:40'],
            'participants.*.gotra' => ['nullable', 'string', 'max:60'],
            'participants.*.gotra_unknown' => ['boolean'],
            'tradition' => ['nullable', 'string', 'max:60'],
            'purpose' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Astrology intake: goal, up to three questions, minimal birth details.
     *
     * @return array<string, mixed>
     */
    private function astrologyRules(Service $service): array
    {
        $today = now('Asia/Kolkata')->toDateString();

        return [
            'goal' => ['required', 'string', 'max:500'],
            'questions' => ['nullable', 'array', 'max:3'],
            'questions.*' => ['nullable', 'string', 'max:300'],
            'participant' => ['required', 'array'],
            'participant.name' => ['required', 'string', 'max:80'],
            'participant.relation' => ['nullable', 'string', 'max:40'],
            'participant.birth_date' => [$service->requires_birth_details ? 'required' : 'nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.$today],
            'participant.birth_time_certainty' => ['required', Rule::enum(BirthTimeCertainty::class)],
            'participant.birth_time' => ['nullable', 'required_unless:participant.birth_time_certainty,unknown', 'date_format:H:i'],
            'participant.birth_place_city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')],
            'participant.birth_place_text' => ['nullable', 'required_without:participant.birth_place_city_id', 'string', 'max:120'],
            'for_another_adult' => ['boolean'],
            'participant_permission' => ['exclude_unless:for_another_adult,true', 'accepted'],
        ];
    }

    /**
     * Vastu intake: property scope and orientation; full address only on-site.
     *
     * @return array<string, mixed>
     */
    private function vastuRules(): array
    {
        return [
            'property_type' => ['required', Rule::in(self::PROPERTY_TYPES)],
            'broad_location' => ['required', 'string', 'max:120'],
            'goal' => ['required', 'string', 'max:500'],
            'entrance_facing' => ['nullable', Rule::in(self::DIRECTIONS)],
            'plan_north' => ['nullable', Rule::in(self::DIRECTIONS)],
        ];
    }
}
