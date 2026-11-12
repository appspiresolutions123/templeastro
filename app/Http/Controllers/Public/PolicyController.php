<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\PolicyVersion;
use App\Services\Public\Seo;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H S07 — versioned policy template rendering the current published PolicyVersion.
 */
class PolicyController extends Controller
{
    public function show(string $locale, string $slug): Response
    {
        abort_unless(in_array($slug, PolicyVersion::SLUGS, true), 404);

        $policy = PolicyVersion::current($slug);

        abort_if($policy === null, 404);

        $title = (string) $policy->translated('title');

        return Inertia::render('public/Policy', [
            'seo' => Seo::make($title, $policy->translated('summary')),
            'policy' => [
                'slug' => $policy->slug,
                'title' => $title,
                'summary' => $policy->translated('summary'),
                'version' => $policy->version,
                'effective_at' => $policy->effective_at?->toDateString(),
                'approved_at' => $policy->approved_at?->toDateString(),
                'html' => Str::markdown((string) $policy->translated('body'), ['html_input' => 'strip', 'allow_unsafe_links' => false]),
                'tiers' => $slug === 'cancellation-refunds' ? $policy->cancellationTiers() : [],
                'is_fallback' => ! $policy->hasApprovedTranslation(),
            ],
            'policies' => collect(PolicyVersion::SLUGS)->map(fn (string $item): array => [
                'slug' => $item,
                'title' => match ($item) {
                    'terms' => __('Terms of service'),
                    'privacy' => __('Privacy notice'),
                    'cancellation-refunds' => __('Cancellation & refunds'),
                    'cookies' => __('Cookies'),
                },
            ])->values(),
        ]);
    }
}
