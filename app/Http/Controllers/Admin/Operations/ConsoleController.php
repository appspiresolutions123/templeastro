<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\ContentStatus;
use App\Enums\Permission;
use App\Enums\PrivacyRequestStatus;
use App\Enums\RefundStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ContentVersion;
use App\Models\PartnerSubmission;
use App\Models\PrivacyRequest;
use App\Models\Provider;
use App\Models\Refund;
use App\Models\Review;
use App\Models\Service;
use App\Models\SupportCase;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Console chrome data: actionable sidebar counts and the quick search (Ctrl/⌘ K).
 * Every count and result group is gated by the viewer's own permissions.
 */
class ConsoleController extends Controller
{
    /**
     * Results returned per group in the quick search.
     */
    private const SEARCH_LIMIT = 5;

    /**
     * Actionable queue sizes for the sidebar (only non-zero counts the viewer may see).
     */
    public function counts(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $counts = array_filter([
            'bookings' => $user->hasPermission(Permission::ViewBookings)
                ? Booking::query()->whereIn('status', [BookingStatus::Submitted, BookingStatus::UnderReview])->count()
                : null,
            'refunds' => $user->hasPermission(Permission::ApproveRefunds)
                ? Refund::query()->where('status', RefundStatus::Requested)->count()
                : null,
            'support' => $user->hasPermission(Permission::ManageSupport)
                ? SupportCase::query()->where('status', CaseStatus::Open)->count()
                : null,
            'partner_changes' => $user->hasPermission(Permission::ReviewPartnerSubmissions)
                ? PartnerSubmission::query()->pending()->count()
                : null,
            'review_queue' => $user->hasPermission(Permission::ReviewContent)
                ? ContentVersion::query()->where('status', ContentStatus::InReview)->count()
                : null,
            'review_moderation' => $user->hasPermission(Permission::ModerateReviews)
                ? Review::query()->where('status', ReviewStatus::Pending)->count()
                : null,
            'privacy' => $user->hasPermission(Permission::ProcessPrivacy)
                ? PrivacyRequest::query()->whereIn('status', [PrivacyRequestStatus::Requested, PrivacyRequestStatus::Verifying])->count()
                : null,
        ], fn (?int $count): bool => $count !== null && $count > 0);

        return response()->json(['counts' => (object) $counts])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Look up records by reference, exact email or name. Never fuzzy-matches people:
     * accounts are only found by their exact email address, and contact data stays masked.
     */
    public function search(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $term = Str::limit(trim((string) $request->query('q', '')), 80, '');

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $upper = Str::upper($term);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $isEmail = str_contains($term, '@');
        $canSeeContact = $user->hasPermission(Permission::ViewSensitiveIntake) || $user->hasPermission(Permission::ViewContactDetails);
        $results = [];

        if ($user->hasPermission(Permission::ViewBookings)) {
            $bookings = Booking::query()->submitted()->with(['service:id,title', 'user:id,name,email'])
                ->when($isEmail,
                    fn ($q) => $q->whereHas('user', fn ($u) => $u->whereRaw('lower(email) = ?', [mb_strtolower($term)])),
                    fn ($q) => $q->where('reference', 'like', '%'.$upper.'%'))
                ->latest('updated_at')->limit(self::SEARCH_LIMIT)->get();

            foreach ($bookings as $booking) {
                $results[] = $this->result('Bookings', $booking->reference, trim(($booking->service?->title ?? '').' · '.$booking->status->label(), ' ·'), "/admin/bookings/{$booking->id}");
            }
        }

        if ($user->hasPermission(Permission::ManageSupport) && ! $isEmail) {
            foreach (SupportCase::query()->where('reference', 'like', '%'.$upper.'%')->latest()->limit(self::SEARCH_LIMIT)->get() as $case) {
                $results[] = $this->result('Support cases', $case->reference, (string) $case->subject, "/admin/support/{$case->id}");
            }
        }

        if ($user->hasPermission(Permission::ViewPayments) && ! $isEmail) {
            foreach (Refund::query()->with('booking:id,reference')->where('reference', 'like', '%'.$upper.'%')->latest()->limit(self::SEARCH_LIMIT)->get() as $refund) {
                $results[] = $this->result('Refunds', $refund->reference, trim('Booking '.($refund->booking?->reference ?? '—').' · '.$refund->status->label()), "/admin/refunds/{$refund->id}");
            }
        }

        if ($user->hasPermission(Permission::ViewUsers) && $isEmail) {
            $account = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($term)])->first();

            if ($account) {
                $results[] = $this->result('Accounts', $account->name, $canSeeContact ? $account->email : $account->maskedEmail(), "/admin/users/{$account->id}");
            }
        }

        if ($user->hasPermission(Permission::ManageProviders) && ! $isEmail) {
            foreach (Provider::query()->where('name', 'like', $like)->orderBy('name')->limit(self::SEARCH_LIMIT)->get(['id', 'name', 'type']) as $provider) {
                $results[] = $this->result('Providers', $provider->name, $provider->type?->label() ?? 'Provider', "/admin/providers/{$provider->id}");
            }
        }

        if ($user->hasPermission(Permission::ManageServices) && ! $isEmail) {
            foreach (Service::query()->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('slug', 'like', $like))->orderBy('title')->limit(self::SEARCH_LIMIT)->get(['id', 'title', 'domain']) as $service) {
                $results[] = $this->result('Services', (string) $service->title, $service->domain->label(), "/admin/services/{$service->id}");
            }
        }

        return response()->json(['results' => $results])->header('Cache-Control', 'private, no-store');
    }

    /**
     * One quick-search result.
     *
     * @return array{group: string, title: string, subtitle: string, href: string}
     */
    private function result(string $group, string $title, string $subtitle, string $href): array
    {
        return ['group' => $group, 'title' => $title, 'subtitle' => $subtitle, 'href' => $href];
    }
}
