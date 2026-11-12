<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\Notifications\Channels\ChannelRegistry;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Deliver one logged notification with retries (PRD service levels, AC 12).
 *
 * Each attempt is recorded on the NotificationLog. The job never touches booking
 * state; after the final failure the log is marked failed and surfaces on the
 * operations dashboard. The payload (address and body) is encrypted on the queue.
 * The log's channel (mail, sms, whatsapp) picks the configured driver.
 */
class SendNotification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * Number of attempts before the delivery is marked failed.
     */
    public int $tries = 4;

    /**
     * Create a new job instance.
     *
     * @param  string  $email  The delivery address for the log's channel (email or E.164 phone).
     * @param  array{subject: string, body: string}  $rendered
     */
    public function __construct(public NotificationLog $log, public string $email, public array $rendered) {}

    /**
     * Seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /**
     * Attempt delivery; rethrow so the queue retries with backoff.
     */
    public function handle(): void
    {
        $this->log->increment('attempts');

        try {
            $messageId = app(ChannelRegistry::class)
                ->for($this->log->channel ?: ChannelRegistry::MAIL)
                ->deliver($this->log, $this->email, $this->rendered);
        } catch (Throwable $exception) {
            $this->log->update(['status' => 'retrying', 'last_error' => mb_substr($exception->getMessage(), 0, 500)]);

            throw $exception;
        }

        $this->log->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null, 'provider_message_id' => $messageId]);
    }

    /**
     * All attempts failed: record it for operators. Booking state is left unchanged.
     */
    public function failed(?Throwable $exception): void
    {
        $this->log->refresh()->update([
            'status' => 'failed',
            'last_error' => $exception ? mb_substr($exception->getMessage(), 0, 500) : $this->log->last_error,
        ]);
    }
}
