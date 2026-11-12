<?php

namespace App\Http\Controllers\Partner\Pilgrimage\Concerns;

use App\Models\City;
use App\Models\PilgrimagePackage;
use App\Models\Temple;

/**
 * Package form values and option lists shared by the operator portal and the admin pages.
 */
trait PresentsPackages
{
    /**
     * Live package values in form shape (prices in rupees).
     *
     * @return array<string, mixed>
     */
    protected function packageValues(PilgrimagePackage $package): array
    {
        $te = $package->translations['te'] ?? [];

        return [
            'id' => $package->id,
            'slug' => $package->slug,
            'status' => $package->status,
            'title' => $package->title,
            'summary' => $package->summary,
            'description' => $package->description,
            'temple_ids' => $package->temples()->pluck('temples.id')->map(fn ($id) => (int) $id)->all(),
            'departure_city_ids' => array_map('intval', $package->departure_city_ids ?? []),
            'duration_days' => $package->duration_days,
            'duration_nights' => $package->duration_nights,
            'itinerary' => collect($package->itinerary ?? [])->map(fn (array $day) => [
                'title' => $day['title'] ?? '',
                'details' => $day['details'] ?? '',
                'te_title' => $day['te_title'] ?? '',
                'te_details' => $day['te_details'] ?? '',
            ])->values()->all(),
            'inclusions' => array_values($package->inclusions ?? []),
            'exclusions' => array_values($package->exclusions ?? []),
            'transport_mode' => $package->transport_mode,
            'stay_category' => $package->stay_category,
            'group_size_min' => $package->group_size_min,
            'group_size_max' => $package->group_size_max,
            'elderly_friendly' => $package->elderly_friendly,
            'accessibility_notes' => $package->accessibility_notes,
            'cover_image_path' => $package->cover_image_path,
            'cover_image_url' => $package->cover_image_path ? asset($package->cover_image_path) : null,
            'price_adult_rupees' => $package->price_adult_minor / 100,
            'price_child_rupees' => $package->price_child_minor !== null ? $package->price_child_minor / 100 : null,
            'cancellation_terms' => $package->cancellation_terms,
            'te' => [
                'title' => $te['title'] ?? '',
                'summary' => $te['summary'] ?? '',
                'description' => $te['description'] ?? '',
                'cancellation_terms' => $te['cancellation_terms'] ?? '',
                'accessibility_notes' => $te['accessibility_notes'] ?? '',
            ],
        ];
    }

    /**
     * Option lists for the package form.
     *
     * @return array<string, mixed>
     */
    protected function packageOptions(): array
    {
        return [
            'temples' => Temple::query()->published()->with('city')->orderBy('name')->get()
                ->map(fn (Temple $temple) => ['value' => $temple->id, 'label' => (string) $temple->translated('name').($temple->city ? ' · '.$temple->city->translated('name') : '')])
                ->values()->all(),
            'cities' => City::query()->orderBy('name')->get()
                ->map(fn (City $city) => ['value' => $city->id, 'label' => (string) $city->translated('name')])
                ->values()->all(),
            'transport' => collect(PilgrimagePackage::TRANSPORT_MODES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => __($label)])->values()->all(),
            'stays' => collect(PilgrimagePackage::STAY_CATEGORIES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => __($label)])->values()->all(),
        ];
    }

    /**
     * List row for package tables.
     *
     * @return array<string, mixed>
     */
    protected function packageRow(PilgrimagePackage $package): array
    {
        return [
            ...$package->toCard(),
            'status' => $package->status,
            'status_label' => __(PilgrimagePackage::STATUSES[$package->status] ?? ucfirst($package->status)),
            'visible' => $package->isVisible(),
            'operator_id' => $package->provider_id,
            'operator_name' => $package->operator?->name,
            'departures_count' => $package->departures_count ?? $package->departures()->count(),
            'updated_at' => $package->updated_at?->toIso8601String(),
        ];
    }
}
