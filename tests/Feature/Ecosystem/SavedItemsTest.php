<?php

use App\Models\Article;
use App\Models\Provider;
use App\Models\SavedItem;
use App\Models\Temple;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
});

test('a devotee saves and un-saves a temple and the save buttons know about it', function () {
    $temple = Temple::factory()->create();

    $this->actingAs($this->user)->post('/en/account/saved', ['type' => 'temple', 'id' => $temple->id])->assertSessionHasNoErrors();
    expect(SavedItem::where('user_id', $this->user->id)->where('type', 'temple')->where('item_id', $temple->id)->exists())->toBeTrue();

    $this->actingAs($this->user)->get("/en/temples/{$temple->slug}")
        ->assertInertia(fn (Assert $page) => $page->where('saved', ["temple:{$temple->id}"]));

    $this->actingAs($this->user)->post('/en/account/saved', ['type' => 'temple', 'id' => $temple->id])->assertSessionHasNoErrors();
    expect(SavedItem::count())->toBe(0);
});

test('only published or bookable records can be saved', function () {
    $draft = Temple::factory()->draft()->create();
    $pending = Provider::factory()->pending()->create();

    $this->actingAs($this->user)->post('/en/account/saved', ['type' => 'temple', 'id' => $draft->id])->assertSessionHasErrors('domain');
    $this->actingAs($this->user)->post('/en/account/saved', ['type' => 'provider', 'id' => $pending->id])->assertSessionHasErrors('domain');
    $this->actingAs($this->user)->post('/en/account/saved', ['type' => 'booking', 'id' => 1])->assertSessionHasErrors('type');

    expect(SavedItem::count())->toBe(0);
});

test('guests are asked to sign in before saving', function () {
    $temple = Temple::factory()->create();

    $this->post('/en/account/saved', ['type' => 'temple', 'id' => $temple->id])->assertRedirect();
    expect(SavedItem::count())->toBe(0);
});

test('the hub lists saved items, keeps withdrawn ones as unavailable and only the owner can remove them', function () {
    $article = Article::factory()->create(['title' => 'Understanding karma']);
    $withdrawn = Temple::factory()->create();
    $saved = SavedItem::factory()->create(['user_id' => $this->user->id, 'type' => 'article', 'item_id' => $article->id]);
    $gone = SavedItem::factory()->create(['user_id' => $this->user->id, 'type' => 'temple', 'item_id' => $withdrawn->id]);
    $withdrawn->update(['status' => 'archived']);
    $theirs = SavedItem::factory()->create();

    $this->actingAs($this->user)->get('/en/account/family')
        ->assertInertia(fn (Assert $page) => $page
            ->has('saved', 2)
            ->where('saved', fn ($items) => collect($items)->firstWhere('id', $saved->id)['url'] === "/en/dharma/{$article->slug}"
                && collect($items)->firstWhere('id', $gone->id)['available'] === false));

    $this->actingAs($this->user)->delete("/en/account/saved/{$theirs->id}")->assertNotFound();
    $this->actingAs($this->user)->delete("/en/account/saved/{$gone->id}")->assertSessionHasNoErrors();

    expect(SavedItem::whereKey($gone->id)->exists())->toBeFalse()
        ->and(SavedItem::whereKey($theirs->id)->exists())->toBeTrue();
});
