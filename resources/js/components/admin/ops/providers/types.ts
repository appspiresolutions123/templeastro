import type { BookingRow, Option } from '@/types/admin';

export type VerificationValue =
    | 'draft'
    | 'in_review'
    | 'approved'
    | 'suspended'
    | 'expired';

export type ProviderRow = {
    id: number;
    name: string;
    type: 'priest' | 'astrologer' | 'vastu_expert' | 'tour_operator';
    type_label: string;
    verification_status: VerificationValue;
    verification_label: string;
    verification_tone: string;
    city: string | null;
    services_count: number;
    is_published: boolean;
    has_portal_login: boolean;
    portal_enabled: boolean;
    bookable: boolean;
    verification_expires_at: string | null;
    evidence_flag: 'expired' | 'expiring' | null;
    updated_at: string | null;
};

export type Credential = {
    title: string;
    issuer: string | null;
    year: number | null;
};

export type ProviderDetail = ProviderRow & {
    slug: string;
    headline: string | null;
    bio: string | null;
    languages: string[];
    specializations: string[];
    traditions: string[];
    credentials: Credential[];
    experience_years: number | null;
    city_id: number | null;
    service_city_ids: number[];
    delivery_modes: string[];
    timezone: string;
    accent: string | null;
    photo_path: string | null;
    photo_url: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    consent_recorded_at: string | null;
    evidence_notes: string | null;
    private_notes: string | null;
    verification_scope: string | null;
    verification_method: string | null;
    verified_at: string | null;
    verifier: string | null;
    submitted_by: string | null;
    submitted_at: string | null;
    translation_te: { name: string; headline: string; bio: string };
    service_ids: number[];
    services: { id: number; title: string; status: string }[];
    created_at: string | null;
};

export type ProviderFormOptions = {
    types: (Option & { domain: string })[];
    cities: (Option<number> & { service_zone: boolean })[];
    modes: Option[];
    services: (Option<number> & { domain: string; status: string })[];
    timezones: string[];
};

export type AuditEntry = {
    id: number;
    action: string;
    reason: string | null;
    actor: string | null;
    created_at: string | null;
};

/** Projection from App\Services\Partners\PartnerAccounts::summary(). */
export type PartnerAccess = {
    user: {
        id: number;
        name: string;
        email: string;
        status: string;
        last_login_at: string | null;
        /** Still on an admin-issued temporary password (forced change at next sign-in). */
        must_change_password?: boolean;
    } | null;
    portal_enabled: boolean;
    sessions: number;
};

/** One-time credentials flashed after a login is created or its password regenerated. */
export type PartnerCredentials = {
    name: string;
    email: string;
    password: string;
    login_url: string;
};

export type { BookingRow };
