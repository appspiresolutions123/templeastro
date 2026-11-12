<?php

namespace App\Services\Content;

use App\Enums\ContentStatus;
use App\Enums\Permission;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\ContentVersion;
use App\Models\PolicyVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Draft → review → publish with separation of duties, versions and rollback (REQ AD05, AC 20).
 */
class ContentPublisher
{
    /**
     * Save (or update) the author's working draft for a model and locale.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveDraft(Model $model, array $data, User $author, string $locale = 'en', ?string $summary = null): ContentVersion
    {
        $type = ContentTypes::get((string) ContentTypes::keyFor($model));
        $allowed = $locale === 'en' ? $type['fields'] : $type['translatable'];
        $data = Arr::only($data, $allowed);

        $draft = ContentVersion::query()
            ->where('versionable_type', $model->getMorphClass())
            ->where('versionable_id', $model->getKey())
            ->where('locale', $locale)
            ->whereIn('status', [ContentStatus::Draft, ContentStatus::Returned])
            ->where('author_id', $author->id)
            ->first();

        if ($draft) {
            $draft->update(['data' => $data, 'status' => ContentStatus::Draft, 'change_summary' => $summary]);

            return $draft;
        }

        return ContentVersion::create([
            'versionable_type' => $model->getMorphClass(),
            'versionable_id' => $model->getKey(),
            'version' => $this->nextVersion($model),
            'locale' => $locale,
            'data' => $data,
            'status' => ContentStatus::Draft,
            'change_summary' => $summary,
            'author_id' => $author->id,
        ]);
    }

    /**
     * Send a draft to the review queue.
     */
    public function submit(ContentVersion $version, User $author): ContentVersion
    {
        if (! in_array($version->status, [ContentStatus::Draft, ContentStatus::Returned], true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Only drafts can be submitted for review.'));
        }

        if ($version->locale === 'en' && $version->versionable instanceof Model) {
            $this->validateRequired($version);
        }

        $version->update(['status' => ContentStatus::InReview, 'submitted_at' => now()]);
        AuditEvent::record('content.submitted', $version->versionable, $version->change_summary, ['version' => $version->version, 'locale' => $version->locale], $author);

        return $version;
    }

    /**
     * Approve and publish (or schedule). The author can never approve their own version.
     */
    public function approve(ContentVersion $version, User $reviewer, ?string $note = null, ?string $scheduledFor = null): ContentVersion
    {
        if (! $reviewer->hasPermission(Permission::ReviewContent)) {
            throw DomainRuleException::because('FORBIDDEN', __('You are not allowed to publish content.'));
        }

        if ($version->author_id === $reviewer->id) {
            throw DomainRuleException::because('SELF_PUBLICATION', __('Authors cannot approve their own changes. Ask another reviewer.'));
        }

        if ($version->status !== ContentStatus::InReview) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Only versions in review can be approved.'));
        }

        return DB::transaction(function () use ($version, $reviewer, $note, $scheduledFor) {
            $version->update([
                'reviewer_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
                'scheduled_for' => $scheduledFor,
                'status' => $scheduledFor && now()->lt($scheduledFor) ? ContentStatus::Scheduled : ContentStatus::Approved,
            ]);

            if ($version->status === ContentStatus::Approved) {
                $this->apply($version, $reviewer);
            }

            AuditEvent::record('content.approved', $version->versionable, $note, ['version' => $version->version, 'locale' => $version->locale], $reviewer);

            return $version->refresh();
        });
    }

    /**
     * Return a version to its author with a reason.
     */
    public function returnToAuthor(ContentVersion $version, User $reviewer, string $note): ContentVersion
    {
        if (! $reviewer->hasPermission(Permission::ReviewContent) || $version->status !== ContentStatus::InReview) {
            throw DomainRuleException::because('FORBIDDEN', __('This version cannot be returned.'));
        }

        $version->update(['status' => ContentStatus::Returned, 'reviewer_id' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);
        AuditEvent::record('content.returned', $version->versionable, $note, ['version' => $version->version], $reviewer);

        return $version;
    }

    /**
     * Restore a previously published version as a new published version.
     */
    public function rollback(ContentVersion $target, User $reviewer, string $reason): ContentVersion
    {
        if (! $reviewer->hasPermission(Permission::ReviewContent) || $target->published_at === null) {
            throw DomainRuleException::because('FORBIDDEN', __('Only previously published versions can be restored.'));
        }

        return DB::transaction(function () use ($target, $reviewer, $reason) {
            $restored = ContentVersion::create([
                'versionable_type' => $target->versionable_type,
                'versionable_id' => $target->versionable_id,
                'version' => $this->nextVersion($target->versionable),
                'locale' => $target->locale,
                'data' => $target->data,
                'status' => ContentStatus::Approved,
                'change_summary' => __('Rollback to v:version: :reason', ['version' => $target->version, 'reason' => $reason]),
                'author_id' => $target->author_id,
                'reviewer_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $reason,
            ]);

            $this->apply($restored, $reviewer);
            AuditEvent::record('content.rollback', $target->versionable, $reason, ['to_version' => $target->version], $reviewer);

            return $restored->refresh();
        });
    }

    /**
     * Publish scheduled versions whose time has come.
     */
    public function publishDue(): int
    {
        $due = ContentVersion::query()->where('status', ContentStatus::Scheduled)->where('scheduled_for', '<=', now())->get();

        foreach ($due as $version) {
            $version->update(['status' => ContentStatus::Approved]);
            $this->apply($version, $version->reviewer);
        }

        return $due->count();
    }

    /**
     * Unpublish a live record while keeping its history.
     */
    public function unpublish(Model $model, User $reviewer, string $reason): void
    {
        $model->forceFill(['status' => $model instanceof PolicyVersion ? 'superseded' : 'archived'])->save();
        AuditEvent::record('content.unpublished', $model, $reason, [], $reviewer);
        Cache::flush();
    }

    /**
     * Copy version data to the live record.
     */
    private function apply(ContentVersion $version, ?User $reviewer): void
    {
        $model = $version->versionable;

        if ($model instanceof PolicyVersion && in_array($model->status, ['published', 'superseded'], true)) {
            $model = $this->forkPolicy($model);
            $version->update(['versionable_id' => $model->getKey()]);
        }

        if ($version->locale === 'en') {
            $model->fill($version->data);
        } else {
            $translations = $model->getAttribute('translations') ?? [];
            $translations[$version->locale] = array_merge($translations[$version->locale] ?? [], $version->data, ['approved' => true]);
            $model->setAttribute('translations', $translations);
        }

        if ($model instanceof PolicyVersion) {
            $model->forceFill(['status' => 'published', 'approved_by' => $reviewer?->id, 'approved_at' => now(), 'effective_at' => $model->effective_at ?? now()]);
        } else {
            $model->forceFill(['status' => 'published']);

            if (array_key_exists('published_at', $model->getAttributes())) {
                $model->forceFill(['published_at' => $model->getAttribute('published_at') ?? now()]);
            }

            if (array_key_exists('reviewed_by', $model->getAttributes())) {
                $model->forceFill(['reviewed_by' => $reviewer?->id]);
            }

            if (array_key_exists('reviewed_at', $model->getAttributes())) {
                $model->forceFill(['reviewed_at' => now()]);
            }
        }

        $model->save();

        if ($model instanceof PolicyVersion) {
            PolicyVersion::query()->where('slug', $model->slug)->whereKeyNot($model->getKey())
                ->where('status', 'published')->update(['status' => 'superseded']);
        }

        $version->update(['status' => ContentStatus::Published, 'published_at' => now()]);
        Cache::flush();
    }

    /**
     * Published policy text is immutable (accepted bookings keep their version), so changes land on a new row.
     */
    private function forkPolicy(PolicyVersion $policy): PolicyVersion
    {
        $fork = $policy->replicate(['hash', 'approved_by', 'approved_at', 'effective_at']);
        $fork->forceFill([
            'version' => (int) PolicyVersion::query()->where('slug', $policy->slug)->max('version') + 1,
            'status' => 'draft',
        ])->save();

        return $fork;
    }

    /**
     * Required metadata checks before review (PRD section 22 checklist).
     */
    private function validateRequired(ContentVersion $version): void
    {
        $model = $version->versionable;
        $data = array_merge($model->getAttributes(), $version->data);
        $key = ContentTypes::keyFor($model);
        $title = ContentTypes::get((string) $key)['title'];

        if (blank($data[$title] ?? null)) {
            throw DomainRuleException::because('VALIDATION_FAILED', __('A title is required before review.'));
        }

        if ($key === 'temple' && empty($version->data['sources'] ?? $model->getAttribute('sources'))) {
            throw DomainRuleException::because('VALIDATION_FAILED', __('Temple listings need at least one source before review.'));
        }
    }

    /**
     * Next version number for a model.
     */
    private function nextVersion(Model $model): int
    {
        return (int) ContentVersion::query()
            ->where('versionable_type', $model->getMorphClass())
            ->where('versionable_id', $model->getKey())
            ->max('version') + 1;
    }
}
