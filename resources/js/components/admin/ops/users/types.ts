import type { BookingRow } from '@/types/admin';

export type UserRow = {
    id: number;
    name: string;
    email: string;
    is_staff: boolean;
    status: string;
    bookings_count: number | null;
    cases_count: number | null;
    created_at: string | null;
    last_login_at: string | null;
};

export type AccountDetail = UserRow & {
    phone: string | null;
    locale: string;
    city: string | null;
    marketing_opt_in: boolean;
    service_notices: boolean;
    terms_accepted_at: string | null;
    two_factor_enabled: boolean;
    roles: { role: string; label: string; expires_at: string | null }[];
    sessions_count: number;
};

export type PrivacyRow = {
    id: string;
    reference: string;
    type: 'export' | 'deletion' | 'consent_withdrawal';
    type_label: string;
    status: 'requested' | 'verifying' | 'processing' | 'completed' | 'rejected';
    status_label: string;
    user_id: number | null;
    user_name: string | null;
    user_email: string | null;
    scope_note: string | null;
    notes: string | null;
    handler: string | null;
    retained_categories: string[];
    verified_at: string | null;
    completed_at: string | null;
    export_ready: boolean;
    export_expires_at: string | null;
    created_at: string | null;
};

export type UserCaseRow = {
    id: string;
    reference: string;
    subject: string;
    category_label: string;
    status: string;
    status_label: string;
    priority: string;
    assignee: string | null;
    updated_at: string | null;
};

export type ConsentRow = {
    id: number;
    purpose: string;
    granted: boolean;
    policy_version_id: number | null;
    created_at: string | null;
};

export type UserBookings = BookingRow[];

export const privacyTone: Record<string, string> = {
    requested: 'info',
    verifying: 'action',
    processing: 'action',
    completed: 'success',
    rejected: 'muted',
};

export const accountTone: Record<string, string> = {
    active: 'success',
    suspended: 'danger',
    deleted: 'muted',
};
