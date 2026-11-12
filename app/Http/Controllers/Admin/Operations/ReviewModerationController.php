<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\ReviewStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Admin\Operations\Concerns\PaginatesLists;
use App\Http\Controllers\Admin\Operations\Concerns\StreamsCsv;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Reviews\BulkModerateReviewsRequest;
use App\Http\Requests\Admin\Operations\Reviews\ModerateReviewRequest;
use App\Http\Requests\Admin\Operations\Reviews\ReplyToReviewRequest;
use App\Models\AuditEvent;
use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use App\Services\Reviews\ReviewService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Verified review moderation queue. Nothing is public until approved here; every decision
 * and relayed provider reply is audited.
 */
class ReviewModerationController extends Controller
{
    use FlashesToasts, PaginatesLists, StreamsCsv;

    /**
     * Sorts offered by the queue (`key` ascending, `-key` descending).
     *
     * @var array<string, string>
     */
    private const SORTS = ['submitted' => 'created_at', 'rating' => 'rating'];

    /**
     * Create a new controller instance.
     */
    public function __construct(private ReviewService $reviews) {}

    /**
     * Queue with filters by status, rating, provider, service and submission date.
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $query = $this->filteredQuery($filters);

        if (! $this->applySort($query, $filters['sort'], self::SORTS)) {
            $query->orderByRaw('case when status = ? then 0 else 1 end', [ReviewStatus::Pending->value])->latest('created_at');
        }

        $reviews = $query
            ->with(['booking:id,reference,completed_at', 'provider:id,name', 'service', 'moderator:id,name', 'user:id,name'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 10))
            ->withQueryString()
            ->through(fn (Review $review): array => [
                'id' => $review->id,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'language' => $review->language,
                'status' => $review->status->value,
                'status_label' => $review->status->label(),
                'tone' => $review->status->tone(),
                'author' => Review::publicAuthor($review->user?->name),
                'booking_id' => $review->booking_id,
                'booking_reference' => $review->booking?->reference,
                'completed_at' => $review->booking?->completed_at?->toIso8601String(),
                'provider' => $review->provider?->name,
                'service' => $review->service?->title,
                'moderator' => $review->moderator?->name,
                'moderated_at' => $review->moderated_at?->toIso8601String(),
                'moderation_note' => $review->moderation_note,
                'provider_reply' => $review->provider_reply,
                'provider_replied_at' => $review->provider_replied_at?->toIso8601String(),
                'created_at' => $review->created_at?->toIso8601String(),
            ]);

        $counts = Review::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('admin/reviews-moderation/Index', [
            'filters' => $filters,
            'reviews' => $reviews,
            'counts' => collect(ReviewStatus::cases())->mapWithKeys(fn (ReviewStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])->all(),
            'guidelines' => collect(ReviewService::GUIDELINES)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            'providerOptions' => Provider::query()->whereIn('id', Review::query()->whereNotNull('provider_id')->select('provider_id'))
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn (Provider $provider) => ['value' => (string) $provider->id, 'label' => $provider->name])->values(),
            'serviceOptions' => Service::query()->whereIn('id', Review::query()->whereNotNull('service_id')->select('service_id'))
                ->orderBy('title')->get(['id', 'title'])
                ->map(fn (Service $service) => ['value' => (string) $service->id, 'label' => $service->title])->values(),
        ]);
    }

    /**
     * Audited CSV of the filtered queue: ratings, titles, statuses and decisions. Review text and
     * account details are left out; the author appears as first name and initial.
     */
    public function export(Request $request): StreamedResponse
    {
        $purpose = $request->validate(['purpose' => ['required', 'string', 'min:5', 'max:255']])['purpose'];
        $filters = $this->filters($request);
        $query = $this->filteredQuery($filters);

        if (! $this->applySort($query, $filters['sort'], self::SORTS)) {
            $query->latest('created_at');
        }

        AuditEvent::record('reviews.exported', null, $purpose, [
            'filters' => array_filter($filters, fn (string $value) => $value !== ''),
            'rows' => (clone $query)->count(),
        ], $request->user());

        return $this->streamCsv('reviews-'.now()->format('Ymd-His').'.csv', [
            'review_id', 'status', 'rating', 'title', 'language', 'author', 'provider', 'service', 'booking_reference',
            'submitted_at_ist', 'moderated_by', 'moderated_at_ist', 'has_provider_reply',
        ], function (callable $write) use ($query): void {
            $ist = fn (?CarbonInterface $at): ?string => $at?->copy()->setTimezone('Asia/Kolkata')->format('Y-m-d H:i');

            $query->with(['booking:id,reference', 'provider:id,name', 'service', 'moderator:id,name', 'user:id,name'])
                ->orderByDesc('id')
                ->chunk(500, function ($reviews) use ($write, $ist): void {
                    foreach ($reviews as $review) {
                        $write([
                            $review->id,
                            $review->status->label(),
                            $review->rating,
                            $review->title,
                            $review->language,
                            Review::publicAuthor($review->user?->name),
                            $review->provider?->name,
                            $review->service?->title,
                            $review->booking?->reference,
                            $ist($review->created_at),
                            $review->moderator?->name,
                            $ist($review->moderated_at),
                            filled($review->provider_reply) ? 'yes' : 'no',
                        ]);
                    }
                });
        });
    }

    /**
     * Apply one decision to several reviews. Approval needs the same guideline confirmation as a
     * single approval; hide and reject need a reason. Each review is decided (and audited) on its
     * own, so reviews already in another state are skipped and reported.
     */
    public function bulk(BulkModerateReviewsRequest $request): RedirectResponse
    {
        $action = $request->validated('action');
        $reason = $request->validated('reason');
        $done = 0;
        $skipped = 0;

        foreach (Review::query()->whereKey($request->validated('ids'))->orderBy('id')->get() as $review) {
            try {
                match ($action) {
                    'approve' => $this->reviews->approve($review, $request->user(), $reason),
                    'reject' => $this->reviews->reject($review, $request->user(), (string) $reason),
                    'hide' => $this->reviews->hide($review, $request->user(), (string) $reason),
                };
                $done++;
            } catch (DomainRuleException) {
                $skipped++;
            }
        }

        AuditEvent::record('reviews.bulk_moderated', null, $reason, [
            'action' => $action,
            'requested' => count($request->validated('ids')),
            'decided' => $done,
            'skipped' => $skipped,
        ], $request->user());

        $verb = ['approve' => 'approved and published', 'reject' => 'rejected', 'hide' => 'hidden'][$action];
        $message = $done.' '.($done === 1 ? 'review' : 'reviews').' '.$verb.'.';

        if ($skipped > 0) {
            $message .= " {$skipped} skipped because their status had already changed.";
        }

        return $this->backWithToast($message, $done === 0 ? 'error' : 'success');
    }

    /**
     * Publish a review.
     */
    public function approve(ModerateReviewRequest $request, Review $review): RedirectResponse
    {
        $this->reviews->approve($review, $request->user(), $request->validated('reason'));

        return $this->backWithToast('Review approved and published.');
    }

    /**
     * Decline a pending review.
     */
    public function reject(ModerateReviewRequest $request, Review $review): RedirectResponse
    {
        $this->reviews->reject($review, $request->user(), (string) $request->validated('reason'));

        return $this->backWithToast('Review rejected. It will not be published.');
    }

    /**
     * Remove a review from public view.
     */
    public function hide(ModerateReviewRequest $request, Review $review): RedirectResponse
    {
        $this->reviews->hide($review, $request->user(), (string) $request->validated('reason'));

        return $this->backWithToast('Review hidden from public pages.');
    }

    /**
     * Save or remove the provider's reply.
     */
    public function reply(ReplyToReviewRequest $request, Review $review): RedirectResponse
    {
        $this->reviews->reply($review, $request->user(), $request->validated('reply'));

        return $this->backWithToast(filled($request->validated('reply')) ? 'Provider reply saved.' : 'Provider reply removed.');
    }

    /**
     * Queue query for the validated filters.
     *
     * @param  array{status: string, rating: string, provider: string, service: string, from: string, to: string, q: string, sort: string}  $filters
     * @return Builder<Review>
     */
    private function filteredQuery(array $filters): Builder
    {
        return Review::query()
            ->when($filters['status'] !== 'all', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['rating'] !== '', fn (Builder $query) => $query->where('rating', (int) $filters['rating']))
            ->when($filters['provider'] !== '', fn (Builder $query) => $query->where('provider_id', (int) $filters['provider']))
            ->when($filters['service'] !== '', fn (Builder $query) => $query->where('service_id', (int) $filters['service']))
            ->when($filters['from'] !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w
                ->where('title', 'like', '%'.$filters['q'].'%')
                ->orWhere('body', 'like', '%'.$filters['q'].'%')
                ->orWhereHas('booking', fn (Builder $b) => $b->where('reference', strtoupper($filters['q'])))));
    }

    /**
     * Allowed filters from the query string.
     *
     * @return array{status: string, rating: string, provider: string, service: string, from: string, to: string, q: string, sort: string}
     */
    private function filters(Request $request): array
    {
        $text = fn (string $key, string $default = ''): string => is_string($request->query($key)) ? trim($request->query($key)) : $default;
        $status = $text('status', ReviewStatus::Pending->value);
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';

        return [
            'status' => in_array($status, [...array_column(ReviewStatus::cases(), 'value'), 'all'], true) ? $status : ReviewStatus::Pending->value,
            'rating' => in_array($text('rating'), ['1', '2', '3', '4', '5'], true) ? $text('rating') : '',
            'provider' => ctype_digit($text('provider')) ? $text('provider') : '',
            'service' => ctype_digit($text('service')) ? $text('service') : '',
            'from' => $date('from'),
            'to' => $date('to'),
            'q' => mb_substr($text('q'), 0, 80),
            'sort' => $this->sortValue($request, array_keys(self::SORTS)),
        ];
    }
}
