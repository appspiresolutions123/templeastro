import type { PaymentSummary, RefundSummary } from '@/types/domain';

export type Reconciliation = {
    reconciled: boolean;
    reconciled_at: string | null;
    settlement_reference: string | null;
};

export type PaymentRow = PaymentSummary &
    Reconciliation & {
        booking_id: string;
        booking_reference: string | null;
        booking_status: string | null;
        booking_tone: string | null;
        customer: string | null;
        refunds_count: number;
        events_count: number;
        exception: string | null;
    };

export type PaymentTotals = {
    captured_minor: number;
    refunded_minor: number;
    net_minor: number;
    captured: string;
    refunded: string;
    net: string;
};

export type PaymentDetail = PaymentSummary &
    Reconciliation & {
        reconciled_by: string | null;
        reconciliation_note: string | null;
        currency: string;
        idempotency_key: string;
        expires_at: string | null;
        is_final: boolean;
        exception: string | null;
    };

export type PaymentEventRow = {
    id: number;
    event_id: string;
    type: string;
    signature_valid: boolean;
    outcome: string | null;
    processed_at: string | null;
    created_at: string | null;
    payload: Record<string, string>;
};

export type PaymentRefundRow = RefundSummary & { requester: string | null };
