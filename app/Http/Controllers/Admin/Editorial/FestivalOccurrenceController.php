<?php

namespace App\Http\Controllers\Admin\Editorial;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Editorial\OccurrenceRequest;
use App\Models\AuditEvent;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

/**
 * Annual regional occurrences of a festival. Editors draft them; a different reviewer publishes (REQ F02).
 */
class FestivalOccurrenceController extends Controller
{
    /**
     * Add a draft occurrence.
     */
    public function store(OccurrenceRequest $request, Festival $festival): RedirectResponse
    {
        $occurrence = $festival->occurrences()->create($request->validated() + ['status' => 'draft']);
        AuditEvent::record('occurrence.created', $occurrence, null, ['festival' => $festival->slug, 'year' => $occurrence->year, 'region' => $occurrence->region]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Occurrence saved as draft. A reviewer must publish it.']);

        return back();
    }

    /**
     * Edit an occurrence. Any change takes it out of publication until it is reviewed again.
     */
    public function update(OccurrenceRequest $request, FestivalOccurrence $occurrence): RedirectResponse
    {
        $wasPublished = $occurrence->status === 'published';
        $occurrence->update($request->validated() + ['status' => 'draft', 'reviewed_by' => null, 'reviewed_at' => null]);
        AuditEvent::record('occurrence.updated', $occurrence, null, ['was_published' => $wasPublished]);
        Cache::flush();
        Inertia::flash('toast', ['type' => 'success', 'message' => $wasPublished
            ? 'Occurrence updated and withdrawn until a reviewer publishes it again.'
            : 'Occurrence updated.']);

        return back();
    }

    /**
     * Remove a draft occurrence.
     */
    public function destroy(FestivalOccurrence $occurrence): RedirectResponse
    {
        if ($occurrence->status === 'published') {
            throw DomainRuleException::because('INVALID_TRANSITION', 'Published occurrences cannot be deleted. Edit it to withdraw it first.');
        }

        AuditEvent::record('occurrence.deleted', $occurrence, null, ['year' => $occurrence->year, 'region' => $occurrence->region]);
        $occurrence->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft occurrence removed.']);

        return back();
    }

    /**
     * Publish a reviewed occurrence. The person who last edited it cannot publish it.
     */
    public function publish(Request $request, FestivalOccurrence $occurrence): RedirectResponse
    {
        $request->validate(['confirm_source' => ['accepted']], ['confirm_source.accepted' => 'Confirm you checked the date and convention against the cited source.']);

        if (empty($occurrence->sources)) {
            throw DomainRuleException::because('VALIDATION_FAILED', 'An occurrence needs at least one source before it can be published.');
        }

        $lastEditor = AuditEvent::query()->where('subject_type', 'FestivalOccurrence')->where('subject_id', (string) $occurrence->id)
            ->whereIn('action', ['occurrence.created', 'occurrence.updated'])->latest('id')->value('actor_id');

        if ($lastEditor === $request->user()->id) {
            throw DomainRuleException::because('SELF_PUBLICATION', 'Authors cannot approve their own changes. Ask another reviewer.');
        }

        $occurrence->update(['status' => 'published', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        AuditEvent::record('occurrence.published', $occurrence, null, ['year' => $occurrence->year, 'region' => $occurrence->region]);
        Cache::flush();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Occurrence published.']);

        return back();
    }
}
