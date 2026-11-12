<?php

namespace App\Http\Controllers\Partner;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartner;
use App\Http\Controllers\Partner\Concerns\ReadsListFilters;
use App\Models\AuditEvent;
use App\Models\PartnerSubmission;
use App\Models\PilgrimagePackage;
use App\Models\Service;
use App\Services\Partners\PartnerPortal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every change a partner proposed, with its review outcome; pending ones can be withdrawn.
 */
class SubmissionController extends Controller
{
    use InteractsWithPartner, ReadsListFilters;

    /**
     * List the partner's submissions, filtered by status, type and sent date.
     */
    public function index(Request $request, PartnerPortal $portal): Response
    {
        $provider = $this->partner($request);
        $types = $provider->type->isTourOperator()
            ? [PartnerSubmission::SUBJECT_PROFILE, PartnerSubmission::SUBJECT_PACKAGE]
            : [PartnerSubmission::SUBJECT_PROFILE, PartnerSubmission::SUBJECT_SERVICE, PartnerSubmission::SUBJECT_PRICE];
        $filters = $this->listFilters($request, [
            'status' => [Rule::in(['pending', 'approved', 'rejected', 'withdrawn'])],
            'type' => [Rule::in($types)],
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d'],
        ]);
        $status = $filters['status'] ?: null;

        $filtered = fn () => $provider->submissions()
            ->when($filters['type'] !== '', fn ($query) => $query->where('subject_type', $filters['type']))
            ->when($filters['from'] !== '', fn ($query) => $query->where('created_at', '>=', $this->dayStart($filters['from'])))
            ->when($filters['to'] !== '', fn ($query) => $query->where('created_at', '<=', $this->dayEnd($filters['to'])));

        $submissions = $filtered()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $titles = Service::query()
            ->whereIn('id', collect($submissions->items())->whereNotIn('subject_type', [PartnerSubmission::SUBJECT_PROFILE, PartnerSubmission::SUBJECT_PACKAGE])->pluck('subject_id')->filter()->unique())
            ->pluck('title', 'id');

        return Inertia::render('partner/Requests', [
            'status' => $status,
            'filters' => Arr::except($filters, 'status'),
            'types' => $types,
            'requests' => collect($submissions->items())->map(fn (PartnerSubmission $submission) => $portal->submissionRow(
                $submission,
                match (true) {
                    $submission->subject_type === PartnerSubmission::SUBJECT_PROFILE => null,
                    $submission->subject_type === PartnerSubmission::SUBJECT_PACKAGE => (string) (PilgrimagePackage::query()->whereKey($submission->subject_id)->value('title') ?? $submission->data['title'] ?? ''),
                    $submission->subject_id !== null => $titles[$submission->subject_id] ?? null,
                    default => (string) ($submission->data['title'] ?? ''),
                },
            ))->values()->all(),
            'counts' => $filtered()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total) => (int) $total),
            'pagination' => [
                'current_page' => $submissions->currentPage(),
                'last_page' => $submissions->lastPage(),
                'prev_page_url' => $submissions->previousPageUrl(),
                'next_page_url' => $submissions->nextPageUrl(),
                'total' => $submissions->total(),
            ],
        ]);
    }

    /**
     * Withdraw one of the partner's own pending submissions.
     */
    public function withdraw(Request $request, PartnerSubmission $submission): RedirectResponse
    {
        abort_unless((int) $submission->provider_id === $this->partner($request)->id, 404);

        $withdrawn = PartnerSubmission::query()->whereKey($submission->id)->pending()->update(['status' => 'withdrawn', 'updated_at' => now()]);

        if ($withdrawn === 0) {
            throw DomainRuleException::because('INVALID_TRANSITION', __('Only pending requests can be withdrawn.'));
        }

        AuditEvent::record('partner.submission_withdrawn', $submission, null, ['subject' => $submission->subject_type], $request->user());

        return $this->backWithToast(__('Request withdrawn.'));
    }
}
