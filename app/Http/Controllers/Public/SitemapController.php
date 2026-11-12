<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProviderType;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\City;
use App\Models\FestivalOccurrence;
use App\Models\HelpArticle;
use App\Models\LibraryCategory;
use App\Models\Page;
use App\Models\PilgrimagePackage;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * XML sitemap of published public URLs in every locale with hreflang alternates (REQ N06, N08).
 */
class SitemapController extends Controller
{
    public const CACHE_KEY = 'sitemap.xml';

    public function __invoke(): Response
    {
        $xml = Cache::remember(self::CACHE_KEY, 3600, fn (): string => $this->build());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function build(): string
    {
        $locales = array_keys(config('temple.locales'));
        $entries = $this->paths()->map(function (array $entry) use ($locales): string {
            $alternates = collect($locales)
                ->map(fn (string $locale): string => '<xhtml:link rel="alternate" hreflang="'.$locale.'" href="'.e(url('/'.$locale.$entry['path'])).'"/>')
                ->implode('');

            return collect($locales)->map(fn (string $locale): string => '<url><loc>'.e(url('/'.$locale.$entry['path'])).'</loc>'
                .($entry['lastmod'] ? '<lastmod>'.$entry['lastmod'].'</lastmod>' : '')
                .$alternates.'</url>')->implode("\n");
        });

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n"
            .$entries->implode("\n")."\n"
            .'</urlset>';
    }

    /**
     * @return Collection<int, array{path: string, lastmod: string|null}>
     */
    private function paths(): Collection
    {
        $entry = fn (string $path, mixed $lastmod = null): array => ['path' => $path, 'lastmod' => $lastmod?->toDateString()];

        $static = collect(['', '/about', '/contact', '/help', '/accessibility', '/temples', '/panchangam', '/festivals', '/dharma', '/poojas', '/priests', '/astrology', '/astrology/experts', '/vastu', '/vastu/experts'])
            ->map(fn (string $path): array => $entry($path));

        $policies = collect(PolicyVersion::SLUGS)
            ->filter(fn (string $slug): bool => PolicyVersion::current($slug) !== null)
            ->map(fn (string $slug): array => $entry('/policies/'.$slug));

        $help = HelpArticle::query()->published()->get(['slug', 'updated_at'])->map(fn (HelpArticle $a): array => $entry('/help/'.$a->slug, $a->updated_at));

        $pages = Page::query()->published()->whereNotIn('slug', PageController::BUILT_IN)->get(['slug', 'updated_at'])
            ->map(fn (Page $p): array => $entry('/pages/'.$p->slug, $p->updated_at));

        $temples = Temple::query()->published()->get(['slug', 'updated_at'])->map(fn (Temple $t): array => $entry('/temples/'.$t->slug, $t->updated_at));

        $locations = City::query()->whereHas('temples', fn (Builder $q) => $q->published())->get()
            ->map(fn (City $c): array => $entry('/temples/location/'.$c->state_slug.'/'.$c->slug));

        $occurrences = FestivalOccurrence::query()->published()
            ->whereHas('festival', fn (Builder $q) => $q->where('status', 'published'))
            ->with('festival:id,slug')
            ->get();

        $festivalYears = $occurrences->pluck('year')->unique()->sort()->map(fn ($year): array => $entry('/festivals/'.$year));
        $festivals = $occurrences->unique(fn (FestivalOccurrence $o): string => $o->year.'/'.$o->festival->slug)
            ->map(fn (FestivalOccurrence $o): array => $entry('/festivals/'.$o->year.'/'.$o->festival->slug, $o->updated_at));

        $categories = LibraryCategory::query()->whereHas('articles', fn (Builder $q) => $q->published())->get()
            ->map(fn (LibraryCategory $c): array => $entry('/dharma/category/'.$c->slug));

        $articles = Article::query()->published()->get(['slug', 'updated_at'])->map(fn (Article $a): array => $entry('/dharma/'.$a->slug, $a->updated_at));

        $services = Service::query()->published()->get(['slug', 'domain', 'updated_at'])->map(fn (Service $s): array => $entry(
            $s->domain->value === 'pooja' ? '/poojas/'.$s->slug : '/'.$s->domain->value.'/services/'.$s->slug,
            $s->updated_at,
        ));

        $providers = Provider::query()->bookable()->whereIn('type', ProviderType::serviceTypes())->get(['slug', 'type', 'updated_at'])->map(fn (Provider $p): array => $entry(match ($p->type->value) {
            'priest' => '/priests/'.$p->slug,
            'astrologer' => '/astrology/experts/'.$p->slug,
            default => '/vastu/experts/'.$p->slug,
        }, $p->updated_at));

        $pilgrimages = PilgrimagePackage::query()->visible()->get(['slug', 'updated_at'])
            ->map(fn (PilgrimagePackage $p): array => $entry('/pilgrimages/'.$p->slug, $p->updated_at))
            ->prepend($entry('/pilgrimages'));

        return $static->concat($policies)->concat($pages)->concat($help)->concat($temples)->concat($locations)
            ->concat($festivalYears)->concat($festivals)->concat($categories)->concat($articles)
            ->concat($services)->concat($providers)->concat($pilgrimages)->values();
    }
}
