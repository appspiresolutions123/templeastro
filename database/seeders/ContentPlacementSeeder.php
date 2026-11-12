<?php

namespace Database\Seeders;

use App\Models\ContentPlacement;
use App\Models\Service;
use App\Models\Temple;
use App\Services\Content\HomepageSections;
use Illuminate\Database\Seeder;

/**
 * Home page placements (REQ H02). Placements reference published items by ID; the home page
 * drops any target that is no longer published, so a paused service cannot be featured.
 */
class ContentPlacementSeeder extends Seeder
{
    /**
     * Sections whose heading adds a translated suffix only while the stored title is the English
     * default (HomeConsult, HomeVastu), so their Telugu title stays with the UI string catalogue.
     *
     * @var list<string>
     */
    private const KEEP_DEFAULT_TITLE = ['home.consult', 'home.vastu'];

    /**
     * Telugu for section copy that has no entry in the UI string catalogue.
     *
     * @var array<string, string>
     */
    private const TELUGU_FALLBACKS = [
        'Services and festivals' => 'సేవలు మరియు పండుగలు',
    ];

    /**
     * Seed home placements.
     */
    public function run(): void
    {
        HomepageSections::ensure();

        $featuredServices = Service::query()->published()->where('domain', 'pooja')->where('is_featured', true)->orderBy('id')->limit(6)->pluck('id')->all();
        ContentPlacement::query()->where('section', 'home.poojas')->update(['items' => json_encode($featuredServices)]);

        $featuredTemples = Temple::query()->published()
            ->whereIn('slug', ['sri-venkateswara-swamy-temple-tirumala', 'sri-kanaka-durga-temple', 'thousand-pillar-temple', 'sri-varaha-lakshmi-narasimha-swamy-temple-simhachalam'])
            ->pluck('id')
            ->all();
        ContentPlacement::query()->where('section', 'home.temples')->update(['items' => json_encode($featuredTemples)]);

        ContentPlacement::query()->whereIn('section', ['home.featured_services', 'home.featured_temples'])->delete();

        $this->seedTelugu();
    }

    /**
     * Add approved Telugu eyebrow, title and subtitle to every home section, keeping any Telugu
     * an editor has already saved (idempotent).
     */
    private function seedTelugu(): void
    {
        ContentPlacement::query()->where('section', 'like', 'home.%')->get()->each(function (ContentPlacement $placement): void {
            $english = [
                'eyebrow' => $placement->settings['eyebrow'] ?? null,
                'title' => in_array($placement->section, self::KEEP_DEFAULT_TITLE, true) ? null : $placement->title,
                'subtitle' => $placement->subtitle,
            ];

            $seeded = array_filter(array_map(fn (?string $text): ?string => $this->telugu($text), $english));
            $existing = $placement->translations['te'] ?? [];

            if ($seeded === []) {
                return;
            }

            $placement->update(['translations' => [
                ...($placement->translations ?? []),
                'te' => [
                    ...$seeded,
                    ...array_filter($existing, fn (mixed $value): bool => filled($value)),
                    'approved' => (bool) ($existing['approved'] ?? true),
                ],
            ]]);
        });
    }

    /**
     * Telugu for an English section string, or null when none is known.
     */
    private function telugu(?string $text): ?string
    {
        if (blank($text)) {
            return null;
        }

        $translated = __($text, [], 'te');

        if ($translated !== $text) {
            return $translated;
        }

        return self::TELUGU_FALLBACKS[$text] ?? null;
    }
}
