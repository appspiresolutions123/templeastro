<?php

namespace App\Enums;

enum Permission: string
{
    case ViewAdmin = 'admin.view';
    case ViewBookings = 'bookings.view';
    case ManageBookings = 'bookings.manage';
    case ViewSensitiveIntake = 'bookings.sensitive';
    case ManageProviders = 'providers.manage';
    case ApproveProviders = 'providers.approve';
    case ManageAvailability = 'availability.manage';
    case ManageServices = 'services.manage';
    case EditContent = 'content.edit';
    case EditTemples = 'content.temples';
    case EditFestivals = 'content.festivals';
    case EditPanchangam = 'content.panchangam';
    case EditLibrary = 'content.library';
    case ReviewContent = 'content.review';
    case ManageMedia = 'media.manage';
    case ManageImports = 'imports.manage';
    case ViewPayments = 'payments.view';
    case RequestRefunds = 'refunds.request';
    case ApproveRefunds = 'refunds.approve';
    case ManageSupport = 'support.manage';
    case ViewUsers = 'users.view';
    case ViewContactDetails = 'users.contact';
    case ProcessPrivacy = 'privacy.process';
    case ManageAccess = 'access.manage';
    case ManagePartners = 'partners.manage';
    case ReviewPartnerSubmissions = 'partners.review';
    case ViewAudit = 'audit.view';
    case ManageSettings = 'settings.manage';
    case ModerateReviews = 'reviews.moderate';
    case ManagePilgrimages = 'pilgrimage.manage';
    case ManageTrips = 'pilgrimage.trips';
    case ViewMessages = 'messages.view';
    case ViewReports = 'reports.view';
}
