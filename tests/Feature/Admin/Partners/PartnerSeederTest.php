<?php

use App\Enums\Role;
use App\Models\PartnerSubmission;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\CitySeeder;
use Database\Seeders\PartnerSeeder;
use Database\Seeders\PolicySeeder;
use Database\Seeders\StaffSeeder;

test('the partner seeder creates demo logins, contributors and one pending change per type, idempotently', function () {
    $this->seed([CitySeeder::class, StaffSeeder::class, PolicySeeder::class, CatalogSeeder::class, PartnerSeeder::class]);
    $this->seed(PartnerSeeder::class);

    foreach (['astrologer' => 'sarada-devi-jyotishi', 'pandit' => 'venkata-ramana-sarma', 'vastu' => 'anirudh-vastu'] as $login => $slug) {
        $partner = User::query()->where('email', "{$login}@templeastro.test")->firstOrFail();

        expect($partner->is_staff)->toBeFalse()
            ->and($partner->isPartner())->toBeTrue()
            ->and($partner->provider->slug)->toBe($slug);
    }

    foreach (['temples' => Role::TempleContributor, 'festivals' => Role::FestivalContributor, 'panchangam' => Role::PanchangamContributor, 'library' => Role::LibraryContributor] as $login => $role) {
        $staff = User::query()->where('email', "{$login}@templeastro.test")->firstOrFail();

        expect($staff->hasRole($role))->toBeTrue()
            ->and($staff->roleGrants()->count())->toBe(1);
    }

    expect(PartnerSubmission::query()->pending()->pluck('subject_type')->sort()->values()->all())->toBe(['price', 'profile', 'service'])
        ->and(User::query()->where('email', 'like', '%@templeastro.test')->where('is_staff', false)->count())->toBe(3);
});
