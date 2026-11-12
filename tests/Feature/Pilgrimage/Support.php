<?php

use App\Enums\ProviderType;
use App\Models\City;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\Provider;
use App\Models\Temple;
use App\Models\TourOperatorProfile;
use App\Models\User;
use App\Services\Pilgrimage\PilgrimagePackages;
use Database\Factories\PilgrimagePackageFactory;
use Illuminate\Support\Str;

/*
 * Shared fixtures for pilgrimage tests (loaded with require_once by each test file).
 */

if (! function_exists('tourOperatorPartner')) {
    /**
     * A tour operator with a partner portal login.
     *
     * @return array{0: User, 1: Provider}
     */
    function tourOperatorPartner(bool $verified = true): array
    {
        $user = User::factory()->create();
        $operator = $verified
            ? PilgrimagePackageFactory::verifiedOperator(['user_id' => $user->id, 'portal_enabled' => true])
            : Provider::factory()->ofType(ProviderType::TourOperator)->pending()->create(['user_id' => $user->id, 'portal_enabled' => true, 'delivery_modes' => []]);

        if (! $verified) {
            TourOperatorProfile::create(['provider_id' => $operator->id]);
        }

        return [$user, $operator];
    }

    /**
     * A published package (with its booking service) visiting the given temples, plus one departure.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: PilgrimagePackage, 1: PilgrimageDeparture}
     */
    function pilgrimagePackage(?Provider $operator = null, array $temples = [], array $attributes = [], int $seats = 30): array
    {
        $operator ??= PilgrimagePackageFactory::verifiedOperator();
        $temples = $temples ?: [Temple::factory()->create()];
        $package = PilgrimagePackage::factory()->create(['provider_id' => $operator->id, ...$attributes]);
        $package->temples()->sync(collect($temples)->values()->mapWithKeys(fn (Temple $t, int $i) => [$t->id => ['sort' => $i]])->all());
        app(PilgrimagePackages::class)->syncService($package);

        $departure = PilgrimageDeparture::factory()->create([
            'pilgrimage_package_id' => $package->id,
            'departure_city_id' => $package->departure_city_ids[0] ?? null,
            'seats_total' => $seats,
            'seats_left' => $seats,
        ]);

        return [$package->refresh(), $departure];
    }

    /**
     * Package form payload as the operator portal or admin form sends it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function packagePayload(array $overrides = []): array
    {
        $temple = Temple::factory()->create();
        $city = City::factory()->create();

        return [
            'title' => 'Srisailam weekend from Hyderabad',
            'summary' => 'Mallikarjuna darshan with a forest drive.',
            'description' => 'Two days in Srisailam.',
            'temple_ids' => [$temple->id],
            'departure_city_ids' => [$city->id],
            'duration_days' => 2,
            'duration_nights' => 1,
            'itinerary' => [
                ['title' => 'Drive to Srisailam', 'details' => 'Morning start.', 'te_title' => 'శ్రీశైలానికి ప్రయాణం', 'te_details' => ''],
                ['title' => 'Darshan and return', 'details' => '', 'te_title' => '', 'te_details' => ''],
                ['title' => '', 'details' => 'ignored blank day', 'te_title' => '', 'te_details' => ''],
            ],
            'inclusions' => ['AC car', ''],
            'exclusions' => ['Darshan tickets'],
            'transport_mode' => 'car',
            'stay_category' => 'standard',
            'group_size_min' => 2,
            'group_size_max' => 8,
            'elderly_friendly' => true,
            'accessibility_notes' => 'Short walks.',
            'cover_image_path' => null,
            'price_adult_rupees' => '4999',
            'price_child_rupees' => '2999',
            'cancellation_terms' => 'Full refund up to 5 days before.',
            'te_title' => 'హైదరాబాద్ నుండి శ్రీశైలం వారాంతం',
            'te_summary' => '',
            'te_description' => '',
            'te_cancellation_terms' => '',
            'te_accessibility_notes' => '',
            ...$overrides,
        ];
    }

    /**
     * Trip request payload.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function tripPayload(PilgrimageDeparture $departure, array $overrides = []): array
    {
        return [
            'departure_id' => $departure->id,
            'adults' => 2,
            'children' => 1,
            'seniors' => 1,
            'needs' => ['senior_care'],
            'travellers' => [['name' => 'Lakshmi Devi', 'age' => 64], ['name' => 'Ravi Kumar', 'age' => 40], ['name' => '', 'age' => '']],
            'contact_name' => 'Ravi Kumar',
            'contact_phone' => '+91 98480 12345',
            'notes' => 'Lower berth please.',
            'pooja' => null,
            'consent' => true,
            'submission_key' => (string) Str::ulid(),
            ...$overrides,
        ];
    }
}
