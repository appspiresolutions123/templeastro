<?php

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\User;

beforeEach(fn () => $this->withoutVite());

/**
 * Console links and the permissions that show them in the sidebar
 * (mirrors resources/js/components/admin/nav.ts).
 *
 * @return array<string, list<string>>
 */
function consoleNavigation(): array
{
    return [
        '/admin' => [],
        '/admin/bookings' => ['bookings.view'],
        '/admin/availability' => ['availability.manage'],
        '/admin/services' => ['services.manage'],
        '/admin/outbox' => ['messages.view'],
        '/admin/payments' => ['payments.view'],
        '/admin/refunds' => ['payments.view', 'refunds.request'],
        '/admin/support' => ['support.manage'],
        '/admin/users' => ['users.view'],
        '/admin/reviews-moderation' => ['reviews.moderate'],
        '/admin/providers' => ['providers.manage'],
        '/admin/partner-changes' => ['partners.review'],
        '/admin/trips' => ['pilgrimage.trips'],
        '/admin/pilgrimages' => ['pilgrimage.manage'],
        '/admin/pilgrimages/operators' => ['pilgrimage.manage'],
        '/admin/homepage' => ['content.edit'],
        '/admin/content' => ['content.edit', 'content.temples', 'content.festivals', 'content.library'],
        '/admin/panchangam' => ['content.edit', 'content.panchangam', 'content.review'],
        '/admin/reviews' => ['content.review'],
        '/admin/categories' => ['services.manage', 'content.edit'],
        '/admin/media' => ['media.manage'],
        '/admin/imports' => ['imports.manage'],
        '/admin/access' => ['access.manage'],
        '/admin/audit' => ['audit.view'],
        '/admin/settings' => ['settings.manage'],
    ];
}

test('every sidebar link a role can see opens, and every hidden one is forbidden', function (Role $role) {
    $user = User::factory()->staff($role)->create();
    $permissions = $user->permissionValues();

    foreach (consoleNavigation() as $href => $required) {
        $visible = $required === [] || array_intersect($required, $permissions) !== [];
        $status = $this->actingAs($user)->get($href)->getStatusCode();

        expect($visible ? $status === 200 : $status === 403)
            ->toBeTrue("{$role->value} → {$href} returned {$status} but the link is ".($visible ? 'shown' : 'hidden'));
    }
})->with(Role::cases());

test('sidebar counts only include queues the viewer may act on', function () {
    Booking::factory()->status(BookingStatus::Submitted)->create();

    $this->actingAs(User::factory()->staff(Role::BookingOperator)->create())
        ->getJson('/admin/console/counts')
        ->assertOk()
        ->assertJsonPath('counts.bookings', 1)
        ->assertJsonMissingPath('counts.refunds');

    $this->actingAs(User::factory()->staff(Role::TempleContributor)->create())
        ->getJson('/admin/console/counts')
        ->assertOk()
        ->assertJsonMissingPath('counts.bookings');
});

test('console endpoints are staff only', function () {
    $this->getJson('/admin/console/counts')->assertUnauthorized();
    $this->getJson('/admin/console/search?q=TA-')->assertUnauthorized();
});

test('devotees cannot use the console endpoints', function () {
    $this->actingAs(User::factory()->create())->getJson('/admin/console/counts')->assertForbidden();
    $this->actingAs(User::factory()->create())->getJson('/admin/console/search?q=TA-')->assertForbidden();
});

test('quick search finds bookings by reference and accounts only by exact email, per permission', function () {
    $devotee = User::factory()->create(['email' => 'devotee.search@example.test']);
    $booking = Booking::factory()->status(BookingStatus::Confirmed)->create(['user_id' => $devotee->id]);
    $operator = User::factory()->staff(Role::BookingOperator)->create();

    $titles = fn (User $viewer, string $q) => collect($this->actingAs($viewer)->getJson('/admin/console/search?q='.urlencode($q))->assertOk()->json('results'))->pluck('title')->all();

    expect($titles($operator, strtolower(substr($booking->reference, 0, 6))))->toContain($booking->reference)
        ->and($titles($operator, 'devotee.search@example.test'))->toContain($booking->reference)
        ->and($titles($operator, 'devotee.search'))->not->toContain($devotee->name)
        ->and($titles(User::factory()->staff(Role::TempleContributor)->create(), $booking->reference))->toBe([])
        ->and($titles($operator, 'x'))->toBe([]);

    $support = User::factory()->staff(Role::SupportAgent)->create();
    $account = collect($this->actingAs($support)->getJson('/admin/console/search?q=devotee.search@example.test')->json('results'))
        ->firstWhere('group', 'Accounts');

    expect($account)->not->toBeNull()
        ->and($account['subtitle'])->not->toBe('devotee.search@example.test');
});
