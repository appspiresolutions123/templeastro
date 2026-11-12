<?php

use App\Models\Article;
use App\Models\Booking;
use App\Models\Festival;
use App\Models\HelpArticle;
use App\Models\LibraryCategory;
use App\Models\Page;
use App\Models\PaymentAttempt;
use App\Models\PilgrimagePackage;
use App\Models\PilgrimageTrip;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Refund;
use App\Models\Service;
use App\Models\SupportCase;
use App\Models\Temple;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
});

test('every public page renders with the full demo data', function () {
    $today = now('Asia/Kolkata')->toDateString();
    $paths = [
        '/en', '/te', '/en/search?q=puja', '/en/about', '/en/contact', '/en/help', '/en/help/'.HelpArticle::first()->slug,
        '/en/policies/terms', '/te/policies/cancellation-refunds', '/en/accessibility', '/en/temples', '/en/temples/location/telangana/hyderabad',
        '/en/temples/'.Temple::where('status', 'published')->first()->slug, '/en/panchangam/hyderabad/'.$today, '/te/panchangam/hyderabad/'.$today, '/en/panchangam/varanasi/'.$today,
        '/en/festivals', '/en/festivals/2026', '/en/dharma', '/en/dharma/'.Article::where('status', 'published')->first()->slug,
        '/en/poojas', '/en/poojas/category/homams', '/en/poojas/ganapathi-homam', '/en/priests', '/en/priests/venkata-ramana-sarma',
        '/en/astrology', '/en/astrology/experts', '/en/astrology/experts/sarada-devi-jyotishi', '/en/astrology/services/birth-chart-consultation',
        '/en/vastu', '/en/vastu/experts', '/en/vastu/experts/anirudh-vastu', '/en/vastu/services/residential-vastu-online-review',
        '/en/book/'.Service::first()->id.'/details', '/en/sign-in', '/sitemap.xml',
        '/en/about', '/te/accessibility', '/en/poojas?tradition=Smarta&duration=1-2h&city=hyderabad', '/en/astrology/experts?price=upto-1000',
        '/en/vastu/experts?service=residential-vastu-online-review', '/en/priests?tradition=Smarta', '/en/dharma/category/'.LibraryCategory::first()->slug.'?type=verse&sort=title',
    ];

    foreach ($paths as $path) {
        expect($this->get($path)->status())->toBe(200, "GET {$path}");
    }
});

test('every devotee account page renders for the demo devotee', function () {
    $devotee = User::where('email', 'devotee@templeastro.test')->first();
    $booking = Booking::where('user_id', $devotee->id)->where('status', 'confirmed')->first();

    foreach ([
        '/en/account', '/en/account/profile', '/en/account/preferences', '/en/account/participants', '/en/account/bookings', '/te/account/bookings',
        '/en/account/bookings/'.$booking->id, '/en/account/bookings/'.$booking->id.'/cancel', '/en/account/bookings/'.$booking->id.'/reschedule',
        '/en/account/bookings/'.$booking->id.'/receipt', '/en/account/support', '/en/account/privacy',
        '/en/account/family', '/te/account/family', '/en/account/dev-inbox', '/te/account/dev-inbox',
    ] as $path) {
        expect($this->actingAs($devotee)->get($path)->status())->toBe(200, "GET {$path}");
    }
});

test('every admin page renders for the super admin', function () {
    $super = User::where('email', 'superadmin@templeastro.test')->first();

    foreach ([
        '/admin', '/admin/bookings', '/admin/bookings/'.Booking::first()->id, '/admin/providers', '/admin/providers/create', '/admin/providers/'.Provider::first()->id,
        '/admin/availability', '/admin/services', '/admin/services/create', '/admin/services/'.Service::first()->id, '/admin/payments',
        '/admin/payments/'.PaymentAttempt::first()->id, '/admin/refunds', '/admin/refunds/'.Refund::first()->id, '/admin/support',
        '/admin/support/'.SupportCase::first()->id, '/admin/users', '/admin/users/'.User::where('email', 'devotee@templeastro.test')->value('id'),
        '/admin/content', '/admin/content/temple/'.Temple::first()->id, '/admin/content/article/'.Article::first()->id,
        '/admin/content/festival/'.Festival::first()->id, '/admin/content/help/'.HelpArticle::first()->id, '/admin/content/policy/'.PolicyVersion::first()->id,
        '/admin/reviews', '/admin/media', '/admin/imports', '/admin/access', '/admin/audit', '/admin/settings', '/admin/settings/locations',
        '/admin/settings/locales', '/admin/settings/policies', '/admin/settings/templates', '/settings/profile',
        '/admin/homepage', '/admin/categories', '/admin/reviews-moderation', '/admin/partner-changes', '/admin/panchangam', '/admin/panchangam/create', '/admin/providers?portal=enabled', '/admin/categories?tab=library', '/admin/content/page/'.Page::first()->id,
        '/admin/bookings?sort=newest&assignee=all', '/admin/payments?reconciled=no', '/admin/refunds?over_limit=1', '/admin/support?due=overdue',
        '/admin/outbox', '/admin/outbox?channel=mail&template=login_code',
    ] as $path) {
        expect($this->actingAs($super)->get($path)->status())->toBe(200, "GET {$path}");
    }

    $this->actingAs($super)->get('/settings/security')->assertRedirect(route('password.confirm'));
});

test('every pilgrimage page renders for the public, the devotee, the tour operator and the super admin', function () {
    $package = PilgrimagePackage::query()->where('status', 'published')->firstOrFail();
    $trip = PilgrimageTrip::query()->with('booking')->firstOrFail();
    $temple = $package->temples()->firstOrFail();

    foreach (['/en/pilgrimages', '/te/pilgrimages', '/en/pilgrimages?elderly=1&sort=price', '/en/pilgrimages/'.$package->slug, '/te/pilgrimages/'.$package->slug, '/en/temples/'.$temple->slug] as $path) {
        expect($this->get($path)->status())->toBe(200, "GET {$path}");
    }

    $devotee = User::where('email', 'devotee@templeastro.test')->first();
    expect($this->actingAs($devotee)->get('/en/account/bookings/'.$trip->booking_id)->status())->toBe(200);

    $operator = User::where('email', 'travel@templeastro.test')->first();
    foreach (['/partner', '/partner/packages', '/partner/packages/create', '/partner/packages/'.$package->id.'/edit', '/partner/departures', '/partner/trips', '/partner/trips/'.$trip->booking_id, '/partner/requests'] as $path) {
        expect($this->actingAs($operator)->get($path)->status())->toBe(200, "GET {$path}");
    }

    $super = User::where('email', 'superadmin@templeastro.test')->first();
    foreach (['/admin/pilgrimages', '/admin/pilgrimages/create', '/admin/pilgrimages/'.$package->id, '/admin/pilgrimages/operators', '/admin/trips', '/admin/trips/'.$trip->booking_id, '/admin/providers?type=tour_operator', '/admin/partner-changes?type=package', '/admin/bookings/'.$trip->booking_id] as $path) {
        expect($this->actingAs($super)->get($path)->status())->toBe(200, "GET {$path}");
    }
});
