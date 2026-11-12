import type { BookingRow } from '@/types/admin';

export type BookingQueue = { count: number; rows: BookingRow[] };

export type DashboardBookings = {
    new: BookingQueue & { overdue: number; unassigned: number };
    offers_expiring: BookingQueue;
    upcoming: BookingQueue;
    exceptions: BookingQueue & { paid_needs_resolution: number };
    awaiting_payment: number;
    awaiting_clarification: number;
    trend: { date: string; count: number }[];
};

export type DashboardRefunds = {
    count: number;
    total: string;
    failed: number;
    rows: {
        id: string;
        reference: string;
        amount: string;
        reason: string;
        booking_id: string;
        booking_reference: string | null;
        requested_by: string;
        created_at: string | null;
    }[];
};

export type DashboardCases = {
    count: number;
    rows: {
        id: string;
        reference: string;
        subject: string;
        category: string;
        status: string;
        status_label: string;
        assignee: string | null;
        booking_reference: string | null;
        due_at: string | null;
        is_overdue: boolean;
    }[];
};

export type DashboardNotifications = {
    count: number;
    rows: {
        id: number;
        template: string;
        destination: string;
        attempts: number;
        last_error: string | null;
        booking_id: string | null;
        booking_reference: string | null;
        created_at: string | null;
    }[];
};

export type DashboardPanchangam = {
    total: number;
    cities: {
        id: number;
        name: string;
        missing: number;
        first_missing: string | null;
    }[];
};

export type DashboardProviders = {
    count: number;
    rows: {
        id: number;
        name: string;
        type_label: string;
        is_published: boolean;
        expires_at: string | null;
        expired: boolean;
    }[];
};

export type DashboardEditorialRow = {
    id: number;
    type: string | null;
    type_label: string;
    title: string;
    status: string;
    status_label: string;
    review_note: string | null;
    scheduled_for: string | null;
    updated_at: string | null;
    edit_type: string | null;
    edit_id: number | null;
};

export type DashboardEditorial = {
    mine: {
        drafts: number;
        returned: number;
        scheduled: number;
        rows: DashboardEditorialRow[];
    } | null;
    review: {
        count: number;
        oldest_submitted_at: string | null;
        oldest_hours: number | null;
    } | null;
    stale_temples: number;
};

/** Partner proposals waiting for an admin (DashboardController::partnerChanges()). */
export type DashboardPartnerChanges = {
    count: number;
    oldest_submitted_at: string | null;
    oldest_hours: number | null;
};
