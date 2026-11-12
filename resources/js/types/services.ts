import type {
    CategorySummary,
    CitySummary,
    DeliveryMode,
    PaymentSummary,
    ProviderCard,
    QuoteSummary,
    ServiceCard,
    ServiceDomain,
    Tone,
} from '@/types/domain';

/**
 * Services & booking module shapes (controllers under App\Http\Controllers\Services|Booking).
 */

export type CoverageStatus = 'covered' | 'online' | 'unavailable' | 'unknown';

export type Coverage = { status: CoverageStatus; label: string };

export type ServiceListing = ServiceCard & {
    coverage: Coverage;
    price_label: string;
    accepting_requests?: boolean;
};

export type PolicyTier = { hours_before: number; refund_percent: number };

export type PolicySummary = {
    id: number;
    slug: string;
    title: string;
    version: number;
    effective_at: string | null;
    tiers: PolicyTier[];
};

export type ServiceDetail = ServiceListing & {
    description: string | null;
    steps: string[];
    preparation: string[];
    inclusions: string[];
    exclusions: string[];
    materials: string[];
    deliverables: string[];
    limitations: string | null;
    tradition: string | null;
    property_type: string | null;
    lead_time_hours: number;
    capacity: number;
    accepts_attachments: boolean;
    requires_birth_details: boolean;
    service_cities: string[];
    policy: PolicySummary | null;
    accepting_requests: boolean;
};

/** A real open provider slot described by date and broad window (a hint, never a reservation). */
export type AvailabilityHint = {
    starts_at: string;
    date: string;
    window: 'morning' | 'afternoon' | 'evening';
};

export type ProviderAvailabilityPreview = {
    next: AvailabilityHint | null;
    days: { date: string; windows: AvailabilityHint['window'][] }[];
    lead_hours: number;
};

/** The visitor's unfinished request for a service, kept in their own session. */
export type SavedDraft = {
    step: 'schedule' | 'review';
    resume_url: string;
    saved_at: string | null;
    expires_at: string | null;
};

export type ProviderOffer = {
    provider: ProviderCard;
    price_label: string;
    next_available?: AvailabilityHint | null;
};

export type ProviderDetail = ProviderCard & {
    bio: string | null;
    credentials: { label: string; detail: string | null }[];
    verification_method: string | null;
    verification_expires_at: string | null;
    service_cities: string[];
};

export type ProviderPackage = {
    id: number;
    title: string;
    slug: string;
    domain: ServiceDomain;
    duration_minutes: number;
    pricing_type: 'fixed' | 'quote';
    price_label: string;
};

export type DirectoryEntry = {
    provider: ProviderCard;
    next_available?: AvailabilityHint | null;
    /** Present only once enough approved, verified-booking reviews exist. */
    rating: { average: number; count: number } | null;
    packages: ProviderPackage[];
};

export type CategoryWithCount = CategorySummary & { services_count: number };

export type DirectoryFacets = {
    languages: string[];
    specializations: string[];
    traditions: string[];
    cities: { slug: string; name: string }[];
    services: { slug: string; title: string }[];
    prices: string[];
    ratings: string[];
};

export type DirectoryFilters = {
    q: string;
    language: string | null;
    specialization: string | null;
    tradition: string | null;
    service: string | null;
    price: string | null;
    city: string | null;
    mode: DeliveryMode | null;
    rating: string | null;
    sort: string;
};

export type PoojaFilters = {
    q: string;
    category: string | null;
    mode: string | null;
    language: string | null;
    tradition: string | null;
    duration: string | null;
    budget: string | null;
    city: string | null;
    sort: string;
};

export type PoojaFacets = {
    categories: CategoryWithCount[];
    languages: string[];
    traditions: string[];
    cities: { slug: string; name: string; is_service_zone: boolean }[];
};

/* Booking wizard */

export type WizardQuestion = {
    key: string;
    label: string;
    type: 'text' | 'textarea' | 'select' | 'yes_no';
    options: string[];
    required: boolean;
    help: string | null;
};

export type WizardEligibility = {
    min_participants: number | null;
    max_participants: number | null;
    adults_only: boolean;
    notes: string | null;
};

export type WizardService = ServiceCard & {
    tradition: string | null;
    lead_time_hours: number;
    accepts_attachments: boolean;
    requires_birth_details: boolean;
    intake_questions: WizardQuestion[];
    eligibility: WizardEligibility | null;
    accepting_requests: boolean;
    detail_url: string;
    policy: PolicySummary | null;
};

export type DraftMeta = {
    saved_at: string | null;
    expires_at: string | null;
    expired: boolean;
    ttl_hours: number;
};

export type WizardProps = {
    service: WizardService;
    draftMeta: DraftMeta;
    timezone: string;
};

export type PoojaParticipant = {
    name: string;
    relation: string | null;
    gotra: string | null;
    gotra_unknown: boolean;
};

export type BirthTimeCertainty = 'known' | 'approximate' | 'unknown';

export type AstrologyParticipant = {
    name: string;
    relation: string | null;
    birth_date: string | null;
    birth_time: string | null;
    birth_time_certainty: BirthTimeCertainty;
    birth_place_city_id: number | null;
    birth_place_text: string | null;
};

export type Direction =
    | 'n'
    | 'ne'
    | 'e'
    | 'se'
    | 's'
    | 'sw'
    | 'w'
    | 'nw'
    | 'unknown';

export type BookingDetails = {
    mode: DeliveryMode;
    contact_name: string;
    contact_phone: string;
    language: string | null;
    notes: string | null;
    city_id: number | null;
    postcode: string | null;
    address: string | null;
    participants?: PoojaParticipant[];
    tradition?: string | null;
    purpose?: string | null;
    goal?: string;
    questions?: string[];
    participant?: AstrologyParticipant;
    for_another_adult?: boolean;
    property_type?: string;
    broad_location?: string;
    entrance_facing?: Direction | null;
    plan_north?: Direction | null;
    answers?: Record<string, string>;
};

export type BookingSchedule = {
    preferred_date: string | null;
    preferred_window: TimeWindow | null;
    requested_provider_id: number | null;
};

export type TimeWindow = 'morning' | 'afternoon' | 'evening';

export type StripDay = { date: string; disabled: boolean };

export type SlotHint = {
    date: string;
    window: TimeWindow;
    provider_id: number;
};

export type SavedParticipant = {
    id: number;
    name: string;
    relation: string | null;
    gotra: string | null;
    birth_date: string | null;
    birth_time: string | null;
    birth_time_certainty: BirthTimeCertainty | null;
    birth_place: string | null;
};

export type AttachmentPolicy = {
    max_files: number;
    max_bytes: number;
    types: string[];
};

/* Checkout */

export type CheckoutBooking = {
    id: string;
    reference: string;
    status: string;
    status_label: string;
    tone: Tone;
    mode: DeliveryMode | null;
    timezone: string;
    scheduled_start: string | null;
    service: {
        id: number;
        title: string;
        domain: ServiceDomain;
        pricing_type: 'fixed' | 'quote';
    };
    account_url: string;
    /** Printable receipt, once a payment is captured. */
    receipt_url?: string | null;
    /** .ics for a confirmed, scheduled booking. */
    calendar_url?: string | null;
};

export type CheckoutState =
    | 'offer'
    | 'awaiting_payment'
    | 'pending'
    | 'paid'
    | 'expired'
    | 'not_due'
    | 'needs_resolution';

export type ReturnState =
    | 'pending'
    | 'success'
    | 'failed'
    | 'needs_resolution'
    | 'none';

export type { CitySummary, PaymentSummary, QuoteSummary };
