import type { RefundSummary } from '@/types/domain';

export type RefundRow = RefundSummary & {
    booking_id: string;
    booking_reference: string | null;
    requester: string | null;
    requested_by_me: boolean;
    approver: string | null;
    over_limit: boolean;
    payment_reconciled: boolean;
};

export type ApprovalLimit = { minor: number; formatted: string };

export type RefundDetail = RefundSummary & {
    reason_detail: string | null;
    policy_snapshot: Record<string, unknown>;
    decision_note: string | null;
    attempts: number;
    approved_at: string | null;
    requester: string | null;
    approver: string | null;
    requested_by_me: boolean;
    over_limit: boolean;
};

export type AuditEntry = {
    id: number;
    action: string;
    actor: string;
    reason: string | null;
    created_at: string | null;
};
