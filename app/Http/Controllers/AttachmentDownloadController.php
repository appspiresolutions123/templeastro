<?php

namespace App\Http\Controllers;

use App\Enums\AccessPurpose;
use App\Enums\Permission;
use App\Models\Attachment;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentDownloadController extends Controller
{
    /**
     * Stream a clean private file to its owner, authorized staff or the partner assigned to the confirmed booking via a short-lived signed URL.
     * Staff may append an unsigned `purpose` query value, which is written to the audit log.
     */
    public function __invoke(Request $request, Attachment $attachment): StreamedResponse
    {
        $user = $request->user();
        $isOwner = $attachment->user_id === $user->id && $attachment->visible_to_owner;
        $isStaff = $user->hasPermission(Permission::ViewSensitiveIntake);
        $isAssignedPartner = $this->isAssignedPartner($user, $attachment);

        abort_unless(($isOwner || $isStaff || $isAssignedPartner) && $attachment->isAvailable(), 404);

        if ($isAssignedPartner && ! $isOwner && ! $isStaff) {
            AuditEvent::record('attachment.downloaded', $attachment, 'Assigned provider access', [
                'booking_id' => $attachment->booking_id,
                'provider_id' => $user->provider?->id,
            ], $user);
        }

        if ($isStaff && ! $isOwner) {
            $purpose = AccessPurpose::tryFrom($request->string('purpose')->toString());

            AuditEvent::record('attachment.downloaded', $attachment, $purpose?->label() ?? 'Operational access', [
                'booking_id' => $attachment->booking_id,
                'purpose' => $purpose?->value,
            ], $user);
        }

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The partner assigned to a confirmed booking may download its floor plans.
     */
    private function isAssignedPartner(User $user, Attachment $attachment): bool
    {
        $booking = $attachment->booking;

        return $attachment->kind === 'floor_plan'
            && $booking !== null
            && $user->isPartner()
            && (int) $booking->assigned_provider_id === $user->provider?->id
            && $booking->status->isConfirmedBooking();
    }
}
