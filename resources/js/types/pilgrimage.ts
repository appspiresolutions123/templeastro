/*
 * Pilgrimage & travel module: packages, departures and trips.
 */

export type PilgrimageOption<T = string> = { value: T; label: string };

export type PackageCard = {
    id: number;
    slug: string;
    title: string;
    summary: string | null;
    duration_days: number;
    duration_nights: number;
    duration_label: string;
    departure_cities: string[];
    temples: { name: string; slug: string }[];
    transport_mode: string | null;
    transport_label: string | null;
    stay_label: string | null;
    elderly_friendly: boolean;
    price_from_minor: number;
    price_from: string;
    next_departure: string | null;
    open_departures: number;
    seats_left: number;
    image_url: string | null;
    operator: { name: string; verified: boolean } | null;
};

export type ItineraryDay = { day: number; title: string; details: string };

export type DepartureSummary = {
    id: number;
    starts_on: string;
    reporting_time: string;
    boarding_point: string | null;
    departure_city_id: number | null;
    departure_city: string | null;
    seats_total: number;
    seats_left: number;
    price_adult_minor: number;
    price_child_minor: number;
    price_adult: string;
    price_child: string;
    has_override: boolean;
    status: 'open' | 'closed' | 'cancelled';
    status_label: string;
    is_open: boolean;
    is_past: boolean;
    note: string | null;
    version: number;
};

/** A departure offered when moving a trip, flagged when it has seats for the party. */
export type DepartureChoice = DepartureSummary & { fits: boolean };

/** A pending move to another departure (reschedule requested). */
export type TripRescheduleState = {
    requested_departure: DepartureSummary | null;
    proposed_departure: DepartureSummary | null;
    note: string | null;
    can_propose: boolean;
    choices: DepartureChoice[];
};

export type ManagedDeparture = DepartureSummary & {
    package_id?: number;
    package?: string | null;
    taken: number;
    requests_count: number;
};

export type PackageDetail = PackageCard & {
    description: string | null;
    itinerary: ItineraryDay[];
    inclusions: string[];
    exclusions: string[];
    accessibility_notes: string | null;
    cancellation_terms: string | null;
    group_size_min: number | null;
    group_size_max: number | null;
    currency: string;
    darshan_notice: string;
    is_fallback: boolean;
};

export type OperatorCard = {
    name: string;
    headline: string | null;
    bio: string | null;
    city: string | null;
    experience_years: number | null;
    languages: string[];
    photo_url: string | null;
    verified: boolean;
    verified_at: string | null;
    verification_scope: string | null;
};

export type PoojaOption = {
    temple_id: number;
    temple: string;
    city: string | null;
    services: {
        id: number;
        title: string;
        price_label: string;
        priests: { id: number; name: string }[];
    }[];
};

export type Compliance = {
    licence_number: string | null;
    tax_registration: string | null;
    insurance_note: string | null;
    complete: boolean;
    verified: boolean;
    verified_at: string | null;
    verifier: string | null;
    verification_note: string | null;
};

export type PackageFormValues = {
    id?: number;
    slug?: string;
    status?: string;
    title: string;
    summary: string | null;
    description: string | null;
    temple_ids: number[];
    departure_city_ids: number[];
    duration_days: number;
    duration_nights: number;
    itinerary: {
        title: string;
        details: string;
        te_title: string;
        te_details: string;
    }[];
    inclusions: string[];
    exclusions: string[];
    transport_mode: string | null;
    stay_category: string | null;
    group_size_min: number | null;
    group_size_max: number | null;
    elderly_friendly: boolean;
    accessibility_notes: string | null;
    cover_image_path: string | null;
    cover_image_url: string | null;
    price_adult_rupees: number;
    price_child_rupees: number | null;
    cancellation_terms: string | null;
    te: {
        title: string;
        summary: string;
        description: string;
        cancellation_terms: string;
        accessibility_notes: string;
    };
};

export type PackageFormOptions = {
    temples: PilgrimageOption<number>[];
    cities: PilgrimageOption<number>[];
    transport: PilgrimageOption[];
    stays: PilgrimageOption[];
    operators?: PilgrimageOption[];
};

export type PackageRow = PackageCard & {
    status: string;
    status_label: string;
    visible: boolean;
    operator_id: number;
    operator_name: string | null;
    departures_count: number;
    updated_at: string | null;
};

export type OfferLine = {
    label: string;
    amount_minor: number;
    formatted: string;
};

export type OfferSummary = {
    version: number;
    status: string;
    total: string;
    lines: OfferLine[];
    expires_at: string;
    is_expired: boolean;
    notes: string | null;
};

export type OfferSuggestion = {
    base_minor: number;
    tax_minor: number;
    tax_percent: number;
    total_minor: number;
    breakdown: string;
};

export type OperatorTripRow = {
    id: string;
    reference: string;
    package: string;
    departure: string | null;
    boarding_city: string | null;
    adults: number;
    children: number;
    seniors: number;
    seats: number;
    needs: string[];
    status: string;
    status_label: string;
    tone: string;
    confirmed: boolean;
    acknowledged: boolean;
    needs_offer: boolean;
    has_pooja: boolean;
    submitted_at: string | null;
};

export type OperatorTripDetail = OperatorTripRow & {
    departure_detail: DepartureSummary | null;
    notes: string | null;
    details_shared: boolean;
    contact_first_name: string | null;
    contact_phone: string | null;
    phone_hidden_reason: string | null;
    travellers: { name: string; age: number | null }[];
    pooja_note: string | null;
    latest_offer: OfferSummary | null;
    can_offer: boolean;
    can_acknowledge: boolean;
    acknowledged_at: string | null;
    suggestion: OfferSuggestion;
};

export type AdminTripRow = OperatorTripRow & {
    customer: string | null;
    operator: string | null;
    operator_id: number;
    staff: string | null;
    pooja: {
        id: string;
        reference: string;
        status_label: string;
        tone: string;
    } | null;
    version: number;
};

export type AdminTripDetail = AdminTripRow & {
    departure_detail: DepartureSummary | null;
    package_id: number;
    notes: string | null;
    contact_name: string | null;
    contact_phone_masked: string | null;
    traveller_count: number;
    quotes: OfferSummary[];
    pooja_detail: {
        id: string;
        reference: string;
        service: string | null;
        temple: string | null;
        preferred_date: string | null;
        status_label: string;
        tone: string;
        provider: string | null;
    } | null;
    timeline: {
        id: number;
        message: string | null;
        to_status: string | null;
        visibility: string;
        created_at: string | null;
    }[];
    can_offer: boolean;
    can_review: boolean;
    can_reject: boolean;
    suggestion: OfferSuggestion;
    reschedule: TripRescheduleState | null;
};

export type OwnerTripPanel = {
    role: 'trip' | 'pooja';
    package: {
        title: string;
        slug: string;
        duration_label: string;
        image_url: string | null;
        temples: { name: string; slug: string }[];
    };
    departure: DepartureSummary;
    operator: string | null;
    adults: number;
    children: number;
    seniors: number;
    needs: string[];
    pooja_temple: string | null;
    reschedule: TripRescheduleState | null;
    linked: {
        id: string;
        reference: string;
        title: string;
        status_label: string;
        tone: string;
        preferred_date: string | null;
    } | null;
};
