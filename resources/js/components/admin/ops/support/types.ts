export type CaseRow = {
    id: string;
    reference: string;
    subject: string;
    category: string;
    category_label: string;
    priority: 'low' | 'normal' | 'high' | 'urgent';
    status: string;
    status_label: string;
    assignee: string | null;
    due_at: string | null;
    is_overdue: boolean;
    source: string;
    booking_id: string | null;
    booking_reference: string | null;
    updated_at: string | null;
};

export type CaseDetail = CaseRow & {
    contact_permission: boolean;
    resolved_at: string | null;
    created_at: string | null;
    assignee_id: number | null;
};

export type CaseMessageRow = {
    id: number;
    author: string;
    author_type: string;
    body: string;
    created_at: string | null;
};

export type CorrectionRow = {
    id: number;
    reference: string;
    subject_label: string;
    subject_type: string;
    field: string;
    proposed_text: string;
    excerpt: string;
    source_url: string | null;
    status: string;
    reviewer: string | null;
    decision_reason: string | null;
    decided_at: string | null;
    created_at: string | null;
};

export const priorityTone: Record<string, string> = {
    urgent: 'danger',
    high: 'action',
    normal: 'info',
    low: 'muted',
};

export const caseStatusTone: Record<string, string> = {
    open: 'info',
    in_progress: 'action',
    awaiting_user: 'warning',
    resolved: 'success',
    closed: 'muted',
};

export type OnBehalfState = {
    booking_id: string;
    reference: string;
    status: string;
    status_label: string;
    version: number;
    can_request: boolean;
    can_request_cancellation: boolean;
    can_request_reschedule: boolean;
    can_process: boolean;
    estimate: {
        eligible: boolean;
        refund: string;
        percent: number;
        reason: string;
    } | null;
};

export type CaseAttachment = {
    id: number | string;
    kind: string;
    name: string;
    mime: string | null;
    size: number | null;
    scan_status: string;
    rejected_reason: string | null;
    removed: boolean;
    created_at: string | null;
    download_url: string | null;
};
