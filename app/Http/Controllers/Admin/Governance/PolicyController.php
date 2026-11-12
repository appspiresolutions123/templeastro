<?php

namespace App\Http\Controllers\Admin\Governance;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\PolicyVersion;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Policy versions per slug with status, effective date and approver (AD S21 policies).
 */
class PolicyController extends Controller
{
    /**
     * Versions grouped by policy.
     */
    public function index(): Response
    {
        $versions = PolicyVersion::query()->with('approver:id,name')->orderBy('slug')->orderByDesc('version')->get();
        $bookings = Booking::query()->whereIn('policy_version_id', $versions->pluck('id'))
            ->selectRaw('policy_version_id, count(*) as total')->groupBy('policy_version_id')->pluck('total', 'policy_version_id');

        $policies = collect(PolicyVersion::SLUGS)->merge($versions->pluck('slug'))->unique()->values()
            ->map(fn (string $slug) => [
                'slug' => $slug,
                'label' => $versions->firstWhere('slug', $slug)?->title ?? Str::of($slug)->replace('-', ' ')->title()->toString(),
                'versions' => $versions->where('slug', $slug)->map(fn (PolicyVersion $p) => [
                    'id' => $p->id,
                    'version' => $p->version,
                    'title' => $p->title,
                    'status' => $p->status,
                    'effective_at' => $p->effective_at?->toIso8601String(),
                    'approved_at' => $p->approved_at?->toIso8601String(),
                    'approver' => $p->approver?->name,
                    'hash' => $p->hash ? substr($p->hash, 0, 12) : null,
                    'telugu' => (bool) ($p->translations['te']['approved'] ?? false),
                    'bookings' => (int) ($bookings[$p->id] ?? 0),
                ])->values(),
            ]);

        return Inertia::render('admin/settings/Policies', ['policies' => $policies]);
    }
}
