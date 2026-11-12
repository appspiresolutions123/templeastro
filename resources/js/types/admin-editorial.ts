import type { Paginated } from '@/types/domain';

export type Option<T = string | number> = { value: T; label: string };

/** A record an editor can curate as a cross-link; `hint` notes city, domain or "not live". */
export type RelatedOption = {
    value: number;
    label: string;
    hint: string | null;
};

export type ContentType =
    | 'temple'
    | 'festival'
    | 'article'
    | 'help'
    | 'policy'
    | 'page';

/** Types that can appear in the review queue (homepage sections have their own editor). */
export type ReviewableType = ContentType | 'placement';

export type ContentListRow = {
    key: string;
    type: ContentType;
    type_label: string;
    id: number;
    title: string;
    slug: string;
    status: string;
    version: number | null;
    updated_at: string | null;
    checked_at: string | null;
    review_due: boolean;
    telugu: boolean;
    pending: { status: string; label: string; locale: string }[];
    occurrences: { total: number; published: number } | null;
};

export type SourceRef = {
    label: string;
    url: string;
    checked_at?: string | null;
};

export type ReferenceRef = {
    label: string;
    url?: string | null;
    note?: string | null;
};

export type BodyBlock = {
    type: 'heading' | 'paragraph' | 'verse' | 'list' | 'quote' | 'note';
    text?: string;
    level?: number;
    items?: string[];
    original?: string;
    script_lang?: string;
    transliteration?: string;
    meaning?: string;
    cite?: string;
};

export type CancellationTier = { hours_before: number; refund_percent: number };

export type VersionSummary = {
    id: number;
    version: number;
    locale: string;
    status: string;
    status_label: string;
    change_summary: string | null;
    review_note: string | null;
    author: string | null;
    author_id: number | null;
    reviewer: string | null;
    submitted_at: string | null;
    reviewed_at: string | null;
    scheduled_for: string | null;
    published_at: string | null;
    updated_at: string | null;
};

export type DiffRow = {
    field: string;
    label: string;
    before: unknown;
    after: unknown;
    changed: boolean;
};

export type HistoryEntry = VersionSummary & { changes: DiffRow[] };

export type Occurrence = {
    id: number;
    year: number;
    region: string;
    convention: string | null;
    starts_on: string;
    ends_on: string | null;
    timing_note: string | null;
    sources: SourceRef[];
    is_primary: boolean;
    status: string;
    reviewer: string | null;
    reviewed_at: string | null;
    created_by: number | null;
};

export type ContentRecord = {
    id: number;
    title: string;
    slug: string;
    status: string;
    version: number | null;
    effective_at: string | null;
    updated_at: string | null;
    telugu_approved: boolean;
    public_path: string;
};

export type ReviewRow = {
    id: number;
    type: ReviewableType | null;
    type_label: string;
    record_id: number;
    title: string | null;
    version: number;
    locale: string;
    status: string;
    status_label: string;
    author: string | null;
    is_own: boolean;
    change_summary: string | null;
    submitted_at: string | null;
    scheduled_for: string | null;
    age_hours: number | null;
};

export type MediaUsage = {
    source: string;
    label: string;
    id: number;
    title: string;
};

export type MediaItem = {
    id: number;
    url: string | null;
    path: string;
    original_name: string;
    mime: string;
    size: number;
    alt_text: string | null;
    is_decorative: boolean;
    rights_holder: string | null;
    license: string | null;
    credit: string | null;
    scan_status: 'pending' | 'clean' | 'rejected';
    uploader: string | null;
    created_at: string | null;
    usages: MediaUsage[];
};

export type ImportSummary = {
    id: number;
    type: 'panchangam' | 'festival';
    type_label: string;
    original_name: string;
    status: string;
    row_count: number;
    valid_count: number;
    invalid_count: number;
    replacements: number;
    creator: string | null;
    reviewer: string | null;
    created_at: string | null;
    published_at: string | null;
};

export type ImportRow = {
    line: number;
    data: Record<string, string>;
    errors: { column: string; message: string }[];
    warnings: string[];
    action: 'create' | 'new_version';
};

export type GrantSummary = {
    id: number;
    role: string;
    role_label: string;
    state: 'active' | 'pending' | 'expired' | 'revoked' | 'rejected';
    reason: string | null;
    granted_by: string | null;
    granted_by_id: number | null;
    approved_by: string | null;
    approved_at: string | null;
    expires_at: string | null;
    revoked_at: string | null;
    created_at: string | null;
    needs_super_admin: boolean;
};

export type StaffMember = {
    id: number;
    name: string;
    email: string;
    status: string;
    two_factor: boolean;
    high_privilege: boolean;
    last_login_at: string | null;
    grants: GrantSummary[];
};

export type RoleOption = {
    value: string;
    label: string;
    description: string;
    second_approval: boolean;
    super_admin_approval: boolean;
};

export type AuditRow = {
    id: number;
    action: string;
    actor: { id: number; name: string; email: string } | null;
    subject_type: string | null;
    subject_id: string | null;
    subject_label: string | null;
    reason: string | null;
    ip_address: string | null;
    meta: Record<string, unknown> | null;
    created_at: string | null;
};

export type SettingItem = {
    id: number;
    key: string;
    group: string;
    label: string;
    description: string | null;
    value: unknown;
    updated_by: string | null;
    updated_at: string | null;
};

export type CityRow = {
    id: number;
    name: string;
    name_te: string | null;
    slug: string;
    state: string;
    aliases: string[];
    latitude: string | number | null;
    longitude: string | number | null;
    timezone: string;
    postcode_prefixes: string[];
    is_service_zone: boolean;
    is_panchangam_supported: boolean;
    temples_count: number;
};

export type TemplateVersion = {
    id: number;
    locale: string;
    version: number;
    channel: string;
    subject: string;
    body: string;
    is_active: boolean;
    updated_at: string | null;
};

export type PaginatedOf<T> = Paginated<T>;
