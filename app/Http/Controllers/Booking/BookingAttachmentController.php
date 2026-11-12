<?php

namespace App\Http\Controllers\Booking;

use App\Enums\ScanStatus;
use App\Http\Controllers\Booking\Support\BookingDraftStore;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\StoreBookingAttachmentRequest;
use App\Models\Attachment;
use App\Models\Service;
use App\Models\User;
use App\Services\Bookings\AttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Optional floor-plan uploads on the Vastu wizard (V S05, REQ V03, AC 09).
 * Files are quarantined and scanned by AttachmentService; only the owner sees them.
 */
class BookingAttachmentController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private BookingDraftStore $drafts, private AttachmentService $attachments) {}

    /**
     * Upload one file into the signed-in user's draft.
     */
    public function store(StoreBookingAttachmentRequest $request, string $locale, int $serviceId): RedirectResponse
    {
        $service = $this->findService($serviceId);

        /** @var User $user */
        $user = $request->user();

        $attachment = $this->attachments->store($request->file('file'), $user, null, 'floor_plan');

        $draft = $this->drafts->get($service);
        $this->drafts->update($service, [
            'attachment_ids' => array_values(array_unique([...$draft['attachment_ids'], $attachment->id])),
        ]);

        Inertia::flash('toast', $attachment->scan_status === ScanStatus::Clean
            ? ['type' => 'success', 'message' => __(':name passed the safety check.', ['name' => $attachment->original_name])]
            : ['type' => 'error', 'message' => __(':name was rejected: :reason', ['name' => $attachment->original_name, 'reason' => $attachment->rejected_reason])]);

        return back();
    }

    /**
     * Remove a draft file immediately (PRD 07: remove files from a draft on request).
     */
    public function destroy(Request $request, string $locale, int $serviceId, string $attachmentId): RedirectResponse
    {
        $service = $this->findService($serviceId);

        $attachment = Attachment::query()
            ->whereKey($attachmentId)
            ->where('user_id', $request->user()->id)
            ->whereNull('booking_id')
            ->whereNull('removed_at')
            ->firstOrFail();

        $this->attachments->remove($attachment);

        $draft = $this->drafts->get($service);
        $this->drafts->update($service, [
            'attachment_ids' => array_values(array_diff($draft['attachment_ids'], [$attachment->id])),
        ]);

        Inertia::flash('toast', ['type' => 'info', 'message' => __(':name was removed.', ['name' => $attachment->original_name])]);

        return back();
    }

    /**
     * A service that accepts file uploads.
     */
    private function findService(int $serviceId): Service
    {
        return Service::query()->where('accepts_attachments', true)->whereIn('status', ['published', 'paused'])->findOrFail($serviceId);
    }
}
