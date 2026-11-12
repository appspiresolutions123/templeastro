<?php

namespace App\Services\Content;

use App\Models\ContentPlacement;
use App\Models\ContentVersion;

/**
 * Registry of landing-page sections managed from Admin → Homepage.
 *
 * Text, images and background videos go through draft → review → publish (ContentPublisher).
 * Order and visibility are operational switches for reviewers and are audited.
 */
class HomepageSections
{
    /**
     * Section key => defaults and capabilities. Default strings double as translation keys.
     *
     * `image` and `video` are public-relative paths; null means the section has no slot for them.
     *
     * @return array<string, array{label: string, description: string, eyebrow: string|null, title: string, subtitle: string|null, image: string|null, video: string|null, items: string|null, max_items: int}>
     */
    public static function definitions(): array
    {
        return [
            'hero' => ['label' => 'Hero', 'description' => 'Full-screen background video, rotating headline, search and quick-entry tiles.', 'eyebrow' => 'Sanatana Dharma services, done honestly', 'title' => 'with complete clarity', 'subtitle' => 'Verified priests, astrologers and Vastu experts. You see the exact provider, time and total price before you pay — and every temple, festival and Panchangam page shows its source.', 'image' => 'images/stock/hero-diyas.webp', 'video' => 'videos/hero.mp4', 'items' => 'words', 'max_items' => 6],
            'marquee' => ['label' => 'Scrolling ticker', 'description' => 'Service and festival names, generated automatically.', 'eyebrow' => null, 'title' => 'Services and festivals', 'subtitle' => null, 'image' => null, 'video' => null, 'items' => null, 'max_items' => 0],
            'domains' => ['label' => 'Nine domains grid', 'description' => 'Photo tiles linking to every area of the site.', 'eyebrow' => 'Everything in one place', 'title' => 'Nine ways we help you observe, learn and plan', 'subtitle' => 'One account for every service. One honest standard for every page.', 'image' => null, 'video' => null, 'items' => null, 'max_items' => 0],
            'consult' => ['label' => 'Astrology consultations', 'description' => 'Astrologer cards, topic filters and the animated consultation flow over a starry-sky video.', 'eyebrow' => 'Astrology consultations', 'title' => 'Talk to a verified astrologer', 'subtitle' => 'Choose an expert, share only the details they need, pick a time and join a video or phone call. One fixed price per session — you know the total before you pay.', 'image' => 'images/stock/night-sky.webp', 'video' => 'videos/stars.mp4', 'items' => 'astrologers', 'max_items' => 8],
            'poojas' => ['label' => 'Pooja showcase', 'description' => 'Featured poojas with an aarti video panel and what every pooja includes.', 'eyebrow' => 'Poojas & homams', 'title' => 'Rituals performed with care, priced with honesty', 'subtitle' => 'At your home in Hyderabad, Vijayawada and Visakhapatnam, or online from anywhere.', 'image' => 'images/stock/pooja-thali.webp', 'video' => 'videos/aarti.mp4', 'items' => 'poojas', 'max_items' => 6],
            'pilgrimage' => ['label' => 'Pilgrimages', 'description' => 'Three published packages from verified tour operators over a ghats video.', 'eyebrow' => 'Pilgrimages & temple trips', 'title' => 'Temple trips with verified tour operators', 'subtitle' => 'Group yatras with clear itineraries, per-adult prices and elderly-friendly options. Pick a departure and the operator confirms your seats.', 'image' => 'images/stock/temple-towers.webp', 'video' => 'videos/haridwar.mp4', 'items' => null, 'max_items' => 0],
            'vastu' => ['label' => 'Vastu', 'description' => 'Compass, principles, sample summary and process.', 'eyebrow' => 'Vastu Shastra', 'title' => 'Where space, direction and energy', 'subtitle' => 'A careful, human study of your home, plot or office — with clear guidance you can act on. No automated scores, no structural claims, no remedy products.', 'image' => 'images/stock/floor-plan.webp', 'video' => null, 'items' => null, 'max_items' => 0],
            'daily' => ['label' => 'Panchangam & festivals', 'description' => 'Today\'s Panchangam card and the upcoming festival timeline with a festival-ghats video.', 'eyebrow' => 'Panchangam & festivals', 'title' => 'Today, and the days that matter ahead', 'subtitle' => 'Location-aware timings with the source and reviewer on every record.', 'image' => 'images/stock/moon-phases.webp', 'video' => 'videos/ghats.mp4', 'items' => null, 'max_items' => 0],
            'moments' => ['label' => 'Sacred moments reel', 'description' => 'Four small looping videos linking to poojas, festivals, the library and temples.', 'eyebrow' => 'Sacred moments', 'title' => 'The moments that bring families together', 'subtitle' => 'Evening aarti, festival lamps on the ghats, the first flame of the day — explore the traditions behind them.', 'image' => null, 'video' => null, 'items' => null, 'max_items' => 0],
            'how' => ['label' => 'How booking works', 'description' => 'The four-step booking explainer.', 'eyebrow' => 'How booking works', 'title' => 'Four calm steps from request to ritual', 'subtitle' => null, 'image' => null, 'video' => null, 'items' => null, 'max_items' => 0],
            'temples' => ['label' => 'Temple directory', 'description' => 'Temple banner with a temple video and featured temple cards.', 'eyebrow' => null, 'title' => 'Plan a respectful temple visit', 'subtitle' => 'Visitor etiquette, accessibility notes and official links — each with the date we last checked it.', 'image' => 'images/stock/temple-gopuram.webp', 'video' => 'videos/temple-drone.mp4', 'items' => 'temples', 'max_items' => 4],
            'library' => ['label' => 'Dharma library', 'description' => 'Featured verse and recent articles.', 'eyebrow' => 'Dharma Library', 'title' => 'Learn the why behind every ritual', 'subtitle' => 'Short, reviewed introductions with original verse, transliteration and meaning kept clearly apart.', 'image' => 'images/stock/rangoli-om.webp', 'video' => null, 'items' => 'articles', 'max_items' => 3],
            'reviews' => ['label' => 'Devotee reviews', 'description' => 'Approved reviews from completed bookings. Hidden until at least three are approved.', 'eyebrow' => 'Verified devotee reviews', 'title' => 'In the words of the families we serve', 'subtitle' => 'Only devotees with a completed booking can write a review, and our team checks each one before it is published.', 'image' => null, 'video' => null, 'items' => null, 'max_items' => 0],
            'trust' => ['label' => 'Trust & numbers', 'description' => 'Live counts from the database and our promises.', 'eyebrow' => 'Why families trust us', 'title' => 'Honest by default, at every step', 'subtitle' => null, 'image' => 'images/stock/family.webp', 'video' => null, 'items' => null, 'max_items' => 0],
            'family' => ['label' => 'My family hub', 'description' => 'Promotes family members, tithi dates, reminders, the calendar feed and saved items.', 'eyebrow' => 'My family', 'title' => 'Every family observance, remembered for you', 'subtitle' => 'Save family members once, keep tithi birthdays and remembrance days, get reminders before they arrive and see them in your phone calendar.', 'image' => 'images/stock/lighting-diya.webp', 'video' => null, 'items' => null, 'max_items' => 0],
            'partners' => ['label' => 'Partner with us', 'description' => 'Invitation for priests, astrologers, Vastu experts and tour operators over an aarti-torch video.', 'eyebrow' => 'For priests, astrologers, Vastu experts and tour operators', 'title' => 'Serve with Temple Astro', 'subtitle' => 'Reach families who value your tradition. We verify every partner, collect payments online and share only the details you need to serve each booking.', 'image' => 'images/stock/fire-ritual.webp', 'video' => 'videos/torch-aarti.mp4', 'items' => null, 'max_items' => 0],
            'faq' => ['label' => 'Questions', 'description' => 'Help articles shown as an accordion.', 'eyebrow' => 'Questions', 'title' => 'Good to know before you book', 'subtitle' => 'Short answers from our help centre. Still unsure? Our team replies within one working day.', 'image' => null, 'video' => null, 'items' => null, 'max_items' => 0],
            'cta' => ['label' => 'Closing call to action', 'description' => 'Final banner with a diya-mandala video and the animated diya.', 'eyebrow' => null, 'title' => 'Begin with a lamp, a prayer and a plan', 'subtitle' => 'Tell us what you need. We’ll come back with a verified provider, an exact time and an honest price.', 'image' => 'images/stock/marigold.webp', 'video' => 'videos/diya-mandala.mp4', 'items' => null, 'max_items' => 0],
        ];
    }

    /**
     * Bundled background videos (public/videos/*.mp4) with their poster when one exists.
     *
     * @return list<array{value: string, label: string, poster: string|null}>
     */
    public static function videos(): array
    {
        $files = glob(public_path('videos/*.mp4')) ?: [];
        sort($files);

        return array_map(function (string $file): array {
            $path = 'videos/'.basename($file);
            $poster = static::posterFor($path);

            return [
                'value' => $path,
                'label' => ucwords(str_replace(['-', '_'], ' ', pathinfo($file, PATHINFO_FILENAME))),
                'poster' => $poster ? '/'.$poster : null,
            ];
        }, $files);
    }

    /**
     * Public-relative paths of the bundled videos, for validation.
     *
     * @return list<string>
     */
    public static function videoPaths(): array
    {
        return array_column(static::videos(), 'value');
    }

    /**
     * Make sure every section has a placement row (idempotent).
     *
     * A section added after install is slotted in right after its predecessor in the registry:
     * later rows move down one place, so the existing relative order is kept.
     */
    public static function ensure(): void
    {
        $sorts = ContentPlacement::query()->where('section', 'like', 'home.%')->pluck('sort', 'section')->map(fn ($sort): int => (int) $sort);
        $previous = null;

        foreach (static::definitions() as $key => $definition) {
            $section = 'home.'.$key;

            if (! $sorts->has($section)) {
                $sort = $previous !== null && $sorts->has($previous) ? $sorts->get($previous) + 1 : 0;

                if ($sorts->contains(fn (int $value): bool => $value >= $sort)) {
                    ContentPlacement::query()->where('section', 'like', 'home.%')->where('sort', '>=', $sort)->increment('sort');
                    $sorts = $sorts->map(fn (int $value): int => $value >= $sort ? $value + 1 : $value);
                }

                ContentPlacement::create([
                    'section' => $section,
                    'title' => $definition['title'],
                    'subtitle' => $definition['subtitle'],
                    'settings' => array_filter(['eyebrow' => $definition['eyebrow'], 'image' => $definition['image'], 'video' => $definition['video'], 'words' => $key === 'hero' ? ['a pooja', 'an astrologer', 'a Vastu visit', 'a homam', 'a muhurtham'] : null]),
                    'items' => [],
                    'status' => 'published',
                    'is_visible' => true,
                    'sort' => $sort,
                ]);

                $sorts->put($section, $sort);
            }

            $previous = $section;
        }
    }

    /**
     * Ordered public projection for the current locale.
     *
     * A section without a row yet (added after install, before ensure() ran) is placed right
     * after its predecessor instead of at the end.
     *
     * @return list<array{key: string, visible: bool, eyebrow: string|null, title: string, subtitle: string|null, image: string|null, video: string|null, poster: string|null, items: list<int|string>, words: list<string>}>
     */
    public static function present(): array
    {
        $definitions = static::definitions();
        $rows = ContentPlacement::query()->where('section', 'like', 'home.%')->get()->keyBy('section');
        $locale = app()->getLocale();
        $sections = [];
        $previousSort = -1.0;

        foreach ($definitions as $key => $definition) {
            $row = $rows->get('home.'.$key);
            $settings = $row?->settings ?? [];
            $te = $locale !== 'en' && ($row?->translations[$locale]['approved'] ?? false) ? $row->translations[$locale] : [];
            $image = $settings['image'] ?? $definition['image'];
            $video = static::videoFor($definition, $settings);
            $poster = $video ? (static::posterFor($video) ?? $image) : null;
            $sort = $row ? (float) $row->sort : $previousSort + 0.01;
            $previousSort = $sort;

            $sections[] = [
                'key' => $key,
                'sort' => $sort,
                'visible' => $row?->is_visible ?? true,
                'eyebrow' => filled($te['eyebrow'] ?? null) ? $te['eyebrow'] : ($settings['eyebrow'] ?? $definition['eyebrow']),
                'title' => filled($te['title'] ?? null) ? $te['title'] : ($row?->title ?: $definition['title']),
                'subtitle' => filled($te['subtitle'] ?? null) ? $te['subtitle'] : ($row?->subtitle ?? $definition['subtitle']),
                'image' => $image ? asset($image) : null,
                'video' => $video ? asset($video) : null,
                'poster' => $poster ? asset($poster) : null,
                'items' => array_values($row?->items ?? []),
                'words' => array_values($settings['words'] ?? []),
            ];
        }

        usort($sections, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(function (array $section): array {
            unset($section['sort']);

            return $section;
        }, $sections);
    }

    /**
     * Admin projection with pending versions per locale.
     *
     * @return list<array<string, mixed>>
     */
    public static function admin(): array
    {
        static::ensure();
        $definitions = static::definitions();

        return ContentPlacement::query()->where('section', 'like', 'home.%')->orderBy('sort')->get()
            ->filter(fn (ContentPlacement $row) => isset($definitions[substr($row->section, 5)]))
            ->map(function (ContentPlacement $row) use ($definitions): array {
                $key = substr($row->section, 5);
                $definition = $definitions[$key];
                $versions = ContentVersion::query()
                    ->where('versionable_type', $row->getMorphClass())->where('versionable_id', $row->id)
                    ->whereIn('status', ['draft', 'in_review', 'returned', 'scheduled'])
                    ->with('author:id,name')->latest('id')->get()
                    ->map(fn (ContentVersion $v): array => [
                        'id' => $v->id,
                        'version' => $v->version,
                        'locale' => $v->locale,
                        'status' => $v->status->value,
                        'status_label' => $v->status->label(),
                        'author' => $v->author?->name,
                        'author_id' => $v->author_id,
                        'review_note' => $v->review_note,
                        'data' => $v->data,
                    ])->values();

                return [
                    'id' => $row->id,
                    'key' => $key,
                    ...$definition,
                    'visible' => $row->is_visible,
                    'sort' => $row->sort,
                    'values' => [
                        'en' => [
                            'eyebrow' => $row->settings['eyebrow'] ?? null,
                            'title' => $row->title,
                            'subtitle' => $row->subtitle,
                            'image' => $row->settings['image'] ?? null,
                            'video' => $definition['video'] === null ? null : (string) static::videoFor($definition, $row->settings ?? []),
                            'words' => $row->settings['words'] ?? [],
                            'items' => array_values($row->items ?? []),
                        ],
                        'te' => ['eyebrow' => $row->translations['te']['eyebrow'] ?? null, 'title' => $row->translations['te']['title'] ?? null, 'subtitle' => $row->translations['te']['subtitle'] ?? null, 'approved' => (bool) ($row->translations['te']['approved'] ?? false)],
                    ],
                    'pending' => $versions,
                ];
            })->values()->all();
    }

    /**
     * Effective background video: the saved choice ('' means none) or the section default.
     *
     * @param  array{video: string|null}  $definition
     * @param  array<string, mixed>  $settings
     */
    private static function videoFor(array $definition, array $settings): ?string
    {
        if ($definition['video'] === null) {
            return null;
        }

        $video = array_key_exists('video', $settings) ? $settings['video'] : $definition['video'];

        return filled($video) ? (string) $video : null;
    }

    /**
     * The poster bundled next to a video (same name, .webp), when it exists.
     */
    private static function posterFor(string $video): ?string
    {
        $poster = preg_replace('/\.mp4$/', '.webp', $video);

        return $poster !== null && $poster !== $video && is_file(public_path($poster)) ? $poster : null;
    }
}
