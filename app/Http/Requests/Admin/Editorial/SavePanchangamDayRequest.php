<?php

namespace App\Http\Requests\Admin\Editorial;

use App\Models\City;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One manually entered Panchangam day. Times are local to the city; limb transitions carry
 * their full civil date (YYYY-MM-DDTHH:MM) and are stored as ISO-8601 with offset.
 */
class SavePanchangamDayRequest extends FormRequest
{
    /** The four limbs (anga) recorded with an end time and the following element. */
    public const LIMBS = ['tithi', 'nakshatra', 'yoga', 'karana'];

    /** Supported month conventions. */
    public const CONVENTIONS = ['amanta', 'purnimanta'];

    /**
     * Route middleware performs the permission check.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $clock = ['nullable', 'date_format:H:i'];
        $limbs = collect(self::LIMBS)->flatMap(fn (string $limb) => [
            $limb => ['required', 'array'],
            "{$limb}.name" => ['required', 'string', 'max:80'],
            "{$limb}.ends_at" => ['nullable', 'date_format:Y-m-d\TH:i'],
            "{$limb}.next" => ['nullable', 'string', 'max:80'],
        ])->all();

        return [
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'convention' => ['required', Rule::in(self::CONVENTIONS)],
            'timezone' => ['required', 'timezone:all'],
            'weekday' => ['nullable', 'string', 'max:16'],
            'sunrise' => $clock,
            'sunset' => $clock,
            'moonrise' => $clock,
            'samvatsara' => ['nullable', 'string', 'max:60'],
            'ayana' => ['nullable', 'string', 'max:60'],
            'ritu' => ['nullable', 'string', 'max:60'],
            'masa' => ['nullable', 'string', 'max:60'],
            'paksha' => ['nullable', 'string', 'max:60'],
            ...$limbs,
            'windows' => ['array', 'max:12'],
            'windows.*.kind' => ['required', Rule::in(['auspicious', 'inauspicious'])],
            'windows.*.name' => ['required', 'string', 'max:80'],
            'windows.*.starts' => ['required', 'date_format:H:i'],
            'windows.*.ends' => ['required', 'date_format:H:i'],
            'windows.*.note' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'source' => ['required', 'string', 'max:255'],
            'source_rights' => ['required', 'string', 'max:255'],
            'change_summary' => ['nullable', 'string', 'max:255'],
            'submit_for_review' => ['boolean'],
        ];
    }

    /**
     * Cross-field checks shared with the CSV importer: supported city, matching timezone and
     * weekday, and transitions on this date or the next.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $city = City::query()->find($this->integer('city_id'));
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('date'), (string) $this->input('timezone'));

            if ($city && ! $city->is_panchangam_supported) {
                $validator->errors()->add('city_id', "{$city->name} is not a supported Panchangam city. Enable it in Settings → Locations first.");
            }

            if ($city && $city->timezone !== $this->input('timezone')) {
                $validator->errors()->add('timezone', "Timezone does not match {$city->name} ({$city->timezone}).");
            }

            if (filled($this->input('weekday')) && strcasecmp((string) $this->input('weekday'), $date->format('l')) !== 0) {
                $validator->errors()->add('weekday', "{$this->input('date')} is a {$date->format('l')}.");
            }

            foreach (self::LIMBS as $limb) {
                $endsAt = $this->input("{$limb}.ends_at");

                if (! filled($endsAt)) {
                    continue;
                }

                $moment = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', (string) $endsAt, (string) $this->input('timezone'));

                if ($moment->lt($date) || $moment->gte($date->addDays(2))) {
                    $validator->errors()->add("{$limb}.ends_at", 'The transition must fall on this date or the following day.');
                }
            }
        }];
    }

    /**
     * Validated values in the panchangam_days attribute shape the public page reads.
     *
     * @return array<string, mixed>
     */
    public function dayAttributes(): array
    {
        $data = $this->validated();
        $timezone = $data['timezone'];
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], $timezone);
        $clock = fn (?string $value) => filled($value) ? $value.':00' : null;
        $limb = fn (array $value) => array_filter([
            'name' => trim($value['name']),
            'ends_at' => filled($value['ends_at'] ?? null)
                ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value['ends_at'], $timezone)->toIso8601String()
                : null,
            'next' => filled($value['next'] ?? null) ? trim($value['next']) : null,
        ], fn ($v) => $v !== null);

        return [
            'timezone' => $timezone,
            'weekday' => filled($data['weekday'] ?? null) ? ucfirst(strtolower($data['weekday'])) : $date->format('l'),
            'sunrise' => $clock($data['sunrise'] ?? null),
            'sunset' => $clock($data['sunset'] ?? null),
            'moonrise' => $clock($data['moonrise'] ?? null),
            'samvatsara' => $data['samvatsara'] ?? null,
            'ayana' => $data['ayana'] ?? null,
            'ritu' => $data['ritu'] ?? null,
            'masa' => $data['masa'] ?? null,
            'paksha' => $data['paksha'] ?? null,
            ...collect(self::LIMBS)->mapWithKeys(fn (string $name) => [$name => $limb($data[$name])])->all(),
            'windows' => collect($data['windows'] ?? [])->map(fn (array $window) => array_filter([
                'kind' => $window['kind'],
                'name' => trim($window['name']),
                'starts' => $window['starts'].':00',
                'ends' => $window['ends'].':00',
                'note' => filled($window['note'] ?? null) ? trim($window['note']) : null,
            ], fn ($v) => $v !== null))->values()->all(),
            'notes' => $data['notes'] ?? null,
            'source' => $data['source'],
            'source_rights' => $data['source_rights'],
        ];
    }
}
