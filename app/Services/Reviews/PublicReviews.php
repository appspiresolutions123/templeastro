<?php

namespace App\Services\Reviews;

use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;

/**
 * Public projection of approved, verified-booking reviews. No user id, email, booking
 * reference or full name ever leaves this class, and an average is only shown once
 * enough approved reviews exist to be meaningful (PRD REQ 03: no unverified ratings).
 */
class PublicReviews
{
    /**
     * Approved reviews needed before an average rating is shown.
     */
    public const MINIMUM_FOR_AVERAGE = 3;

    /**
     * Most recent reviews included in a page payload.
     */
    public const LIMIT = 12;

    /**
     * Approved reviews for a provider profile.
     *
     * @return array{count: int, average: float|null, minimum_for_average: int, items: list<array<string, mixed>>}
     */
    public function forProvider(Provider $provider): array
    {
        return $this->summarize(Review::query()->approved()->where('provider_id', $provider->id));
    }

    /**
     * Approved reviews for a service offer.
     *
     * @return array{count: int, average: float|null, minimum_for_average: int, items: list<array<string, mixed>>}
     */
    public function forService(Service $service): array
    {
        return $this->summarize(Review::query()->approved()->where('service_id', $service->id));
    }

    /**
     * Latest approved reviews across the site for the homepage. Nothing is returned until at
     * least MINIMUM_FOR_AVERAGE reviews are approved, so the section stays hidden until then.
     *
     * @return list<array<string, mixed>>
     */
    public function forHomepage(int $limit = 6): array
    {
        $query = Review::query()->approved();

        if ((clone $query)->count() < self::MINIMUM_FOR_AVERAGE) {
            return [];
        }

        return $this->cards($query, $limit);
    }

    /**
     * Count, gated average and the latest public cards.
     *
     * @param  Builder<Review>  $query
     * @return array{count: int, average: float|null, minimum_for_average: int, items: list<array<string, mixed>>}
     */
    private function summarize(Builder $query): array
    {
        $count = (clone $query)->count();
        $average = $count >= self::MINIMUM_FOR_AVERAGE ? round((float) (clone $query)->avg('rating'), 1) : null;

        return [
            'count' => $count,
            'average' => $average,
            'minimum_for_average' => self::MINIMUM_FOR_AVERAGE,
            'items' => $this->cards($query, self::LIMIT),
        ];
    }

    /**
     * Latest public review cards: first name and initial only, never ids or contact details.
     *
     * @param  Builder<Review>  $query
     * @return list<array<string, mixed>>
     */
    private function cards(Builder $query, int $limit): array
    {
        return $query->with(['user:id,name', 'service'])
            ->latest('moderated_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Review $review): array => [
                'id' => $review->id,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'author' => Review::publicAuthor($review->user?->name),
                'verified' => true,
                'service_title' => $review->service?->translated('title'),
                'date' => ($review->created_at)?->toDateString(),
                'provider_reply' => $review->provider_reply,
                'provider_replied_at' => $review->provider_replied_at?->toDateString(),
            ])
            ->values()
            ->all();
    }
}
