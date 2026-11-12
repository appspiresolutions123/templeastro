<?php

namespace App\Services\Account;

use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The devotee's in-app notification centre: every notice we sent them (one entry per notice,
 * read from the email copy that every notice has), newest first, with read state.
 * One-time codes and staff-only notices are never listed. Owner-scoped.
 */
class NoticeFeed
{
    /**
     * Templates that are never listed (one-time codes are sensitive and expire in minutes).
     *
     * @var list<string>
     */
    private const HIDDEN = ['login_code', 'email_change_code', 'staff_sign_in_notice'];

    /**
     * In-app title and tone per template key (English keys, translated on display).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const KINDS = [
        'request_received' => ['Request received', 'info'],
        'offer_issued' => ['Your offer is ready', 'action'],
        'booking_confirmed' => ['Booking confirmed', 'success'],
        'booking_cancelled' => ['Booking cancelled', 'danger'],
        'reschedule_proposed' => ['A new time was proposed', 'action'],
        'clarification_requested' => ['We need a detail from you', 'action'],
        'booking_completed' => ['Service completed', 'success'],
        'refund_sent' => ['Refund sent', 'success'],
        'request_rejected' => ['Request could not be offered', 'danger'],
        'reminder_24h' => ['Reminder: your booking is tomorrow', 'info'],
        'reminder_2h' => ['Starting soon', 'info'],
        'reminder_festival' => ['Festival reminder', 'info'],
        'reminder_panchangam' => ['Daily Panchangam', 'info'],
        'reminder_family_date' => ['Family date reminder', 'info'],
        'email_changed_notice' => ['Your sign-in email was changed', 'warning'],
    ];

    /**
     * The user's listed notices, newest first.
     *
     * @return Builder<NotificationLog>
     */
    public function query(User $user, bool $unreadOnly = false): Builder
    {
        return NotificationLog::query()
            ->where('user_id', $user->id)
            ->where('channel', 'mail')
            ->where('is_sensitive', false)
            ->whereNotIn('template', self::HIDDEN)
            ->when($unreadOnly, fn (Builder $query) => $query->whereNull('read_at'))
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * Number of notices the user has not opened.
     */
    public function unreadCount(User $user): int
    {
        return $this->query($user, true)->count();
    }

    /**
     * One notice for the notification centre.
     *
     * @return array{id: int, kind: string, title: string, subject: string|null, preview: string, tone: string, booking: array{id: string, reference: string, service: string|null}|null, href: string|null, read: bool, created_at: string|null}
     */
    public function present(NotificationLog $log, ?Booking $booking = null): array
    {
        [$title, $tone] = self::KINDS[$log->template] ?? [null, 'info'];

        return [
            'id' => $log->id,
            'kind' => (string) $log->template,
            'title' => $title !== null ? __($title) : (string) $log->displaySubject(),
            'subject' => $log->displaySubject(),
            'preview' => $this->preview((string) $log->displayBody()),
            'tone' => $tone,
            'booking' => $booking ? [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'service' => $booking->service?->translated('title'),
            ] : null,
            'href' => $this->target($log, $booking),
            'read' => $log->read_at !== null,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    /**
     * Where opening the notice takes the devotee: the booking, or the first link to this site in it.
     */
    public function target(NotificationLog $log, ?Booking $booking = null): ?string
    {
        $locale = app()->getLocale();

        if ($booking !== null) {
            return route('account.bookings.show', [
                'locale' => $locale,
                'booking' => $booking->id,
            ]);
        }

        $root = rtrim((string) config('app.url'), '/');

        if (preg_match('~https?://[^\s]+~u', (string) $log->body, $match) === 1) {
            $path = (string) parse_url($match[0], PHP_URL_PATH);
            $host = (string) parse_url($match[0], PHP_URL_HOST);

            if ($path !== '' && ($host === '' || $host === parse_url($root, PHP_URL_HOST) || $host === request()->getHost())) {
                $basePath = (string) config('app.folder');

                if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath.'/'))) {
                    $path = substr($path, strlen($basePath)) ?: '/';
                }

                // Show the page in the reader's current language.
                return $basePath.preg_replace('~^/(en|te)(?=/|$)~', '/'.$locale, $path).((string) parse_url($match[0], PHP_URL_FRAGMENT) !== '' ? '#'.parse_url($match[0], PHP_URL_FRAGMENT) : '');
            }
        }

        return route('account.dashboard', ['locale' => $locale]);
    }

    /**
     * Mark notices read. Returns how many changed.
     *
     * @param  list<int>|null  $ids  Null marks every unread notice.
     */
    public function markRead(User $user, ?array $ids = null): int
    {
        return $this->query($user, true)
            ->reorder()
            ->when($ids !== null, fn (Builder $query) => $query->whereKey($ids))
            ->toBase()
            ->update(['read_at' => now()]);
    }

    /**
     * A one-line preview of the body without the greeting and links.
     */
    private function preview(string $body): string
    {
        $lines = collect(preg_split('/\R/u', $body) ?: [])
            ->map(fn (string $line) => trim($line))
            ->reject(fn (string $line) => $line === '' || preg_match('~https?://~', $line) === 1)
            ->values();

        // The first line is the greeting ("Namaste Lakshmi," / "నమస్తే ... గారు,").
        if ($lines->count() > 1 && Str::endsWith($lines->first(), [',', '،'])) {
            $lines->shift();
        }

        return Str::limit($lines->implode(' '), 160);
    }
}
