<?php

namespace App\Services\Bookings;

use App\Enums\ScanStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Private floor-plan and deliverable files with server-side type checks,
 * quarantine and short-lived signed access (REQ V03, N12, AC 09).
 */
class AttachmentService
{
    /**
     * Store an upload in quarantine and scan it.
     */
    public function store(UploadedFile $file, User $uploader, ?Booking $booking = null, string $kind = 'floor_plan'): Attachment
    {
        $count = Attachment::query()
            ->whereNull('removed_at')
            ->where('kind', $kind)
            ->when($booking, fn ($q) => $q->where('booking_id', $booking->id), fn ($q) => $q->where('user_id', $uploader->id)->whereNull('booking_id'))
            ->count();

        if ($kind === 'floor_plan' && $count >= Attachment::MAX_PER_BOOKING) {
            throw DomainRuleException::because('FILE_REJECTED', __('You can attach up to :max files.', ['max' => Attachment::MAX_PER_BOOKING]));
        }

        if ($file->getSize() > Attachment::MAX_BYTES) {
            throw DomainRuleException::because('FILE_REJECTED', __('Files must be 10 MB or smaller.'));
        }

        $attachment = Attachment::create([
            'booking_id' => $booking?->id,
            'user_id' => $booking?->user_id ?? $uploader->id,
            'kind' => $kind,
            'disk' => 'local',
            'path' => 'pending',
            'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 120),
            'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'scan_status' => ScanStatus::Pending,
            'uploaded_by' => $uploader->id,
            'visible_to_owner' => true,
            'retention_expires_at' => now()->addDays(180),
        ]);

        $path = $file->storeAs('attachments/'.$attachment->id, 'file', 'local');
        $attachment->update(['path' => $path]);

        return $this->scan($attachment);
    }

    /**
     * Verify the real file signature and quarantine anything unsafe.
     */
    public function scan(Attachment $attachment): Attachment
    {
        $disk = Storage::disk($attachment->disk);
        $head = (string) substr((string) $disk->get($attachment->path), 0, 2048);

        $detected = match (true) {
            str_starts_with($head, '%PDF-') => 'application/pdf',
            str_starts_with($head, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'image/png',
            default => null,
        };

        $reason = match (true) {
            $detected === null || ! in_array($detected, Attachment::ALLOWED_MIMES, true) => __('Only PDF, JPG or PNG files are accepted.'),
            str_contains($head, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE') => __('The file failed the safety scan.'),
            stripos($head, '<script') !== false || str_contains($head, '/JavaScript') => __('The file contains active content and was rejected.'),
            default => null,
        };

        if ($reason !== null) {
            $disk->delete($attachment->path);
            $attachment->update(['scan_status' => ScanStatus::Rejected, 'rejected_reason' => $reason]);

            return $attachment;
        }

        $attachment->update(['scan_status' => ScanStatus::Clean, 'mime' => $detected]);

        return $attachment;
    }

    /**
     * Remove a file from use (immediate for drafts; storage purge follows retention).
     */
    public function remove(Attachment $attachment): void
    {
        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->update(['removed_at' => now()]);
    }

    /**
     * Short-lived signed download URL. Never returned for quarantined or rejected files.
     */
    public function temporaryUrl(Attachment $attachment, int $minutes = 10): ?string
    {
        if (! $attachment->isAvailable()) {
            return null;
        }

        return URL::temporarySignedRoute('attachments.download', now()->addMinutes($minutes), ['attachment' => $attachment->id]);
    }
}
