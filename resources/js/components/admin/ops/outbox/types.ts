export type OutboxChannel = 'mail' | 'sms' | 'whatsapp';

export type OutboxRow = {
    id: number;
    created_at: string | null;
    sent_at: string | null;
    channel: OutboxChannel;
    channel_label: string;
    template: string;
    template_label: string;
    template_version: number;
    destination: string;
    status: string;
    attempts: number;
    subject: string | null;
    is_sensitive: boolean;
    user: { id: number; name: string; email: string } | null;
    booking: { id: string; reference: string } | null;
};

export type OutboxDetail = OutboxRow & {
    body: string | null;
    redacted: boolean;
    provider: string | null;
    provider_message_id: string | null;
    last_error: string | null;
};

export type OutboxFilters = {
    channel: string;
    status: string;
    template: string;
    q: string;
    from: string;
    to: string;
    sort: string;
};
