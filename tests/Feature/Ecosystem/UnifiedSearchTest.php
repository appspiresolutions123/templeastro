<?php

use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\HelpArticle;
use App\Models\Provider;
use App\Models\Temple;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('search covers every public type including help answers, with a help tab', function () {
    HelpArticle::create(['category' => 'payments', 'title' => 'How refunds reach your bank', 'slug' => 'refunds', 'summary' => 'Refund timelines', 'body' => 'x', 'status' => 'published']);
    HelpArticle::create(['category' => 'payments', 'title' => 'Draft refunds note', 'slug' => 'draft-refunds', 'body' => 'x', 'status' => 'draft']);

    $this->get('/en/search?q=refunds&type=help')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.help', 1)
            ->where('results.data.0.type', 'help')
            ->where('results.data.0.url', '/en/help/refunds')
            ->where('types', fn ($types) => collect($types)->pluck('value')->all() === ['services', 'providers', 'temples', 'festivals', 'articles', 'help']));
});

test('providers appear only while verified, published and bookable', function () {
    Provider::factory()->create(['name' => 'Raghava Deekshitulu']);
    Provider::factory()->pending()->create(['name' => 'Raghava Sharma']);
    Provider::factory()->create(['name' => 'Raghava Expired', 'verification_expires_at' => now()->subDay()]);

    $this->get('/en/search?q=raghava')
        ->assertInertia(fn (Assert $page) => $page->where('counts.providers', 1)->where('results.data.0.title', 'Raghava Deekshitulu'));
});

test('Telugu script queries match approved Telugu names', function () {
    Temple::factory()->create(['name' => 'Chilkur Balaji Temple', 'translations' => ['te' => ['name' => 'చిల్కూరు బాలాజీ ఆలయం', 'approved' => true]]]);
    Temple::factory()->create(['name' => 'Unapproved Temple', 'translations' => ['te' => ['name' => 'బాలాజీ గుడి', 'approved' => false]]]);
    $festival = Festival::factory()->create(['name' => 'Ugadi', 'translations' => ['te' => ['name' => 'ఉగాది', 'approved' => true]]]);
    FestivalOccurrence::factory()->for($festival)->on(now()->addMonth()->toDateString())->create();

    $this->get('/te/search?q='.urlencode('బాలాజీ'))
        ->assertInertia(fn (Assert $page) => $page->where('counts.temples', 1)->where('results.data.0.title', 'చిల్కూరు బాలాజీ ఆలయం'));

    $this->get('/te/search?q='.urlencode('ఉగాది'))
        ->assertInertia(fn (Assert $page) => $page->where('counts.festivals', 1));
});
