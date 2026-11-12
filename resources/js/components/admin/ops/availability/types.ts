import type { Option } from '@/types/admin';

export type SlotState = 'open' | 'held' | 'booked' | 'blocked';

export type SlotRow = {
    id: number;
    starts_at: string;
    ends_at: string;
    date: string;
    start_time: string;
    end_time: string;
    duration_minutes: number;
    capacity: number;
    used: number;
    buffer_minutes: number;
    mode: string | null;
    note: string | null;
    status: SlotState;
    blackout_id: number | null;
    version: number;
    editable: boolean;
    can_delete: boolean;
    is_past: boolean;
};

export type CalendarProvider = {
    id: number;
    name: string;
    type_label: string;
    timezone: string;
    verification_label: string;
    is_published: boolean;
    bookable: boolean;
};

export type CalendarWeek = {
    start: string;
    end: string;
    previous: string;
    next: string;
    today: string;
    days: string[];
};

export type BlackoutRow = {
    id: number;
    starts_at: string;
    ends_at: string;
    starts_label: string;
    ends_label: string;
    reason: string;
    author: string | null;
    by_partner: boolean;
    blocked_slots: number;
};

export type { Option };
