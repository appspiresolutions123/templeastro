<?php

namespace App\Services\Reviews;

use App\Enums\BookingStatus;
use App\Enums\ReviewStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Verified reviews: one per completed booking, written by its owner within the review
 * window, and public only after a moderator approves it (PRD REQ 03 and section 04).
 */
class ReviewService
{
    /**
     * Days after completion during which a review can be written.
     */
    public const WINDOW_DAYS = 90;

    /**
     * Moderation guidelines a moderator confirms before approving.
     *
     * @var array<string, string>
     */
    public const GUIDELINES = [
        'no_personal_data' => 'Contains no personal data (phone numbers, addresses, birth details, other people’s names).',
        'no_claims' => 'Makes no medical, financial, legal or guaranteed-outcome claims.',
        'no_abuse' => 'Contains no abuse, hate, threats or discrimination.',
        'about_service' => 'Describes the devotee’s own experience of this booking.',
    ];

    /**
     * Whether and why the owner may write or edit a review for this booking.
     *
     * @return array{can_create: bool, can_edit: bool, reason: string|null, closes_at: string|null}
     */
    public function eligibility(Booking $booking, ?Review $existing = null): array
    {
        $closesAt = $booking->completed_at?->copy()->addDays(self::WINDOW_DAYS);

        if ($existing !== null) {
            return [
                'can_create' => false,
                'can_edit' => $existing->status === ReviewStatus::Pending,
                'reason' => $existing->status === ReviewStatus::Pending ? null : 'already_reviewed',
                'closes_at' => $closesAt?->toIso8601String(),
            ];
        }

        $reason = match (true) {
            $booking->status !== BookingStatus::Completed || $booking->completed_at === null => 'not_completed',
            $closesAt->isPast() => 'window_closed',
            default => null,
        };

        return [
            'can_create' => $reason === null,
            'can_edit' => false,
            'reason' => $reason,
            'closes_at' => $closesAt?->toIso8601String(),
        ];
    }

    /**
     * Create the owner's review for a completed booking.
     *
     * @param  array{rating: int, title: string, body: string}  $data
     */
    public function submit(User $user, Booking $booking, array $data): Review
    {
        return DB::transaction(function () use ($user, $booking, $data): Review {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $existing = Review::query()->where('booking_id', $booking->id)->first();
            $eligibility = $this->eligibility($booking, $existing);

            if (! $eligibility['can_create']) {
                throw DomainRuleException::because('REVIEW_NOT_ALLOWED', $this->refusal($eligibility['reason']));
            }

            return Review::create([
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'provider_id' => $booking->assigned_provider_id,
                'service_id' => $booking->service_id,
                'rating' => (int) $data['rating'],
                'title' => trim($data['title']),
                'body' => trim($data['body']),
                'language' => app()->getLocale(),
                'status' => ReviewStatus::Pending,
            ]);
        });
    }

    /**
     * Edit a review while it still awaits moderation.
     *
     * @param  array{rating: int, title: string, body: string}  $data
     */
    public function update(Review $review, array $data): Review
    {
        if ($review->status !== ReviewStatus::Pending) {
            throw DomainRuleException::because('REVIEW_LOCKED', __('This review has already been moderated and can no longer be edited.'));
        }

        $review->update([
            'rating' => (int) $data['rating'],
            'title' => trim($data['title']),
            'body' => trim($data['body']),
        ]);

        return $review;
    }

    /**
     * Publish a review after the moderator confirms every guideline.
     */
    public function approve(Review $review, User $moderator, ?string $note = null): Review
    {
        return $this->moderate($review, $moderator, ReviewStatus::Approved, $note, [ReviewStatus::Pending, ReviewStatus::Hidden, ReviewStatus::Rejected]);
    }

    /**
     * Decline a pending review with a reason.
     */
    public function reject(Review $review, User $moderator, string $reason): Review
    {
        return $this->moderate($review, $moderator, ReviewStatus::Rejected, $reason, [ReviewStatus::Pending]);
    }

    /**
     * Take a review out of public view with a reason.
     */
    public function hide(Review $review, User $moderator, string $reason): Review
    {
        return $this->moderate($review, $moderator, ReviewStatus::Hidden, $reason, [ReviewStatus::Pending, ReviewStatus::Approved]);
    }

    /**
     * Record (or clear) the provider's reply, relayed by an operator.
     */
    public function reply(Review $review, User $operator, ?string $reply): Review
    {
        $reply = filled($reply) ? trim((string) $reply) : null;

        $review->forceFill([
            'provider_reply' => $reply,
            'provider_replied_at' => $reply !== null ? now() : null,
        ])->save();

        AuditEvent::record($reply !== null ? 'review.reply_saved' : 'review.reply_removed', $review, null, [
            'review_id' => $review->id,
            'provider_id' => $review->provider_id,
        ], $operator);

        return $review;
    }

    /**
     * Owner projection for the account booking page.
     *
     * @return array<string, mixed>|null
     */
    public function forOwner(?Review $review): ?array
    {
        if ($review === null) {
            return null;
        }

        return [
            'id' => $review->id,
            'rating' => $review->rating,
            'title' => $review->title,
            'body' => $review->body,
            'status' => $review->status->value,
            'status_label' => __($review->status->label()),
            'tone' => $review->status->tone(),
            'created_at' => $review->created_at?->toIso8601String(),
            'provider_reply' => $review->status === ReviewStatus::Approved ? $review->provider_reply : null,
        ];
    }

    /**
     * Apply a moderation decision with an audit trail.
     *
     * @param  list<ReviewStatus>  $from
     */
    private function moderate(Review $review, User $moderator, ReviewStatus $to, ?string $note, array $from): Review
    {
        if (! in_array($review->status, $from, true)) {
            throw DomainRuleException::because('REVIEW_STATE', __('This review is :status and cannot be changed that way.', ['status' => strtolower($review->status->label())]));
        }

        $previous = $review->status;

        $review->forceFill([
            'status' => $to,
            'moderated_by' => $moderator->id,
            'moderated_at' => now(),
            'moderation_note' => filled($note) ? trim((string) $note) : null,
        ])->save();

        AuditEvent::record('review.'.$to->value, $review, $note, [
            'review_id' => $review->id,
            'from' => $previous->value,
            'provider_id' => $review->provider_id,
            'service_id' => $review->service_id,
        ], $moderator);

        return $review;
    }

    /**
     * Devotee-facing refusal message for an eligibility reason.
     */
    private function refusal(?string $reason): string
    {
        return match ($reason) {
            'not_completed' => __('You can share your experience once this booking is completed.'),
            'window_closed' => __('Reviews can be written up to :days days after the booking is completed.', ['days' => self::WINDOW_DAYS]),
            default => __('You have already reviewed this booking.'),
        };
    }
}
