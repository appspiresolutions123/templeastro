<?php

namespace Database\Seeders;

use App\Enums\ScanStatus;
use App\Models\MediaAsset;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Media library seed: the licensed Unsplash stock photos in public/images/stock become clean,
 * captioned media assets, and published services without an image get an illustrative photo.
 * Temples and providers are never given stock photos, so no photo misrepresents a real place or person.
 * Idempotent: files are copied and rows upserted by path.
 */
class MediaSeeder extends Seeder
{
    public const DIRECTORY = 'media/stock';

    /**
     * Alt text per stock file, describing what the photo shows.
     *
     * @var array<string, string>
     */
    public const ALT_TEXT = [
        'aarti.webp' => 'Priests in saffron robes raise flaming lamps during an evening riverside aarti',
        'devi-idol.webp' => 'Richly decorated multi-armed Devi idol with attendant deities in a festival pandal',
        'diya-tray.webp' => 'Lit clay diyas arranged among rose petals on a festive tray',
        'diyas-row.webp' => 'A long row of small oil lamps glowing in the dark',
        'family.webp' => 'A smiling family of four sitting together at a decorated home celebration',
        'festival-women.webp' => 'Two women in white and gold saris arranging a marigold flower decoration',
        'fire-ritual.webp' => 'A priest lifts a large flaming lamp during an evening temple ritual',
        'floor-plan.webp' => 'Top-down 3D floor plan of a furnished house with bedrooms and a garage',
        'ganesha.webp' => 'Golden Ganesha idol adorned with a crown and garlands',
        'havan-fire.webp' => 'Flames rising from a havan kund decorated with flowers during a homam',
        'hero-diyas.webp' => 'Rows of brass oil lamps burning together in a dim temple',
        'lakshmi-diyas.webp' => 'Painted Lakshmi footprints between lit diyas on a plastered floor',
        'lighting-diya.webp' => 'Hands lighting a small diya during a household puja',
        'living-room.webp' => 'A bright, tidy living room with sofas, plants and warm lighting',
        'marigold.webp' => 'A heap of orange marigold flowers ready for offerings',
        'moon-phases.webp' => 'Sequence of moon phases across a starry night sky',
        'new-house.webp' => 'A newly built single-storey house with a lawn and palm trees',
        'night-sky.webp' => 'A person silhouetted beneath the Milky Way in a starry night sky',
        'pooja-thali.webp' => 'A puja thali with small bowls of kumkum, turmeric and offerings',
        'rangoli-om.webp' => 'Colourful rangoli with the Om symbol drawn on the floor',
        'sacred-flame.webp' => 'Hands held over a sacred flame from a brass lamp',
        'temple-bell.webp' => 'An old brass temple bell hanging against a blue wall',
        'temple-gopuram-2.webp' => 'Carved and painted South Indian temple gopuram against the sky',
        'temple-gopuram.webp' => 'Close view of a brightly painted gopuram covered in sculpted figures',
        'temple-towers.webp' => 'Carved sandstone temple spires with flags at sunset',
        'zodiac-chart.webp' => 'An antique engraved zodiac chart with the twelve signs in a circle',
    ];

    /**
     * Slug patterns mapped to stock files (mirrors resources/js/lib/imagery.ts serviceRules).
     *
     * @var array<string, string>
     */
    public const SERVICE_RULES = [
        '/ganapathi|ganesh|vinayaka/' => 'ganesha.webp',
        '/satyanarayana|vratham|vratam/' => 'pooja-thali.webp',
        '/navagraha|homam|havan/' => 'havan-fire.webp',
        '/rudra|abhishek|shiva/' => 'sacred-flame.webp',
        '/lakshmi|kubera/' => 'lakshmi-diyas.webp',
        '/gruhapravesam|griha|house/' => 'living-room.webp',
        '/annaprasana|namakaranam|naming/' => 'lighting-diya.webp',
        '/vahana|vehicle/' => 'diyas-row.webp',
        '/birth-chart|kundli|chart/' => 'zodiac-chart.webp',
        '/career|education/' => 'night-sky.webp',
        '/marriage|compatibility/' => 'festival-women.webp',
        '/muhurtham/' => 'moon-phases.webp',
        '/plot|construction/' => 'new-house.webp',
        '/commercial|office|shop/' => 'new-house.webp',
        '/residential|vastu/' => 'floor-plan.webp',
    ];

    /**
     * Fallback photo per service domain (mirrors serviceImage() in imagery.ts).
     *
     * @var array<string, string>
     */
    public const DOMAIN_FALLBACK = [
        'astrology' => 'night-sky.webp',
        'vastu' => 'floor-plan.webp',
        'pooja' => 'aarti.webp',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $source = public_path('images/stock');

        if (! File::isDirectory($source)) {
            return;
        }

        $disk = Storage::disk('public');
        $credits = $this->credits($source.'/CREDITS.md');
        $uploader = User::query()->where('email', 'editor@templeastro.test')->value('id');

        foreach (File::glob($source.'/*.webp') as $file) {
            $name = basename($file);
            $path = self::DIRECTORY.'/'.$name;

            if (! $disk->exists($path) || $disk->size($path) !== File::size($file)) {
                $disk->put($path, File::get($file));
            }

            MediaAsset::query()->updateOrCreate(['disk' => 'public', 'path' => $path], [
                'original_name' => $name,
                'mime' => 'image/webp',
                'size' => File::size($file),
                'alt_text' => self::ALT_TEXT[$name] ?? str_replace('-', ' ', pathinfo($name, PATHINFO_FILENAME)),
                'is_decorative' => false,
                'rights_holder' => 'Unsplash contributor',
                'license' => 'Unsplash License',
                'credit' => $credits[$name] ?? 'Unsplash contributor via Unsplash',
                'scan_status' => ScanStatus::Clean,
                'uploaded_by' => $uploader,
            ]);
        }

        $this->illustrateServices($disk->exists(self::DIRECTORY.'/aarti.webp'));
    }

    /**
     * Stock photo file for a service slug and domain.
     */
    public static function serviceFile(string $slug, string $domain): string
    {
        foreach (self::SERVICE_RULES as $pattern => $file) {
            if (preg_match($pattern, $slug) === 1) {
                return $file;
            }
        }

        return self::DOMAIN_FALLBACK[$domain] ?? self::DOMAIN_FALLBACK['pooja'];
    }

    /**
     * Give published services without an image an illustrative stock photo.
     */
    private function illustrateServices(bool $filesReady): void
    {
        if (! $filesReady) {
            return;
        }

        Service::query()
            ->where('status', 'published')
            ->whereNull('image_path')
            ->get(['id', 'slug', 'domain'])
            ->each(function (Service $service): void {
                $file = self::serviceFile($service->slug, $service->domain->value);

                Service::query()->whereKey($service->id)->update([
                    'image_path' => 'storage/'.self::DIRECTORY.'/'.$file,
                ]);
            });
    }

    /**
     * Photographer credit per file from the CREDITS.md table.
     *
     * @return array<string, string>
     */
    private function credits(string $path): array
    {
        if (! File::exists($path)) {
            return [];
        }

        $credits = [];

        foreach (preg_split('/\R/', File::get($path)) ?: [] as $line) {
            if (preg_match('/^\|\s*([\w.-]+\.webp)\s*\|\s*(photo-[\w-]+)\s*\|\s*(.+?)\s*\|\s*$/', $line, $match) === 1) {
                $credits[$match[1]] = "Photo by {$match[3]} on Unsplash ({$match[2]})";
            }
        }

        return $credits;
    }
}
