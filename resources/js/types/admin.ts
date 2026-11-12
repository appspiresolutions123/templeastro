/**
 * Shared shapes for the admin operations console. Area-specific shapes live in
 * resources/js/components/admin/ops/<area>/types.ts.
 */

export type Option<T extends string | number = string> = {
    value: T;
    label: string;
    disabled?: boolean;
};

export type StaffOption = { id: number; name: string };

/** Projection from App\Http\Controllers\Admin\Operations\Concerns\PresentsBookings::bookingRow(). */
export type BookingRow = {
    id: string;
    reference: string;
    status: string;
    status_label: string;
    tone: string;
    domain: 'pooja' | 'astrology' | 'vastu';
    domain_label: string;
    service: string | null;
    city: string | null;
    mode: string | null;
    customer: string | null;
    customer_email: string | null;
    provider: string | null;
    provider_assigned: boolean;
    operator: string | null;
    operator_id: number | null;
    preferred_date: string | null;
    preferred_window: string | null;
    scheduled_start: string | null;
    timezone: string;
    submitted_at: string | null;
    updated_at: string | null;
    due_at: string | null;
    is_overdue: boolean;
    version: number;
};
