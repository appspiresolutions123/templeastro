/*
 * Partner portal (pandits, astrologers, Vastu experts) page props.
 */

export type PartnerOption<T = string> = { value: T; label: string };

export type PartnerShell = {
    provider_id: number;
    name: string;
    type: 'priest' | 'astrologer' | 'vastu_expert' | 'tour_operator';
    verification_status: string;
    verification_label: string;
    bookable: boolean;
    is_published: boolean;
    photo_url: string | null;
    pending_requests: number;
    /** Bookings to acknowledge, or trips waiting for an offer or acknowledgement. */
    action_count: number;
};

export type SubmissionStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'withdrawn';

export type SubmissionRow = {
    id: number;
    subject_type: 'service' | 'price' | 'profile' | 'package';
    subject_id: number | null;
    subject_title: string | null;
    action: 'create' | 'update';
    summary: string | null;
    status: SubmissionStatus;
    data: Record<string, unknown>;
    review_note: string | null;
    reviewed_at: string | null;
    created_at: string | null;
    can_withdraw: boolean;
};

export type ChecklistItem = {
    key: string;
    label: string;
    done: boolean;
    href: string;
};

export type BookingTimeState =
    | 'scheduled'
    | 'awaiting_payment'
    | 'offered'
    | 'requested'
    | 'none';

export type PartnerBookingRow = {
    id: string;
    reference: string;
    service: string | null;
    domain: 'pooja' | 'astrology' | 'vastu' | 'pilgrimage';
    status: string;
    status_label: string;
    tone: string;
    scheduled_start: string | null;
    scheduled_end: string | null;
    preferred_date: string | null;
    /** Time on the accepted (payment pending) or open offer while nothing is scheduled yet. */
    offer_start: string | null;
    offer_end: string | null;
    time_state: BookingTimeState;
    timezone: string;
    mode: string | null;
    mode_label: string | null;
    city: string | null;
    acknowledged: boolean;
    confirmed: boolean;
    can_acknowledge: boolean;
};

export type DisplayRow = { key: string; label: string; value: string };

export type PartnerBookingDetail = PartnerBookingRow & {
    language: string | null;
    preferred_window: string | null;
    acknowledged_at: string | null;
    can_acknowledge: boolean;
    details_shared: boolean;
    contact_first_name: string | null;
    address: string | null;
    address_hidden_reason: string | null;
    postcode: string | null;
    meeting_url: string | null;
    meeting_instructions: string | null;
    participants: { name: string; gotra: string | null }[];
    birth_details: {
        name: string | null;
        birth_date: string | null;
        birth_time: string | null;
        birth_time_certainty: string | null;
        birth_place: string | null;
        birth_timezone: string | null;
    } | null;
    intake: DisplayRow[];
    questions: string[];
    answers: DisplayRow[];
    floor_plans: {
        id: string;
        name: string;
        mime: string;
        size: number;
        url: string | null;
    }[];
};

export type Pagination = {
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total?: number;
};

export type ProfileValues = {
    name: string;
    headline: string | null;
    bio: string | null;
    languages: string[];
    specializations: string[];
    traditions: string[];
    experience_years: number | null;
    service_city_ids: number[];
    delivery_modes: string[];
    photo_path: string | null;
    te: { name: string | null; headline: string | null; bio: string | null };
};

export type ServiceLineField =
    | 'steps'
    | 'preparation'
    | 'inclusions'
    | 'exclusions'
    | 'materials'
    | 'deliverables';

export type ServiceValues = {
    id?: number;
    status?: string;
    title: string;
    service_category_id: number | null;
    summary: string | null;
    description: string | null;
    limitations: string | null;
    delivery_modes: string[];
    languages: string[];
    tradition: string | null;
    duration_minutes: number;
    lead_time_hours: number;
    pricing_type: 'fixed' | 'quote';
    price_minor: number | null;
    price_note: string | null;
    service_city_ids: number[];
    image_path: string | null;
    te: {
        title: string | null;
        summary: string | null;
        description: string | null;
    };
} & Record<ServiceLineField, string[]>;

export type PartnerServiceRow = {
    id: number;
    title: string;
    status: string;
    category: string | null;
    pricing_type: 'fixed' | 'quote';
    price_minor: number | null;
    price_label: string;
    delivery_modes: string[];
    duration_minutes: number;
    image_url: string | null;
    pending: SubmissionRow | null;
    rejected?: SubmissionRow | null;
    personal_price_minor?: number | null;
};

export type PriceRow = {
    id: number;
    title: string;
    status: string;
    owned: boolean;
    pricing_type: 'fixed' | 'quote';
    catalog_price_minor: number | null;
    price_note: string | null;
    personal_price_minor: number | null;
    pending_price_minor: number | null;
    pending_id: number | null;
    pending_since: string | null;
};

export type PartnerSlotState = 'open' | 'held' | 'booked' | 'blocked';

export type PartnerSlot = {
    id: number;
    starts_at: string;
    date: string;
    start_time: string;
    end_time: string;
    buffer_minutes: number;
    mode: string | null;
    note: string | null;
    status: PartnerSlotState;
    from_blackout: boolean;
    locked: boolean;
    can_delete: boolean;
    can_edit: boolean;
    version: number;
    is_past: boolean;
};

export type PartnerWeek = {
    start: string;
    end: string;
    previous: string;
    next: string;
    today: string;
    days: string[];
};

export type PartnerBlackout = {
    id: number;
    starts_at: string;
    ends_at: string;
    reason: string;
    by_you: boolean;
};

export type PartnerMediaAsset = {
    id: number;
    path: string;
    url: string | null;
    alt_text: string | null;
    name: string;
};
