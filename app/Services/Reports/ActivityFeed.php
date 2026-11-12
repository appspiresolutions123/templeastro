<?php

namespace App\Services\Reports;

use App\Enums\Permission;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Recent audited events for the dashboard, limited to the areas the viewer works in. Sign-ins
 * and sensitive data reveals are left out (they stay in the audit log for audit.view holders).
 */
class ActivityFeed
{
    /**
     * Action prefix → permissions that unlock it (any one is enough).
     *
     * @var array<string, list<Permission>>
     */
    private const AREAS = [
        'booking.' => [Permission::ViewBookings],
        'bookings.' => [Permission::ManageBookings],
        'refund.' => [Permission::ViewPayments, Permission::ApproveRefunds, Permission::RequestRefunds],
        'refunds.' => [Permission::ViewPayments],
        'payment.' => [Permission::ViewPayments],
        'payments.' => [Permission::ViewPayments],
        'case.' => [Permission::ManageSupport],
        'support_cases.' => [Permission::ManageSupport],
        'correction.' => [Permission::ManageSupport],
        'provider.' => [Permission::ManageProviders],
        'providers.' => [Permission::ManageProviders],
        'availability.' => [Permission::ManageAvailability],
        'service.' => [Permission::ManageServices],
        'services.' => [Permission::ManageServices],
        'service_category.' => [Permission::ManageServices],
        'partner.submission' => [Permission::ReviewPartnerSubmissions],
        'partner.submitted' => [Permission::ReviewPartnerSubmissions],
        'partner.login' => [Permission::ManagePartners],
        'partner.portal' => [Permission::ManagePartners],
        'partner.password_regenerated' => [Permission::ManagePartners],
        'content.' => [Permission::EditContent, Permission::ReviewContent],
        'occurrence.' => [Permission::EditContent, Permission::ReviewContent, Permission::EditFestivals],
        'homepage.' => [Permission::EditContent],
        'panchangam.' => [Permission::EditContent, Permission::ReviewContent, Permission::EditPanchangam],
        'import.' => [Permission::ManageImports],
        'media.' => [Permission::ManageMedia],
        'library_category.' => [Permission::ReviewContent],
        'review.' => [Permission::ModerateReviews],
        'reviews.' => [Permission::ModerateReviews],
        'pilgrimage.' => [Permission::ManagePilgrimages, Permission::ManageTrips],
        'notification.resent' => [Permission::ViewMessages],
        'notification.retried' => [Permission::ViewMessages],
        'access.' => [Permission::ManageAccess],
        'user.suspended' => [Permission::ManageAccess],
        'user.reactivated' => [Permission::ManageAccess],
        'user.sessions_revoked' => [Permission::ManageAccess],
        'privacy.' => [Permission::ProcessPrivacy],
        'settings.' => [Permission::ManageSettings],
        'template.' => [Permission::ManageSettings],
        'location.' => [Permission::ManageSettings],
        'audit.' => [Permission::ViewAudit],
        'users.' => [Permission::ViewAudit],
        'reports.' => [Permission::ViewAudit],
    ];

    /**
     * Never shown in the feed.
     *
     * @var list<string>
     */
    private const EXCLUDED = [
        'staff.signed_in', 'partner.signed_in', 'user.viewed', 'booking.intake_viewed', 'attachment.downloaded',
        'notification.viewed', 'partner.booking_viewed', 'partner.trip_viewed', 'content.draft_saved', 'panchangam.draft_saved',
    ];

    /**
     * Latest events the viewer may see.
     *
     * @return list<array{id: int, action: string, summary: string, actor: string, subject: string|null, href: string|null, reason: string|null, created_at: string|null}>
     */
    public function recent(User $viewer, int $limit = 12): array
    {
        $prefixes = collect(self::AREAS)
            ->filter(fn (array $permissions) => collect($permissions)->contains(fn (Permission $p) => $viewer->hasPermission($p)))
            ->keys()
            ->all();

        if ($prefixes === []) {
            return [];
        }

        return AuditEvent::query()
            ->whereNotIn('action', self::EXCLUDED)
            ->where(function (Builder $query) use ($prefixes): void {
                foreach ($prefixes as $prefix) {
                    $query->orWhere('action', 'like', $prefix.'%');
                }
            })
            ->with('actor:id,name,is_staff')
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'summary' => $this->summary($event->action),
                'actor' => $event->actor ? ($event->actor->is_staff ? $event->actor->name : 'Partner '.$event->actor->name) : 'System',
                'subject' => $event->subject_label,
                'href' => $this->href($event, $viewer),
                'reason' => $event->reason ? Str::limit($event->reason, 120) : null,
                'created_at' => $event->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * "booking.offer_issued" → "Offer issued (booking)".
     */
    private function summary(string $action): string
    {
        [$area, $verb] = array_pad(explode('.', $action, 2), 2, '');
        $verb = Str::of($verb !== '' ? $verb : $area)->replace('_', ' ')->ucfirst()->toString();
        $area = Str::of($area)->replace('_', ' ')->toString();

        return $verb.' · '.$area;
    }

    /**
     * Console link for the event's subject when the viewer may open it.
     */
    private function href(AuditEvent $event, User $viewer): ?string
    {
        if ($event->subject_id === null) {
            return null;
        }

        return match ($event->subject_type) {
            'Booking' => $viewer->hasPermission(Permission::ViewBookings) ? '/admin/bookings/'.$event->subject_id : null,
            'Refund' => $viewer->hasPermission(Permission::ViewPayments) || $viewer->hasPermission(Permission::RequestRefunds) ? '/admin/refunds/'.$event->subject_id : null,
            'SupportCase' => $viewer->hasPermission(Permission::ManageSupport) ? '/admin/support/'.$event->subject_id : null,
            'Provider' => $viewer->hasPermission(Permission::ManageProviders) ? '/admin/providers/'.$event->subject_id : null,
            'Service' => $viewer->hasPermission(Permission::ManageServices) ? '/admin/services/'.$event->subject_id : null,
            'PartnerSubmission' => $viewer->hasPermission(Permission::ReviewPartnerSubmissions) ? '/admin/partner-changes/'.$event->subject_id : null,
            'PaymentAttempt' => $viewer->hasPermission(Permission::ViewPayments) ? '/admin/payments/'.$event->subject_id : null,
            'PilgrimagePackage' => $viewer->hasPermission(Permission::ManagePilgrimages) ? '/admin/pilgrimages/'.$event->subject_id : null,
            'DataImport' => $viewer->hasPermission(Permission::ManageImports) ? '/admin/imports/'.$event->subject_id : null,
            'ContentVersion' => $viewer->hasPermission(Permission::ReviewContent) ? '/admin/reviews/'.$event->subject_id : null,
            default => null,
        };
    }
}
