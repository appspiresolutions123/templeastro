<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Notifications\Channels\ChannelRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Read model for everything the platform sent: the admin message outbox and the devotee's
 * non-production dev inbox. Destinations are always masked; one-time codes are redacted in
 * production (NotificationLog::displayBody()).
 */
class Outbox
{
    /**
     * Delivery statuses.
     *
     * @var array<string, string>
     */
    public const STATUSES = ['queued' => 'Queued', 'retrying' => 'Retrying', 'sent' => 'Sent', 'failed' => 'Failed'];

    /**
     * Filters echoed back to the page.
     *
     * @return array{channel: string, status: string, template: string, q: string, from: string, to: string}
     */
    public function filters(Request $request): array
    {
        $channel = $request->string('channel')->toString();
        $status = $request->string('status')->toString();

        return [
            'channel' => in_array($channel, ChannelRegistry::CHANNELS, true) ? $channel : '',
            'status' => array_key_exists($status, self::STATUSES) ? $status : '',
            'template' => Str::limit($request->string('template')->toString(), 64, ''),
            'q' => trim(Str::limit($request->string('q')->toString(), 120, '')),
            'from' => $request->string('from')->toString(),
            'to' => $request->string('to')->toString(),
        ];
    }

    /**
     * Filtered outbox query, newest first.
     *
     * @param  array{channel: string, status: string, template: string, q: string, from: string, to: string}  $filters
     * @return Builder<NotificationLog>
     */
    public function query(array $filters): Builder
    {
        $q = $filters['q'];

        return NotificationLog::query()
            ->with(['user:id,name,email', 'booking:id,reference'])
            ->when($filters['channel'] !== '', fn (Builder $query) => $query->where('channel', $filters['channel']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['template'] !== '', fn (Builder $query) => $query->where('template', $filters['template']))
            ->when($this->date($filters['from']), fn (Builder $query, Carbon $date) => $query->where('created_at', '>=', $date->startOfDay()->utc()))
            ->when($this->date($filters['to']), fn (Builder $query, Carbon $date) => $query->where('created_at', '<=', $date->endOfDay()->utc()))
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas('booking', fn (Builder $booking) => $booking->where('reference', Str::upper($q)))
                ->orWhereHas('user', fn (Builder $user) => $user->where('email', 'like', '%'.addcslashes(Str::lower($q), '%_').'%'))
                ->orWhereIn('recipient_hash', array_filter([
                    NotificationLog::recipientHash($q),
                    ($phone = MessagingPreferences::normalizePhone($q)) ? NotificationLog::recipientHash($phone) : null,
                ]))))
            ->latest('id');
    }

    /**
     * Template keys seen in the log, for the filter.
     *
     * @return list<array{value: string, label: string}>
     */
    public function templateOptions(): array
    {
        return NotificationLog::query()->distinct()->orderBy('template')->pluck('template')
            ->map(fn (string $template): array => ['value' => $template, 'label' => self::templateLabel($template)])
            ->values()->all();
    }

    /**
     * Channel options.
     *
     * @return list<array{value: string, label: string}>
     */
    public function channelOptions(): array
    {
        return collect(ChannelRegistry::LABELS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all();
    }

    /**
     * Status options.
     *
     * @return list<array{value: string, label: string}>
     */
    public function statusOptions(): array
    {
        return collect(self::STATUSES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all();
    }

    /**
     * List row (no body).
     *
     * @return array<string, mixed>
     */
    public function row(NotificationLog $log): array
    {
        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'sent_at' => $log->sent_at?->toIso8601String(),
            'channel' => $log->channel,
            'channel_label' => ChannelRegistry::LABELS[$log->channel] ?? $log->channel,
            'template' => $log->template,
            'template_label' => self::templateLabel($log->template),
            'template_version' => $log->template_version,
            'destination' => $log->destination,
            'status' => $log->status,
            'attempts' => $log->attempts,
            'subject' => $log->displaySubject(),
            'is_sensitive' => $log->is_sensitive,
            'user' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name, 'email' => $log->user->maskedEmail()] : null,
            'booking' => $log->booking ? ['id' => $log->booking->id, 'reference' => $log->booking->reference] : null,
        ];
    }

    /**
     * Full detail including the rendered body.
     *
     * @return array<string, mixed>
     */
    public function detail(NotificationLog $log): array
    {
        return [
            ...$this->row($log),
            'body' => $log->displayBody(),
            'redacted' => $log->is_sensitive && ! NotificationLog::revealsSecrets(),
            'provider' => $log->provider,
            'provider_message_id' => $log->provider_message_id,
            'last_error' => $log->last_error,
        ];
    }

    /**
     * A devotee's own most recent messages (by account or by their email or phone address).
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(User $user, int $limit = 30): array
    {
        $hashes = array_filter([
            NotificationLog::recipientHash($user->email),
            ($phone = MessagingPreferences::normalizePhone($user->phone)) ? NotificationLog::recipientHash($phone) : null,
        ]);

        return NotificationLog::query()
            ->where(fn (Builder $query) => $query->where('user_id', $user->id)->orWhere(fn (Builder $own) => $own->whereNull('user_id')->whereIn('recipient_hash', $hashes)))
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (NotificationLog $log): array => [
                'id' => $log->id,
                'created_at' => $log->created_at?->toIso8601String(),
                'channel' => $log->channel,
                'channel_label' => ChannelRegistry::LABELS[$log->channel] ?? $log->channel,
                'template_label' => self::templateLabel($log->template),
                'destination' => $log->destination,
                'status' => $log->status,
                'subject' => $log->displaySubject(),
                'body' => $log->displayBody(),
                'is_sensitive' => $log->is_sensitive,
            ])
            ->values()
            ->all();
    }

    /**
     * Readable template name ("booking_confirmed" → "Booking confirmed").
     */
    public static function templateLabel(string $template): string
    {
        return Str::of($template)->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * Parse a YYYY-MM-DD filter as an IST date.
     */
    private function date(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m-d', $value, 'Asia/Kolkata') ?: null;
    }
}
