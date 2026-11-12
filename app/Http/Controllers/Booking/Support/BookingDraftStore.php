<?php

namespace App\Http\Controllers\Booking\Support;

use App\Models\Attachment;
use App\Models\Service;
use App\Services\Bookings\AttachmentService;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Server-side wizard draft keyed by service id (PRD 12, 25: never in device storage).
 *
 * The payload is encrypted inside the session because it can hold birth details,
 * gotra and addresses. Drafts expire after `temple.draft_ttl_hours` of inactivity.
 */
class BookingDraftStore
{
    /**
     * Create a new draft store.
     */
    public function __construct(private Session $session, private AttachmentService $attachments) {}

    /**
     * Load the current draft for a service, purging it when it has expired.
     *
     * @return array{details: array<string, mixed>|null, schedule: array<string, mixed>|null, attachment_ids: list<string>, submission_key: string, saved_at: string|null, preselect_provider_id: int|null, expired: bool}
     */
    public function get(Service $service): array
    {
        $draft = $this->read($service);

        if ($draft !== null && $draft['saved_at'] !== null && Carbon::parse($draft['saved_at'])->addHours($this->ttlHours())->isPast()) {
            $this->forget($service, removeFiles: true);

            return [...$this->fresh(), 'expired' => true];
        }

        return [...($draft ?? $this->fresh()), 'expired' => false];
    }

    /**
     * Merge changes into the draft and stamp the save time.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function update(Service $service, array $changes): array
    {
        $draft = $this->get($service);
        unset($draft['expired']);

        $draft = [...$draft, ...$changes, 'saved_at' => now()->toIso8601String()];

        $this->session->put($this->key($service), Crypt::encryptString((string) json_encode($draft)));

        return $draft;
    }

    /**
     * Drop the draft (after a successful submission or on expiry).
     */
    public function forget(Service $service, bool $removeFiles = false): void
    {
        if ($removeFiles) {
            $ids = $this->read($service)['attachment_ids'] ?? [];

            Attachment::query()->whereIn('id', $ids)->whereNull('booking_id')->whereNull('removed_at')->get()
                ->each(fn (Attachment $attachment) => $this->attachments->remove($attachment));
        }

        $this->session->forget($this->key($service));
    }

    /**
     * When the draft expires if left untouched.
     */
    public function expiresAt(?string $savedAt): ?string
    {
        return $savedAt ? Carbon::parse($savedAt)->addHours($this->ttlHours())->toIso8601String() : null;
    }

    /**
     * Configured inactivity window in hours.
     */
    public function ttlHours(): int
    {
        return (int) config('temple.draft_ttl_hours', 24);
    }

    /**
     * Decrypt the stored draft, if any.
     *
     * @return array<string, mixed>|null
     */
    private function read(Service $service): ?array
    {
        $stored = $this->session->get($this->key($service));

        if (! is_string($stored)) {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($stored), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($decoded) ? [...$this->fresh(), ...$decoded] : null;
    }

    /**
     * An empty draft with a new idempotency key.
     *
     * @return array{details: null, schedule: null, attachment_ids: list<string>, submission_key: string, saved_at: null, preselect_provider_id: null}
     */
    private function fresh(): array
    {
        return [
            'details' => null,
            'schedule' => null,
            'attachment_ids' => [],
            'submission_key' => (string) Str::uuid(),
            'saved_at' => null,
            'preselect_provider_id' => null,
        ];
    }

    /**
     * Session key for a service's draft.
     */
    private function key(Service $service): string
    {
        return 'booking_drafts.'.$service->id;
    }
}
