import type { BookingRow, Option } from '@/types/admin';
import type {
    AttachmentSummary,
    PaymentSummary,
    QuoteSummary,
    RefundSummary,
    TimelineEvent,
} from '@/types/domain';

export type QueueFilters = {
    domain: string;
    city: string;
    group: string;
    status: string;
    due: string;
    assignee: string;
    sort: string;
    date_from: string;
    date_to: string;
    q: string;
};

export type QuickViewCounts = {
    mine: number;
    unassigned: number;
    due48: number;
    exceptions: number;
    payment: number;
};

export type ProviderBrief = {
    id: number;
    name: string;
    type_label: string;
    city: string | null;
    bookable: boolean;
    verification: string;
};

export type BookingDetail = BookingRow & {
    service_id: number;
    service_slug: string | null;
    pricing_type: 'fixed' | 'quote' | null;
    service_price: string | null;
    service_price_minor: number | null;
    duration_minutes: number | null;
    delivery_modes: string[];
    mode_label: string | null;
    postcode: string | null;
    language: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    customer_id: number;
    scheduled_end: string | null;
    confirmed_at: string | null;
    completed_at: string | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    cancelled_by: string | null;
    exception_reason: string | null;
    clarification_request: string | null;
    meeting_url: string | null;
    meeting_set: boolean;
    meeting_instructions: string | null;
    policy: { id: number; title: string; version: number } | null;
    participant_consent_at: string | null;
    refundable_balance_minor: number;
    refundable_balance: string;
    requested_provider: ProviderBrief | null;
    assigned_provider: ProviderBrief | null;
    slot_id: number | null;
    provider_acceptance: {
        at: string;
        recorded_by: string | null;
        provider_id: number | null;
        provider: string | null;
        channel: string | null;
    } | null;
    provider_acknowledged_at: string | null;
    completion_evidence: {
        method: string;
        method_label: string;
        note: string | null;
        recorded_by: string | null;
        recorded_at: string | null;
    } | null;
};

export type IntakeRow = {
    key: string;
    label: string;
    value: string | null;
    masked: boolean;
};

export type AdminAttachment = AttachmentSummary & { url: string | null };

export type AdminQuote = QuoteSummary & {
    issued_by: string | null;
    accepted_at: string | null;
    created_at: string | null;
    is_accepted_quote: boolean;
};

export type AdminRefund = RefundSummary & {
    requested_by: string | null;
    approved_by: string | null;
};

export type LinkedCase = {
    id: string;
    reference: string;
    subject: string;
    category: string;
    status: string;
    status_label: string;
    priority: string;
    assignee: string | null;
    due_at: string | null;
    created_at: string | null;
};

export type NotificationEntry = {
    id: number;
    template: string;
    template_version: number;
    channel: string;
    destination: string;
    status: string;
    attempts: number;
    last_error: string | null;
    sent_at: string | null;
    created_at: string | null;
};

export type SlotOption = {
    id: number;
    starts_at: string;
    ends_at: string;
    timezone: string;
    mode: string | null;
    capacity: number;
    used: number;
    blocked: boolean;
    available: boolean;
};

export type OfferProvider = {
    id: number;
    name: string;
    type_label: string;
    city: string | null;
    languages: string[];
    delivery_modes: string[];
    timezone: string;
    price_minor: number | null;
    requested: boolean;
    /** Based in or serving the booking's city. */
    serves_city: boolean;
    slots: SlotOption[];
};

export type OfferOptions = {
    service_price_minor: number | null;
    fee_defaults: {
        platform_fee_minor: number;
        materials_minor: number;
        tax_percent: number;
    };
    providers: OfferProvider[];
};

export type BookingActions = {
    assign: boolean;
    start_review: boolean;
    clarify: boolean;
    offer: boolean;
    reject: boolean;
    meeting: boolean;
    provider_acceptance: boolean;
    provider_acknowledgement: boolean;
    start: boolean;
    complete: boolean;
    no_show: boolean;
    provider_cancel: boolean;
    reschedule: boolean;
    resolve: boolean;
    refund: boolean;
    note: boolean;
    resend: boolean;
};

/** The pilgrimage trip a pooja belongs to, or the pooja a trip includes. */
export type LinkedTrip = {
    role: 'trip' | 'pooja';
    id: string;
    reference: string;
    status_label: string;
    tone: string;
    package: string | null;
    temple: string | null;
    departure: string | null;
    group: string;
    href: string;
};

export type BookingShowProps = {
    booking: BookingDetail;
    sensitive: boolean;
    canReveal: boolean;
    reveal: { purpose: string; label: string; expires_at: string } | null;
    accessPurposes: Option[];
    evidenceMethods: Option[];
    confirmationChannels: Option[];
    answers: IntakeRow[];
    intake: IntakeRow[];
    participants: IntakeRow[][];
    address: string | null;
    addressOnFile: boolean;
    attachments: AdminAttachment[];
    timeline: TimelineEvent[];
    quotes: AdminQuote[];
    payments: PaymentSummary[];
    refunds: AdminRefund[];
    cases: LinkedCase[];
    notifications: NotificationEntry[];
    actions: BookingActions;
    offerOptions: OfferOptions | null;
    operators: Option<number>[];
    refundReasons: Option[];
    notificationTemplates: Option[];
    linkedTrip: LinkedTrip | null;
    links: {
        payments: boolean;
        refunds: boolean;
        support: boolean;
        users: boolean;
    };
    conflict: boolean;
};
