import type {
    AttachmentSummary,
    BookingStatusValue,
    DeliveryMode,
    PaymentSummary,
    ProviderCard,
    QuoteSummary,
    RefundSummary,
    ServiceDomain,
    TimelineEvent,
    Tone,
} from '@/types/domain';

/** Shapes produced by the account and identity controllers. */

export type NextAction = {
    kind: 'checkout' | 'clarification' | 'resolution' | 'reschedule';
    label: string;
};

export type AccountBookingItem = {
    id: string;
    reference: string;
    status: BookingStatusValue;
    status_label: string;
    tone: Tone;
    needs_action: boolean;
    is_terminal: boolean;
    domain: ServiceDomain;
    domain_label: string;
    service: {
        id: number | null;
        title: string;
        slug: string | null;
        domain: ServiceDomain;
    };
    mode: DeliveryMode | null;
    mode_label: string | null;
    timezone: string;
    scheduled_start: string | null;
    scheduled_end: string | null;
    preferred_date: string | null;
    preferred_window: string | null;
    provider_name: string | null;
    next_action: NextAction | null;
    /** Completed booking that can be booked again in one tap. */
    can_rebook?: boolean;
    updated_at: string | null;
};

export type DetailRow = { key: string; label: string; value: string };

export type AccountBookingDetail = AccountBookingItem & {
    version: number;
    language: string | null;
    city: string | null;
    postcode: string | null;
    address: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    intake: DetailRow[];
    participants: DetailRow[][];
    clarification_request: string | null;
    cancellation_reason: string | null;
    cancelled_by: string | null;
    cancelled_at: string | null;
    exception_reason: string | null;
    submitted_at: string | null;
    confirmed_at: string | null;
    completed_at: string | null;
};

export type PolicyTier = {
    hours_before: number;
    refund_percent: number;
    label?: string;
};

export type PolicySnapshot = {
    title: string;
    version: number;
    slug: string;
    tiers: PolicyTier[];
};

export type MeetingAccess = {
    state: 'not_yet' | 'open' | 'ended';
    opens_at: string;
    ends_at: string;
    lead_minutes: number;
    url: string | null;
    instructions: string | null;
    missing: boolean;
};

export type AccountFile = AttachmentSummary & { download_url: string | null };

export type BookingActions = {
    can_reschedule: boolean;
    can_cancel: boolean;
    cancel_mode: 'withdraw' | 'cancel' | 'none';
    has_receipt: boolean;
    can_pay: boolean;
    /** Completed, cancelled or withdrawn booking of a service still taking requests. */
    can_rebook: boolean;
};

/** One entry in the account notification centre. */
export type AccountNotice = {
    id: number;
    kind: string;
    title: string;
    subject: string | null;
    preview: string;
    tone: 'success' | 'action' | 'danger' | 'warning' | 'info';
    booking: { id: string; reference: string; service: string | null } | null;
    href: string | null;
    read: boolean;
    created_at: string | null;
};

/** A device signed in to the account (Sign-in and security). */
export type AccountSession = {
    id: string;
    device: string;
    ip: string | null;
    last_active: string;
    current: boolean;
};

export type BookingDetailProps = {
    booking: AccountBookingDetail;
    service: {
        id: number | null;
        title: string | null;
        slug: string | null;
        domain: ServiceDomain;
        duration_minutes: number | null;
        preparation: string[];
        materials: string[];
        deliverables: string[];
    };
    policy: PolicySnapshot | null;
    provider: ProviderCard | null;
    requestedProvider: ProviderCard | null;
    timeline: TimelineEvent[];
    offer: QuoteSummary | null;
    rescheduleProposal: QuoteSummary | null;
    acceptedQuote: QuoteSummary | null;
    meeting: MeetingAccess | null;
    attachments: AccountFile[];
    deliverables: AccountFile[];
    payments: PaymentSummary[];
    refunds: RefundSummary[];
    actions: BookingActions;
    support: { email: string; hours: string; urgent_phone: string | null };
};

export type CancellationEstimate = {
    eligible: boolean;
    mode: 'withdraw' | 'cancel' | 'none';
    refund_minor: number;
    refund: string;
    percent: number;
    hours_before: number | null;
    reason: string;
    captured_minor: number;
    /** Already refunded or being refunded; the estimate covers only the rest. */
    already_refunded_minor?: number;
};

export type Option = { value: string; label: string };

export type CaseStatusValue =
    | 'open'
    | 'in_progress'
    | 'awaiting_user'
    | 'resolved'
    | 'closed';

export type SupportCaseSummary = {
    id: string;
    reference: string;
    subject: string;
    category: string;
    category_label: string;
    status: CaseStatusValue;
    status_label: string;
    booking_reference: string | null;
    created_at: string | null;
    updated_at: string | null;
};

export type CaseMessageItem = {
    id: number;
    mine: boolean;
    author: string;
    body: string;
    created_at: string | null;
};

export type SavedParticipant = {
    id: number;
    display_name: string;
    relation: string | null;
    birth_date: string | null;
    birth_time: string | null;
    birth_time_certainty: 'known' | 'approximate' | 'unknown';
    birth_place: string | null;
    gotra: string | null;
    nakshatra?: string | null;
    rashi?: string | null;
    permission_confirmed_at: string | null;
    updated_at: string | null;
};

export type PrivacyRequestItem = {
    id: string;
    reference: string;
    type: 'export' | 'deletion' | 'consent_withdrawal';
    status: 'requested' | 'verifying' | 'processing' | 'completed' | 'rejected';
    scope_note: string | null;
    retained_categories: string[];
    created_at: string | null;
    completed_at: string | null;
    export_expires_at: string | null;
    download_url: string | null;
};
