/** Shapes for verified reviews, personal reminders and calendar exports. */

export type PublicReview = {
    id: number;
    rating: number;
    title: string;
    body: string;
    author: string;
    verified: boolean;
    service_title: string | null;
    date: string | null;
    provider_reply: string | null;
    provider_replied_at: string | null;
};

export type PublicReviewSummary = {
    count: number;
    average: number | null;
    minimum_for_average: number;
    items: PublicReview[];
};

export type ReviewStatusValue = 'pending' | 'approved' | 'rejected' | 'hidden';

export type OwnReview = {
    id: number;
    rating: number;
    title: string;
    body: string;
    status: ReviewStatusValue;
    status_label: string;
    tone: string;
    created_at: string | null;
    provider_reply: string | null;
};

export type ReviewEligibility = {
    can_create: boolean;
    can_edit: boolean;
    reason: 'not_completed' | 'window_closed' | 'already_reviewed' | null;
    closes_at: string | null;
};

export type ReminderLead = 'day_before' | 'morning_of';

export type ReminderStatus = {
    id: number;
    active: boolean;
    lead: ReminderLead;
};

export type ReminderItem = {
    id: number;
    kind: 'festival' | 'panchangam' | 'family_date';
    title: string;
    lead: ReminderLead;
    lead_label: string;
    active: boolean;
    last_sent_on: string | null;
    created_at: string | null;
};

export type ReminderConsent = {
    granted: boolean;
    updated_at: string | null;
};

export type CalendarFeedState = {
    enabled: boolean;
    created_at: string | null;
    last_accessed_at: string | null;
};

export type ModerationReviewRow = {
    id: number;
    rating: number;
    title: string;
    body: string;
    language: string;
    status: ReviewStatusValue;
    status_label: string;
    tone: string;
    author: string;
    booking_id: string;
    booking_reference: string | null;
    completed_at: string | null;
    provider: string | null;
    service: string | null;
    moderator: string | null;
    moderated_at: string | null;
    moderation_note: string | null;
    provider_reply: string | null;
    provider_replied_at: string | null;
    created_at: string | null;
};

export type MessagingChannelState = {
    enabled: boolean;
    updated_at: string | null;
};

export type MessagingState = {
    phone: string | null;
    sms: MessagingChannelState;
    whatsapp: MessagingChannelState;
};

export type MessageChannel = 'mail' | 'sms' | 'whatsapp';

export type DevInboxMessage = {
    id: number;
    created_at: string | null;
    channel: MessageChannel;
    channel_label: string;
    template_label: string;
    destination: string;
    status: string;
    subject: string | null;
    body: string | null;
    is_sensitive: boolean;
};
