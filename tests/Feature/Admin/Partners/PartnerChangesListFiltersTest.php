<?php

use App\Enums\ProviderType;
use App\Enums\Role;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\User;
use App\Services\Partners\PartnerSubmissions;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * A pending profile proposal from a partner with the given name.
 */
function profileProposal(string $name, string $submittedAt): PartnerSubmission
{
    $user = User::factory()->create();
    $provider = Provider::factory()->ofType(ProviderType::Priest)->create(['name' => $name, 'user_id' => $user->id, 'portal_enabled' => true]);

    $submission = app(PartnerSubmissions::class)->submit($provider, $user, PartnerSubmission::SUBJECT_PROFILE, null, 'update', ['headline' => "New headline for {$name}"]);
    $submission->forceFill(['created_at' => $submittedAt])->save();

    return $submission;
}

test('partner changes can be searched by partner name, sorted and paged', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $older = profileProposal('Lakshmi Narayana', '2026-11-01 09:00:00');
    $newer = profileProposal('Ravi Teja', '2026-11-05 09:00:00');

    $ids = fn (string $query) => collect($this->actingAs($admin)->get('/admin/partner-changes?'.$query)->assertOk()
        ->viewData('page')['props']['changes']['data'])->pluck('id')->all();

    expect($ids(''))->toBe([$newer->id, $older->id])
        ->and($ids('status=pending&sort=submitted'))->toBe([$older->id, $newer->id])
        ->and($ids('q=lakshmi'))->toBe([$older->id]);

    $this->actingAs($admin)->get('/admin/partner-changes?per_page=10')
        ->assertInertia(fn (Assert $page) => $page
            ->where('changes.per_page', 10)
            ->where('counts.oldest_pending_at', fn ($value) => str_starts_with((string) $value, '2026-11-01')));
});

test('invalid partner change filters are dropped rather than rejected', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    profileProposal('Ravi Teja', '2026-11-05 09:00:00');

    $this->actingAs($admin)->get('/admin/partner-changes?status=exploded&type=nope&provider=x&from=yesterday&sort=secret')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('changes.data', 1)
            ->where('filters.status', '')
            ->where('filters.type', '')
            ->where('filters.provider', '')
            ->where('filters.from', '')
            ->where('filters.sort', ''));
});
