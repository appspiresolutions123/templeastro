<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Models\Review;
use App\Services\Partners\PartnerPerformance;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The partner's published reviews and the replies the Temple Astro team posted (read-only).
 * Reviews awaiting moderation, rejected or hidden are never shown here.
 */
class ReviewController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * Approved reviews with a rating summary, filterable by rating and reply.
     */
    public function index(Request $request, PartnerPerformance $performance): Response
    {
        $provider = $this->partner($request);
        $filters = $this->listFilters($request, [
            'rating' => [Rule::in(['1', '2', '3', '4', '5'])],
            'reply' => [Rule::in(['with', 'without'])],
            'sort' => [Rule::in(['latest', 'highest', 'lowest'])],
        ]);

        $approved = fn () => Review::query()->approved()->where('provider_id', $provider->id);

        $reviews = $approved()
            ->with(['service', 'user'])
            ->when($filters['rating'] !== '', fn ($q) => $q->where('rating', (int) $filters['rating']))
            ->when($filters['reply'] === 'with', fn ($q) => $q->whereNotNull('provider_reply'))
            ->when($filters['reply'] === 'without', fn ($q) => $q->whereNull('provider_reply'))
            ->when($filters['sort'] === 'highest', fn ($q) => $q->orderByDesc('rating'))
            ->when($filters['sort'] === 'lowest', fn ($q) => $q->orderBy('rating'))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $distribution = $approved()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');

        return Inertia::render('partner/Reviews', [
            'filters' => $filters,
            'summary' => [
                ...Arr::only($performance->reviewSummary($provider), ['count', 'average', 'minimum']),
                'replied' => $approved()->whereNotNull('provider_reply')->count(),
                'distribution' => collect([5, 4, 3, 2, 1])->map(fn (int $stars) => ['rating' => $stars, 'count' => (int) ($distribution[$stars] ?? 0)])->all(),
            ],
            'reviews' => collect($reviews->items())->map(fn (Review $review) => [
                'id' => $review->id,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'language' => $review->language,
                'author' => Review::publicAuthor($review->user?->name),
                'service' => $review->service?->translated('title'),
                'created_at' => $review->created_at?->toIso8601String(),
                'reply' => $review->provider_reply,
                'replied_at' => $review->provider_replied_at?->toIso8601String(),
            ])->values()->all(),
            'pagination' => [
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'prev_page_url' => $reviews->previousPageUrl(),
                'next_page_url' => $reviews->nextPageUrl(),
                'total' => $reviews->total(),
            ],
        ]);
    }
}
