<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Support\DecideCorrectionRequest;
use App\Models\AuditEvent;
use App\Models\CorrectionRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Records a decision on a public correction suggestion. It never edits the
 * subject record: approved corrections go to editorial as a new content draft.
 */
class CorrectionRequestController extends Controller
{
    use FlashesToasts;

    /**
     * Approve or reject a correction request with a reason.
     */
    public function decide(DecideCorrectionRequest $request, CorrectionRequest $correction): RedirectResponse
    {
        if ($correction->status !== 'submitted') {
            return $this->backWithToast(__('This correction was already :status.', ['status' => $correction->status]), 'info');
        }

        $decision = $request->validated('decision');

        $correction->forceFill([
            'status' => $decision,
            'reviewer_id' => $request->user()->id,
            'decision_reason' => $request->validated('reason'),
            'decided_at' => now(),
        ])->save();

        AuditEvent::record('correction.'.$decision, $correction, $request->validated('reason'), [
            'subject_type' => class_basename($correction->subject_type),
            'subject_id' => $correction->subject_id,
            'field' => $correction->field,
        ], $request->user());

        return $this->backWithToast($decision === 'approved'
            ? __('Correction :ref approved. Nothing was published — ask an editor to create a content draft for review.', ['ref' => $correction->reference])
            : __('Correction :ref rejected.', ['ref' => $correction->reference]));
    }
}
