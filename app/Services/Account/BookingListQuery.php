<?php

namespace App\Services\Account;

use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Enums\ServiceDomain;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Owner-scoped booking list filters for "My bookings": status tabs, service type, search,
 * IST date range and sort. Unknown or malformed query values fall back to the defaults.
 */
class BookingListQuery
{
    /**
     * Status tabs shown on the list.
     *
     * @var list<string>
     */
    public const TABS = ['upcoming', 'action', 'past', 'all'];

    /**
     * Sort orders the devotee can pick.
     *
     * @var list<string>
     */
    public const SORTS = ['soonest', 'latest', 'recent'];

    /**
     * Bookings are shown and filtered by Indian Standard Time.
     */
    private const TIMEZONE = 'Asia/Kolkata';

    /**
     * Sanitised filters from the query string.
     *
     * @return array{tab: string, domain: string|null, q: string|null, from: string|null, to: string|null, sort: string}
     */
    public function filters(Request $request): array
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'upcoming';
        $domain = ServiceDomain::tryFrom((string) $request->query('domain'))?->value;
        $search = Str::limit(trim((string) $request->query('q')), 80, '');
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : $this->defaultSort($tab);

        return [
            'tab' => $tab,
            'domain' => $domain,
            'q' => $search === '' ? null : $search,
            'from' => $from,
            'to' => $to,
            'sort' => $sort,
        ];
    }

    /**
     * The sort used when none is chosen: soonest first while bookings are open, newest first for history.
     */
    public function defaultSort(string $tab): string
    {
        return in_array($tab, ['past', 'all'], true) ? 'recent' : 'soonest';
    }

    /**
     * Filtered, sorted query for one tab.
     *
     * @param  array{tab: string, domain: string|null, q: string|null, from: string|null, to: string|null, sort: string}  $filters
     * @return HasMany<Booking, User>
     */
    public function query(User $user, array $filters): HasMany
    {
        $query = $this->narrow($this->tab($user, $filters['tab']), $filters);

        return match ($filters['sort']) {
            // A confirmed time or, before confirmation, the preferred day: one date line for every booking.
            'latest' => $query->orderByRaw('coalesce(scheduled_start, preferred_date) is null')
                ->orderByRaw('coalesce(scheduled_start, preferred_date) desc'),
            'recent' => $query->latest('updated_at'),
            default => $query->orderByRaw('coalesce(scheduled_start, preferred_date) is null')
                ->orderByRaw('coalesce(scheduled_start, preferred_date) asc'),
        };
    }

    /**
     * Count per tab with every other filter applied, so tab badges match what each tab would show.
     *
     * @param  array{tab: string, domain: string|null, q: string|null, from: string|null, to: string|null, sort: string}  $filters
     * @return array<string, int>
     */
    public function counts(User $user, array $filters): array
    {
        return collect(self::TABS)
            ->mapWithKeys(fn (string $tab) => [$tab => $this->narrow($this->tab($user, $tab), $filters)->count()])
            ->all();
    }

    /**
     * Bookings waiting on the devotee (used for navigation badges).
     */
    public function actionCount(User $user): int
    {
        return $this->tab($user, 'action')->count();
    }

    /**
     * Base query for a status tab.
     *
     * @return HasMany<Booking, User>
     */
    public function tab(User $user, string $tab): HasMany
    {
        $terminal = collect(BookingStatus::cases())->filter->isTerminal()->map->value->all();
        $actionStatuses = [
            BookingStatus::AwaitingClarification->value, BookingStatus::OfferIssued->value,
            BookingStatus::AwaitingPayment->value, BookingStatus::PaidNeedsResolution->value,
        ];

        $query = $user->bookings()->submitted();

        return match ($tab) {
            'past' => $query->whereIn('status', $terminal),
            'action' => $query->where(fn (Builder $q) => $q
                ->whereIn('status', $actionStatuses)
                ->orWhere(fn (Builder $q) => $q
                    ->where('status', BookingStatus::RescheduleRequested)
                    ->whereHas('quotes', fn (Builder $quotes) => $quotes->where('status', QuoteStatus::Issued)))),
            'all' => $query,
            default => $query->whereNotIn('status', $terminal),
        };
    }

    /**
     * Apply service type, search and IST date range.
     *
     * @param  HasMany<Booking, User>  $query
     * @param  array{tab: string, domain: string|null, q: string|null, from: string|null, to: string|null, sort: string}  $filters
     * @return HasMany<Booking, User>
     */
    private function narrow(HasMany $query, array $filters): HasMany
    {
        return $query
            ->when($filters['domain'], fn (Builder $q, string $domain) => $q->where('domain', $domain))
            ->when($filters['q'], function (Builder $q, string $search): void {
                $like = '%'.str_replace(['%', '_'], '', $search).'%';

                $q->where(fn (Builder $match) => $match
                    ->where('reference', 'like', $like)
                    ->orWhereHas('service', fn (Builder $service) => $service->where('title', 'like', $like)));
            })
            ->when($filters['from'] || $filters['to'], function (Builder $q) use ($filters): void {
                $from = $filters['from'] ? CarbonImmutable::parse($filters['from'], self::TIMEZONE)->startOfDay() : null;
                $to = $filters['to'] ? CarbonImmutable::parse($filters['to'], self::TIMEZONE)->endOfDay() : null;

                $q->where(fn (Builder $range) => $range
                    ->where(fn (Builder $scheduled) => $scheduled
                        ->whereNotNull('scheduled_start')
                        ->when($from, fn (Builder $b) => $b->where('scheduled_start', '>=', $from->utc()))
                        ->when($to, fn (Builder $b) => $b->where('scheduled_start', '<=', $to->utc())))
                    ->orWhere(fn (Builder $preferred) => $preferred
                        ->whereNull('scheduled_start')
                        ->whereNotNull('preferred_date')
                        ->when($from, fn (Builder $b) => $b->whereDate('preferred_date', '>=', $from->toDateString()))
                        ->when($to, fn (Builder $b) => $b->whereDate('preferred_date', '<=', $to->toDateString()))));
            });
    }

    /**
     * A strict YYYY-MM-DD date or null.
     */
    private function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) && $year >= 2000 && $year <= 2100 ? $value : null;
    }
}
