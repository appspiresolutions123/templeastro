<?php

namespace App\Http\Controllers\Admin\Governance;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Content\ContentTypes;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Locale coverage of published content and checkout-by-locale switch (AD S21 locales, REQ N02).
 */
class LocaleController extends Controller
{
    /**
     * Coverage per content type.
     */
    public function index(): Response
    {
        $coverage = collect(ContentTypes::editorial())->map(function (array $definition, string $type): array {
            $table = (new $definition['model'])->getTable();
            $query = DB::table($table)->when($type === 'policy', fn ($q) => $q->whereIn('status', ['published']));

            return [
                'type' => $type,
                'label' => $definition['label'],
                'total' => (clone $query)->count(),
                'published' => (clone $query)->where('status', 'published')->count(),
                'telugu' => (clone $query)->where('status', 'published')->where('translations->te->approved', true)->count(),
                'telugu_pending' => DB::table('content_versions')->where('versionable_type', (new $definition['model'])->getMorphClass())
                    ->where('locale', 'te')->whereIn('status', ['draft', 'in_review', 'returned', 'scheduled'])->count(),
            ];
        })->values();

        $flag = Setting::query()->where('key', 'feature.telugu_checkout')->first();

        return Inertia::render('admin/settings/Locales', [
            'locales' => collect(config('temple.locales'))->map(fn (array $l, string $code) => ['code' => $code] + $l)->values(),
            'coverage' => $coverage,
            'checkoutFlag' => $flag ? ['id' => $flag->id, 'label' => $flag->label, 'description' => $flag->description, 'value' => (bool) $flag->value] : null,
            'policyTelugu' => DB::table('policy_versions')->where('status', 'published')
                ->get(['slug', 'title', 'version', 'translations'])
                ->map(fn ($p) => [
                    'slug' => $p->slug,
                    'title' => $p->title,
                    'version' => $p->version,
                    'approved' => (bool) (json_decode((string) $p->translations, true)['te']['approved'] ?? false),
                ]),
        ]);
    }
}
