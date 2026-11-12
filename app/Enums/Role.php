<?php

namespace App\Enums;

enum Role: string
{
    case SupportAgent = 'support_agent';
    case BookingOperator = 'booking_operator';
    case ContentEditor = 'content_editor';
    case ContentReviewer = 'content_reviewer';
    case TempleContributor = 'temple_contributor';
    case FestivalContributor = 'festival_contributor';
    case PanchangamContributor = 'panchangam_contributor';
    case LibraryContributor = 'library_contributor';
    case FinanceApprover = 'finance_approver';
    case Admin = 'admin';
    case SuperAdmin = 'super_admin';

    /**
     * Human readable role label.
     */
    public function label(): string
    {
        return match ($this) {
            self::SupportAgent => 'Support agent',
            self::BookingOperator => 'Booking operator',
            self::ContentEditor => 'Content editor',
            self::ContentReviewer => 'Content reviewer',
            self::TempleContributor => 'Temple contributor',
            self::FestivalContributor => 'Festival contributor',
            self::PanchangamContributor => 'Panchangam contributor',
            self::LibraryContributor => 'Library contributor',
            self::FinanceApprover => 'Finance approver',
            self::Admin => 'Admin',
            self::SuperAdmin => 'Super admin',
        };
    }

    /**
     * Short description of the role's scope.
     */
    public function description(): string
    {
        return match ($this) {
            self::SupportAgent => 'Masked booking lookup, customer cases, cancellation and reschedule requests.',
            self::BookingOperator => 'Assign providers, maintain availability, issue offers and coordinate fulfilment.',
            self::ContentEditor => 'Draft and translate temple, festival, Panchangam and library content.',
            self::ContentReviewer => 'Review provenance and accuracy, then publish or return content.',
            self::TempleContributor => 'Draft temple listings and corrections only; a reviewer publishes them.',
            self::FestivalContributor => 'Draft festivals and their dates only; a reviewer publishes them.',
            self::PanchangamContributor => 'Enter or import daily Panchangam records only; a reviewer publishes them.',
            self::LibraryContributor => 'Draft Dharma library articles and verses only; a reviewer publishes them.',
            self::FinanceApprover => 'Inspect the payment ledger, approve refunds and reconcile.',
            self::Admin => 'Catalog configuration, provider onboarding, policies, audit and role requests.',
            self::SuperAdmin => 'Emergency access recovery and approval of high-privilege grants.',
        };
    }

    /**
     * Whether granting this role needs a second authorized approver: roles that see
     * sensitive intake, publish content, approve money or administer access.
     */
    public function requiresSecondApproval(): bool
    {
        return in_array($this, [self::BookingOperator, self::ContentReviewer, self::FinanceApprover, self::Admin, self::SuperAdmin], true);
    }

    /**
     * Roles whose holders can only be changed by a super admin.
     */
    public function isHighPrivilege(): bool
    {
        return in_array($this, [self::Admin, self::SuperAdmin], true);
    }

    /**
     * Permissions carried by this role.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SupportAgent => [
                Permission::ViewAdmin, Permission::ViewBookings, Permission::ManageSupport,
                Permission::ViewUsers, Permission::RequestRefunds, Permission::ModerateReviews, Permission::ViewMessages,
            ],
            self::BookingOperator => [
                Permission::ViewAdmin, Permission::ViewBookings, Permission::ManageBookings,
                Permission::ViewSensitiveIntake, Permission::ManageProviders, Permission::ManageAvailability,
                Permission::ManageSupport, Permission::RequestRefunds, Permission::ManageTrips, Permission::ViewReports,
            ],
            self::ContentEditor => [
                Permission::ViewAdmin, Permission::EditContent, Permission::ManageMedia, Permission::ManageImports,
            ],
            self::ContentReviewer => [
                Permission::ViewAdmin, Permission::EditContent, Permission::ReviewContent, Permission::ManageMedia,
                Permission::ManageImports, Permission::ModerateReviews,
            ],
            self::TempleContributor => [Permission::ViewAdmin, Permission::EditTemples, Permission::ManageMedia],
            self::FestivalContributor => [Permission::ViewAdmin, Permission::EditFestivals, Permission::ManageMedia],
            self::PanchangamContributor => [Permission::ViewAdmin, Permission::EditPanchangam, Permission::ManageImports],
            self::LibraryContributor => [Permission::ViewAdmin, Permission::EditLibrary, Permission::ManageMedia],
            self::FinanceApprover => [
                Permission::ViewAdmin, Permission::ViewBookings, Permission::ViewPayments, Permission::ApproveRefunds,
                Permission::ViewReports,
            ],
            self::Admin => [
                Permission::ViewAdmin, Permission::ViewBookings, Permission::ManageBookings, Permission::ManageProviders,
                Permission::ApproveProviders, Permission::ManageAvailability, Permission::ManageServices,
                Permission::ViewPayments, Permission::RequestRefunds, Permission::ManageSupport, Permission::ViewUsers,
                Permission::ProcessPrivacy, Permission::ViewContactDetails, Permission::ManageAccess, Permission::ViewAudit, Permission::ManageSettings,
                Permission::EditContent, Permission::ManageMedia, Permission::ManagePartners, Permission::ReviewPartnerSubmissions,
                Permission::ModerateReviews, Permission::ManagePilgrimages, Permission::ManageTrips, Permission::ViewMessages,
                Permission::ViewReports,
            ],
            self::SuperAdmin => Permission::cases(),
        };
    }
}
