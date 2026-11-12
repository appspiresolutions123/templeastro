/**
 * Shapes returned by the model projections (toCard / toSummary / toDetail).
 */

export type Tone =
    | 'success'
    | 'action'
    | 'info'
    | 'danger'
    | 'muted'
    | 'warning';

export type ServiceDomain = 'pooja' | 'astrology' | 'vastu';

export type DeliveryMode = 'home' | 'online' | 'on_site' | 'phone';

export type CitySummary = {
    id: number;
    name: string;
    slug: string;
    state: string;
    state_slug: string;
    timezone: string;
    is_service_zone: boolean;
    is_panchangam_supported: boolean;
};

export type LocaleOption = {
    code: string;
    label: string;
    native: string;
};

export type CategorySummary = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    icon: string | null;
};

export type ServiceCard = {
    id: number;
    domain: ServiceDomain;
    title: string;
    slug: string;
    summary: string | null;
    category: CategorySummary | null;
    delivery_modes: DeliveryMode[];
    languages: string[];
    duration_minutes: number;
    pricing_type: 'fixed' | 'quote';
    price_minor: number | null;
    price_label: string;
    assignment_model: 'named' | 'assigned';
    accent: string | null;
    image_url: string | null;
    is_featured: boolean;
    status: string;
};

export type ProviderCard = {
    id: number;
    type: 'priest' | 'astrologer' | 'vastu_expert' | 'tour_operator';
    type_label: string;
    name: string;
    slug: string;
    headline: string | null;
    languages: string[];
    specializations: string[];
    traditions: string[];
    experience_years: number | null;
    city: string | null;
    delivery_modes: DeliveryMode[];
    photo_url: string | null;
    accent: string | null;
    initials: string;
    verified: boolean;
    verification_scope: string | null;
    verified_at: string | null;
};

export type TempleCard = {
    id: number;
    name: string;
    slug: string;
    local_name: string | null;
    deity: string;
    tradition: string | null;
    category: string | null;
    city: CitySummary | null;
    image_url: string | null;
    accent: string | null;
    last_checked_at: string | null;
    relationship: string;
};

export type FestivalOccurrenceCard = {
    id: number;
    year: number;
    region: string;
    convention: string | null;
    starts_on: string;
    ends_on: string | null;
    timing_note: string | null;
    is_primary: boolean;
    festival: {
        name: string;
        slug: string;
        deity: string | null;
        summary: string | null;
        accent: string | null;
        image_url: string | null;
    } | null;
};

export type ArticleCard = {
    id: number;
    type: 'article' | 'verse';
    title: string;
    slug: string;
    summary: string | null;
    reading_minutes: number;
    tags: string[];
    tradition: string | null;
    category: (CategorySummary & { accent: string | null }) | null;
    image_url: string | null;
    reviewed_at: string | null;
    has_translation: boolean;
};

export type QuoteLine = {
    label: string;
    amount_minor: number;
    formatted: string;
};

export type QuoteSummary = {
    id: number;
    version: number;
    status: 'issued' | 'accepted' | 'superseded' | 'expired' | 'declined';
    starts_at: string;
    ends_at: string;
    mode: DeliveryMode | null;
    provider: ProviderCard | null;
    lines: QuoteLine[];
    total_minor: number;
    total: string;
    currency: string;
    notes: string | null;
    expires_at: string;
    is_expired: boolean;
    policy_version_id: number | null;
};

export type TimelineEvent = {
    id: number;
    type: string;
    to_status: string | null;
    label: string;
    tone: Tone;
    message: string | null;
    visibility: 'public' | 'internal';
    actor: string | null;
    created_at: string | null;
};

export type BookingStatusValue =
    | 'draft'
    | 'submitted'
    | 'under_review'
    | 'awaiting_clarification'
    | 'offer_issued'
    | 'awaiting_payment'
    | 'confirmed'
    | 'in_progress'
    | 'completed'
    | 'reschedule_requested'
    | 'cancellation_requested'
    | 'cancelled'
    | 'rejected'
    | 'withdrawn'
    | 'expired'
    | 'no_show'
    | 'fulfilment_exception'
    | 'paid_needs_resolution';

export type AttachmentSummary = {
    id: string;
    kind: string;
    name: string;
    mime: string;
    size: number;
    scan_status: 'pending' | 'clean' | 'rejected';
    rejected_reason: string | null;
    removed: boolean;
    created_at: string | null;
};

export type PaymentSummary = {
    id: string;
    gateway: string;
    gateway_order_id: string | null;
    gateway_payment_id: string | null;
    amount_minor: number;
    amount: string;
    status: 'created' | 'pending' | 'captured' | 'failed' | 'expired';
    status_label: string;
    method: string | null;
    failure_reason: string | null;
    captured_at: string | null;
    last_checked_at: string | null;
    created_at: string | null;
};

export type RefundSummary = {
    id: string;
    reference: string;
    amount_minor: number;
    amount: string;
    reason: string;
    status:
        | 'requested'
        | 'approved'
        | 'rejected'
        | 'processing'
        | 'succeeded'
        | 'failed';
    status_label: string;
    gateway_refund_id: string | null;
    failure_reason: string | null;
    created_at: string | null;
    processed_at: string | null;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
};
