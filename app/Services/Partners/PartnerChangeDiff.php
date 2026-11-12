<?php

namespace App\Services\Partners;

use App\Enums\DeliveryMode;
use App\Enums\PricingType;
use App\Models\City;
use App\Models\PartnerSubmission;
use App\Models\PilgrimagePackage;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Temple;
use App\Support\Money;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Field-by-field comparison between the live record and a partner proposal, formatted for
 * reviewers: prices in ₹, ids as names, arrays as lists and Telugu translations as their own rows.
 */
class PartnerChangeDiff
{
    /**
     * Friendlier labels than the column names.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'price_minor' => 'Price',
        'price_note' => 'Price note',
        'pricing_type' => 'Pricing',
        'service_category_id' => 'Category',
        'service_city_ids' => 'Service cities',
        'delivery_modes' => 'Delivery modes',
        'duration_minutes' => 'Duration',
        'lead_time_hours' => 'Lead time',
        'experience_years' => 'Experience',
        'image_path' => 'Image',
        'photo_path' => 'Photo',
        'temple_ids' => 'Temples visited',
        'departure_city_ids' => 'Departure cities',
        'price_adult_minor' => 'Price per adult',
        'price_child_minor' => 'Price per child',
        'duration_days' => 'Days',
        'duration_nights' => 'Nights',
        'cover_image_path' => 'Cover image',
        'elderly_friendly' => 'Elderly-friendly',
        'group_size_min' => 'Minimum group',
        'group_size_max' => 'Maximum group',
    ];

    /**
     * The live record the proposal changes (null for a new service).
     */
    public function liveRecord(PartnerSubmission $submission): ?Model
    {
        return match ($submission->subject_type) {
            PartnerSubmission::SUBJECT_PROFILE => $submission->provider,
            PartnerSubmission::SUBJECT_SERVICE, PartnerSubmission::SUBJECT_PRICE => $submission->subject_id ? Service::query()->find($submission->subject_id) : null,
            PartnerSubmission::SUBJECT_PACKAGE => $submission->subject_id ? PilgrimagePackage::query()->find($submission->subject_id) : null,
            default => null,
        };
    }

    /**
     * Diff rows in the shape the admin DiffView expects.
     *
     * @return list<array{field: string, label: string, before: mixed, after: mixed, changed: bool}>
     */
    public function rows(PartnerSubmission $submission): array
    {
        $data = $submission->data ?? [];
        $live = $this->liveRecord($submission);

        if ($submission->subject_type === PartnerSubmission::SUBJECT_PRICE) {
            $current = $live ? $submission->provider->services()->whereKey($live->getKey())->first()?->pivot?->price_minor : null;

            return [
                $this->row('catalog_price', 'Catalog price', $this->format('price_minor', $live?->getAttribute('price_minor')), $this->format('price_minor', $live?->getAttribute('price_minor'))),
                $this->row('price_minor', 'Partner price', $this->format('price_minor', $current), $this->format('price_minor', $data['price_minor'] ?? null)),
            ];
        }

        $rows = [];

        foreach ($data as $field => $value) {
            if ($field === 'translations') {
                continue;
            }

            $current = $field === 'temple_ids' && $live instanceof PilgrimagePackage ? $live->temples()->pluck('temples.id')->all() : $live?->getAttribute($field);
            $rows[] = $this->row($field, $this->label($field), $this->format($field, $current), $this->format($field, $value));
        }

        $liveTranslations = $live?->getAttribute('translations') ?? [];

        foreach ((array) ($data['translations'] ?? []) as $locale => $fields) {
            foreach ((array) $fields as $field => $value) {
                if ($field === 'approved') {
                    continue;
                }

                $language = $locale === 'te' ? 'Telugu' : strtoupper((string) $locale);
                $rows[] = $this->row("translations.{$locale}.{$field}", $this->label((string) $field)." ({$language})", $liveTranslations[$locale][$field] ?? null, $value);
            }
        }

        return $rows;
    }

    /**
     * Short heading for the subject (service title or provider name).
     */
    public function subjectLabel(PartnerSubmission $submission): string
    {
        return match ($submission->subject_type) {
            PartnerSubmission::SUBJECT_PROFILE => 'Profile · '.$submission->provider->name,
            PartnerSubmission::SUBJECT_PRICE => 'Price · '.($this->liveRecord($submission)?->getAttribute('title') ?? 'Service #'.$submission->subject_id),
            PartnerSubmission::SUBJECT_PACKAGE => $submission->subject_id === null
                ? 'New package · '.($submission->data['title'] ?? 'Untitled')
                : 'Package · '.($this->liveRecord($submission)?->getAttribute('title') ?? $submission->data['title'] ?? 'Package #'.$submission->subject_id),
            default => $submission->subject_id === null
                ? 'New service · '.($submission->data['title'] ?? 'Untitled')
                : 'Service · '.($this->liveRecord($submission)?->getAttribute('title') ?? $submission->data['title'] ?? 'Service #'.$submission->subject_id),
        };
    }

    /**
     * One diff row.
     *
     * @return array{field: string, label: string, before: mixed, after: mixed, changed: bool}
     */
    private function row(string $field, string $label, mixed $before, mixed $after): array
    {
        return [
            'field' => $field,
            'label' => $label,
            'before' => $before,
            'after' => $after,
            'changed' => $this->normalise($before) !== $this->normalise($after),
        ];
    }

    /**
     * Reviewer-friendly value.
     */
    private function format(string $field, mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        return match ($field) {
            'price_minor', 'price_adult_minor', 'price_child_minor' => Money::format((int) $value),
            'temple_ids' => $this->templeNames(array_map('intval', (array) $value)),
            'departure_city_ids' => City::query()->whereIn('id', (array) $value)->orderBy('name')->pluck('name')->all(),
            'itinerary' => collect((array) $value)->values()->map(fn ($day, $i) => 'Day '.($i + 1).': '.(is_array($day) ? ($day['title'] ?? '').(filled($day['details'] ?? null) ? ' — '.$day['details'] : '') : (string) $day))->all(),
            'elderly_friendly' => $value ? 'Yes' : 'No',
            'transport_mode' => PilgrimagePackage::TRANSPORT_MODES[$value] ?? $value,
            'stay_category' => PilgrimagePackage::STAY_CATEGORIES[$value] ?? $value,
            'pricing_type' => PricingType::tryFrom((string) $value) === PricingType::Quote ? 'Quote after review' : 'Fixed price',
            'service_category_id' => ServiceCategory::query()->whereKey($value)->value('name') ?? "Category #{$value}",
            'service_city_ids' => City::query()->whereIn('id', (array) $value)->orderBy('name')->pluck('name')->all(),
            'delivery_modes' => collect((array) $value)->map(fn ($mode) => DeliveryMode::tryFrom((string) $mode)?->label() ?? (string) $mode)->all(),
            'duration_minutes' => $value.' min',
            'lead_time_hours' => $value.' h',
            'experience_years' => $value.' years',
            default => $value,
        };
    }

    /**
     * Temple names in itinerary order.
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function templeNames(array $ids): array
    {
        $names = Temple::query()->whereIn('id', $ids)->pluck('name', 'id');

        return array_values(array_map(fn (int $id) => (string) ($names[$id] ?? "Temple #{$id}"), $ids));
    }

    /**
     * Label for a field.
     */
    private function label(string $field): string
    {
        return self::LABELS[$field] ?? Str::of($field)->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * Comparable string for change detection.
     */
    private function normalise(mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        return is_array($value) ? (string) json_encode($value) : trim((string) $value);
    }
}
