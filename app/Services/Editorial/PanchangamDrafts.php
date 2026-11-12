<?php

namespace App\Services\Editorial;

use App\Enums\Permission;
use App\Exceptions\DomainRuleException;
use App\Models\AuditEvent;
use App\Models\PanchangamDay;
use App\Models\PanchangamDraft;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Manual Panchangam entry with maker/checker review. Drafts never touch the published
 * panchangam_days row; a different reviewer publishes them as the next version.
 */
class PanchangamDrafts
{
    /**
     * Create or update the author's draft for a city, date and convention.
     *
     * @param  array{city_id: int, date: string, convention: string}  $key
     * @param  array<string, mixed>  $attributes  panchangam_days attributes (public shape)
     */
    public function save(array $key, array $attributes, User $author, ?PanchangamDraft $draft = null, ?string $summary = null): PanchangamDraft
    {
        if ($draft !== null) {
            $this->assertAuthor($draft, $author);

            if (! in_array($draft->status, PanchangamDraft::EDITABLE, true)) {
                throw DomainRuleException::because('INVALID_TRANSITION', 'This draft is waiting for review or already closed. Start a new draft to change it.');
            }
        }

        $waiting = PanchangamDraft::query()
            ->where('city_id', $key['city_id'])->whereDate('date', $key['date'])->where('convention', $key['convention'])
            ->where('status', 'in_review')
            ->when($draft, fn ($q) => $q->whereKeyNot($draft->id))
            ->exists();

        if ($waiting) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'Another draft for this city and date is already waiting for review.');
        }

        $draft ??= PanchangamDraft::query()
            ->where('city_id', $key['city_id'])->whereDate('date', $key['date'])->where('convention', $key['convention'])
            ->where('author_id', $author->id)->whereIn('status', PanchangamDraft::EDITABLE)
            ->first() ?? new PanchangamDraft(['author_id' => $author->id, 'status' => 'draft']);

        $day = $this->liveDay($key);

        $draft->fill([
            'city_id' => $key['city_id'],
            'date' => $key['date'],
            'convention' => $key['convention'],
            'panchangam_day_id' => $day?->id,
            'version' => ($day?->version ?? 0) + 1,
            'data' => $attributes,
        ])->save();

        AuditEvent::record('panchangam.draft_saved', $draft->city, $summary, [
            'draft_id' => $draft->id, 'date' => $key['date'], 'convention' => $key['convention'], 'version' => $draft->version,
        ], $author);

        return $draft;
    }

    /**
     * Send the draft to a reviewer.
     */
    public function submit(PanchangamDraft $draft, User $author): PanchangamDraft
    {
        $this->assertAuthor($draft, $author);

        if (! in_array($draft->status, PanchangamDraft::EDITABLE, true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only drafts can be submitted for review.');
        }

        $draft->update(['status' => 'in_review', 'submitted_at' => now(), 'review_note' => null]);
        AuditEvent::record('panchangam.submitted', $draft->city, null, ['draft_id' => $draft->id, 'date' => $draft->date->toDateString()], $author);

        return $draft;
    }

    /**
     * Publish the reviewed draft as the next version of the day.
     */
    public function publish(PanchangamDraft $draft, User $reviewer): PanchangamDay
    {
        $this->assertReviewer($draft, $reviewer);

        $day = DB::transaction(function () use ($draft, $reviewer): PanchangamDay {
            $key = ['city_id' => $draft->city_id, 'date' => $draft->date->toDateString(), 'convention' => $draft->convention];
            $day = $this->liveDay($key) ?? new PanchangamDay([...$key, 'version' => 0]);

            $day->fill([
                ...$draft->data,
                'status' => 'published',
                'version' => $day->exists ? $day->version + 1 : 1,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'published_at' => now(),
                'data_import_id' => null,
            ])->save();

            $draft->update([
                'status' => 'published',
                'panchangam_day_id' => $day->id,
                'version' => $day->version,
                'reviewer_id' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            return $day;
        });

        Cache::flush();
        AuditEvent::record('panchangam.published', $draft->city, null, [
            'draft_id' => $draft->id, 'day_id' => $day->id, 'date' => $draft->date->toDateString(), 'version' => $day->version,
        ], $reviewer);

        return $day;
    }

    /**
     * Return the draft to its author with a note.
     */
    public function returnToAuthor(PanchangamDraft $draft, User $reviewer, string $note): PanchangamDraft
    {
        $this->assertReviewer($draft, $reviewer);

        $draft->update(['status' => 'returned', 'reviewer_id' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);
        AuditEvent::record('panchangam.returned', $draft->city, $note, ['draft_id' => $draft->id, 'date' => $draft->date->toDateString()], $reviewer);

        return $draft;
    }

    /**
     * Author abandons a draft (kept for history).
     */
    public function discard(PanchangamDraft $draft, User $author): void
    {
        $this->assertAuthor($draft, $author);

        if (! in_array($draft->status, PanchangamDraft::EDITABLE, true)) {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only drafts can be discarded.');
        }

        $draft->update(['status' => 'discarded']);
        AuditEvent::record('panchangam.draft_discarded', $draft->city, null, ['draft_id' => $draft->id], $author);
    }

    /**
     * The existing day (any status) for a key.
     *
     * @param  array{city_id: int, date: string, convention: string}  $key
     */
    public function liveDay(array $key): ?PanchangamDay
    {
        return PanchangamDay::query()
            ->where('city_id', $key['city_id'])->whereDate('date', $key['date'])->where('convention', $key['convention'])
            ->first();
    }

    /**
     * Only the author changes a draft.
     */
    private function assertAuthor(PanchangamDraft $draft, User $user): void
    {
        if ($draft->author_id !== $user->id) {
            throw DomainRuleException::because('FORBIDDEN', 'Only the author can change this draft.');
        }
    }

    /**
     * Reviewer holds content.review, is not the author and the draft is waiting.
     */
    private function assertReviewer(PanchangamDraft $draft, User $reviewer): void
    {
        if (! $reviewer->hasPermission(Permission::ReviewContent)) {
            throw DomainRuleException::because('FORBIDDEN', 'You are not allowed to publish Panchangam data.');
        }

        if ($draft->author_id === $reviewer->id) {
            throw DomainRuleException::because('SELF_PUBLICATION', 'Authors cannot approve their own changes. Ask another reviewer.');
        }

        if ($draft->status !== 'in_review') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Only drafts waiting for review can be published or returned.');
        }
    }
}
