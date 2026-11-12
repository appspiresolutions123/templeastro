<?php

use App\Enums\Role;
use App\Models\ContentVersion;
use App\Models\DataImport;
use App\Models\HelpArticle;
use App\Models\MediaAsset;
use App\Models\Temple;
use App\Models\User;
use App\Services\Content\ContentPublisher;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * Titles of the content list for a query string.
 *
 * @param  array<string, string>  $query
 * @return list<string>
 */
function contentTitles(User $user, array $query): array
{
    return collect(test()->actingAs($user)->get('/admin/content?'.http_build_query($query))
        ->assertOk()
        ->viewData('page')['props']['items']['data'])->pluck('title')->all();
}

test('the content list sorts by title, filters to my drafts and honours rows per page', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $other = User::factory()->staff(Role::ContentEditor)->create();
    $alpha = Temple::factory()->create(['name' => 'Alpha Temple', 'slug' => 'alpha-temple']);
    $beta = Temple::factory()->create(['name' => 'Beta Temple', 'slug' => 'beta-temple']);
    Temple::factory()->create(['name' => 'Gamma Temple', 'slug' => 'gamma-temple']);

    $publisher = app(ContentPublisher::class);
    $publisher->saveDraft($alpha, ['name' => 'Alpha Temple (draft)'], $editor);
    $publisher->saveDraft($beta, ['name' => 'Beta Temple (draft)'], $other);

    expect(contentTitles($editor, ['type' => 'temple', 'sort' => 'title']))->toBe(['Alpha Temple', 'Beta Temple', 'Gamma Temple'])
        ->and(contentTitles($editor, ['type' => 'temple', 'sort' => '-title']))->toBe(['Gamma Temple', 'Beta Temple', 'Alpha Temple'])
        ->and(contentTitles($editor, ['mine' => '1']))->toBe(['Alpha Temple'])
        ->and(contentTitles($editor, ['type' => 'temple', 'sort' => 'title', 'per_page' => '10']))->toHaveCount(3);

    $this->actingAs($editor)->get('/admin/content?sort=password&per_page=7')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', '')
            ->where('items.per_page', 25)
            ->where('quickViews.mine', 1));
});

test('scoped contributors keep seeing only their own content types in quick views and filters', function () {
    $contributor = User::factory()->staff(Role::TempleContributor)->create();
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $help = HelpArticle::create(['category' => 'payments', 'title' => 'Refunds', 'slug' => 'refunds-help', 'body' => 'Body', 'status' => 'published']);
    $publisher = app(ContentPublisher::class);
    $publisher->submit($publisher->saveDraft($help, ['title' => 'Refunds v2', 'category' => 'payments', 'body' => 'New', 'summary' => null, 'support_action' => null], $editor), $editor);

    $this->actingAs($contributor)->get('/admin/content')
        ->assertInertia(fn (Assert $page) => $page
            ->where('quickViews.in_review', 0)
            ->has('types', 1));

    $this->actingAs($contributor)->get('/admin/content?type=help')->assertSessionHasErrors('type');
});

test('the review queue filters by author and sorts newest first', function () {
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $publisher = app(ContentPublisher::class);

    $versions = collect(['First', 'Second'])->map(function (string $title, int $index) use ($publisher, $editor, $reviewer): ContentVersion {
        $article = HelpArticle::create(['category' => 'payments', 'title' => $title, 'slug' => 'help-'.$index, 'body' => 'Body', 'status' => 'published']);
        $author = $index === 0 ? $editor : $reviewer;
        $version = $publisher->submit($publisher->saveDraft($article, ['title' => $title.' v2', 'category' => 'payments', 'body' => 'New', 'summary' => null, 'support_action' => null], $author), $author);
        $version->forceFill(['submitted_at' => now()->subHours(10 - $index)])->save();

        return $version;
    });

    $titles = fn (array $query) => collect($this->actingAs($reviewer)->get('/admin/reviews?'.http_build_query($query))
        ->assertOk()->viewData('page')['props']['versions']['data'])->pluck('id')->all();

    expect($titles([]))->toBe([$versions[0]->id, $versions[1]->id])
        ->and($titles(['sort' => '-submitted']))->toBe([$versions[1]->id, $versions[0]->id])
        ->and($titles(['author' => 'mine']))->toBe([$versions[1]->id])
        ->and($titles(['author' => 'others']))->toBe([$versions[0]->id]);

    $this->actingAs($reviewer)->get('/admin/reviews?author=everyone')->assertSessionHasErrors('author');
});

test('the media library sorts by name and size', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    foreach ([['b.png', 300], ['a.png', 100], ['c.png', 200]] as [$name, $size]) {
        MediaAsset::query()->forceCreate([
            'disk' => 'public', 'path' => "media/{$name}", 'original_name' => $name, 'mime' => 'image/png',
            'size' => $size, 'alt_text' => 'Alt', 'rights_holder' => 'Temple Astro', 'license' => 'Own', 'scan_status' => 'clean',
        ]);
    }

    $names = fn (string $sort) => collect($this->actingAs($editor)->get('/admin/media?sort='.$sort)
        ->assertOk()->viewData('page')['props']['assets']['data'])->pluck('original_name')->all();

    expect($names('name'))->toBe(['a.png', 'b.png', 'c.png'])
        ->and($names('-size'))->toBe(['b.png', 'c.png', 'a.png'])
        ->and($names('-uploaded'))->toBe(['c.png', 'a.png', 'b.png']);
});

test('the import history filters open imports, rows with errors and file names', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $make = fn (string $name, string $status, int $rows, int $valid) => DataImport::query()->forceCreate([
        'type' => 'panchangam', 'original_name' => $name, 'path' => 'imports/'.$name, 'status' => $status,
        'row_count' => $rows, 'valid_count' => $valid, 'created_by' => $editor->id,
    ]);

    $make('november.csv', 'staged', 10, 8);
    $make('december.csv', 'in_review', 5, 5);
    $make('october.csv', 'published', 4, 4);

    $names = fn (array $query) => collect($this->actingAs($editor)->get('/admin/imports?'.http_build_query($query))
        ->assertOk()->viewData('page')['props']['imports']['data'])->pluck('original_name')->sort()->values()->all();

    expect($names(['status' => 'open']))->toBe(['december.csv', 'november.csv'])
        ->and($names(['issues' => 'errors']))->toBe(['november.csv'])
        ->and($names(['q' => 'dec']))->toBe(['december.csv']);

    $this->actingAs($editor)->get('/admin/imports')
        ->assertInertia(fn (Assert $page) => $page->where('counts.open', 2)->where('counts.in_review', 1));
});
