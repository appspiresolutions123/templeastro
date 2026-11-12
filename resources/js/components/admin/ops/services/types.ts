import type { Option } from '@/types/admin';
import type { RelatedOption } from '@/types/admin-editorial';

export type ServiceRow = {
    id: number;
    title: string;
    slug: string;
    domain: 'pooja' | 'astrology' | 'vastu';
    domain_label: string;
    category: string | null;
    status: 'published' | 'paused' | 'draft';
    pricing_type: 'fixed' | 'quote';
    price_label: string;
    current_version: number;
    providers_count: number;
    is_featured: boolean;
    updated_at: string | null;
};

export type IntakeQuestion = {
    key: string;
    label: string;
    label_te: string;
    type: 'text' | 'textarea' | 'select' | 'yes_no';
    options: string[];
    required: boolean;
    help: string;
};

export type ServiceEligibility = {
    min_participants: number | null;
    max_participants: number | null;
    adults_only: boolean;
    notes: string;
};

export type ServiceTeluguTranslation = {
    title: string;
    summary: string;
    description: string;
    preparation: string[];
};

export type ServiceDetail = {
    id: number;
    domain: string;
    domain_label: string;
    service_category_id: number | null;
    title: string;
    slug: string;
    summary: string | null;
    description: string | null;
    steps: string[];
    preparation: string[];
    inclusions: string[];
    exclusions: string[];
    materials: string[];
    deliverables: string[];
    limitations: string | null;
    delivery_modes: string[];
    languages: string[];
    tradition: string | null;
    property_type: string | null;
    duration_minutes: number;
    capacity: number;
    lead_time_hours: number;
    pricing_type: 'fixed' | 'quote';
    price_rupees: number | null;
    price_label: string;
    price_note: string | null;
    assignment_model: 'named' | 'assigned';
    service_city_ids: number[];
    related_festival_ids: number[];
    related_temple_ids: number[];
    related_article_ids: number[];
    policy_version_id: number | null;
    policy_label: string | null;
    accepts_attachments: boolean;
    requires_birth_details: boolean;
    is_featured: boolean;
    accent: string | null;
    image_path: string | null;
    tax_percent: number;
    platform_fee_rupees: number | null;
    materials_fee_rupees: number | null;
    intake_questions: IntakeQuestion[];
    eligibility: ServiceEligibility;
    translation_te: ServiceTeluguTranslation;
    status: 'published' | 'paused' | 'draft';
    current_version: number;
    provider_ids: number[];
    providers: {
        id: number;
        name: string;
        verification_label: string;
        bookable: boolean;
    }[];
    updated_at: string | null;
};

export type ServiceVersionRow = {
    id: number;
    version: number;
    author: string | null;
    created_at: string | null;
    pricing_type: string | null;
    price_label: string;
    duration_minutes: number | null;
    policy_version_id: number | null;
};

export type ServiceFormOptions = {
    domains: Option[];
    categories: (Option<number> & { domain: string })[];
    cities: Option<number>[];
    policies: Option<number>[];
    providers: (Option<number> & { domain: string; bookable: boolean })[];
    related: {
        festivals: RelatedOption[];
        temples: RelatedOption[];
        articles: RelatedOption[];
    };
    modes: Option[];
};
