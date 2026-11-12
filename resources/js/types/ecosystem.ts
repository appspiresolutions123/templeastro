/** Shapes for ecosystem cross-links, the family hub and saved items. */

import type {
    ArticleCard,
    FestivalOccurrenceCard,
    ProviderCard,
    ServiceCard,
    TempleCard,
} from '@/types/domain';

export type SaveableType =
    | 'temple'
    | 'provider'
    | 'service'
    | 'article'
    | 'festival';

export type TempleCrossLinks = {
    festivals: FestivalOccurrenceCard[];
    festivals_suggested: boolean;
    services: ServiceCard[];
    services_curated: boolean;
    priests: ProviderCard[];
    articles: ArticleCard[];
    articles_suggested: boolean;
};

export type ServiceCrossLinks = {
    festivals: FestivalOccurrenceCard[];
    temples: TempleCard[];
    articles: ArticleCard[];
    suggested: { festivals: boolean; temples: boolean; articles: boolean };
};

export type ArticleCrossLinks = {
    services: ServiceCard[];
    temples: TempleCard[];
    festivals: FestivalOccurrenceCard[];
    suggested: { services: boolean; temples: boolean; festivals: boolean };
};

export type PanchangamSuggestion = {
    reason: string;
    services: ServiceCard[];
};

export type FestivalPanchangamLink = {
    href: string;
    date: string;
    city: string;
    available: boolean;
};

export type FamilyMember = {
    id: number;
    display_name: string;
    relation: string | null;
    birth_date: string | null;
    birth_time: string | null;
    birth_time_certainty: 'known' | 'approximate' | 'unknown' | null;
    birth_place: string | null;
    gotra: string | null;
    nakshatra: string | null;
    rashi: string | null;
    has_birth_details: boolean;
};

export type FamilyDateKind =
    | 'birthday'
    | 'wedding_anniversary'
    | 'death_anniversary'
    | 'other';

export type FamilyDateItem = {
    id: number;
    kind: FamilyDateKind;
    kind_label: string;
    label: string;
    participant_id: number | null;
    member: string | null;
    month: number;
    day: number;
    year: number | null;
    tithi_note: string | null;
    follows_tithi: boolean;
    lunar_masa: number | null;
    lunar_paksha: LunarPaksha | null;
    lunar_tithi: number | null;
    lunar_label: string | null;
    next_on: string;
};

export type LunarPaksha = 'shukla' | 'krishna';

export type LunarOptions = {
    masas: { value: number; label: string }[];
    pakshas: { value: LunarPaksha; label: string }[];
    tithis: Record<LunarPaksha, { value: number; label: string }[]>;
};

export type FamilyDateReminder = {
    id: number;
    active: boolean;
    lead: 'day_before' | 'morning_of';
};

export type TimelineKind = 'booking' | 'festival' | 'reminder' | 'family';

export type TimelineItem = {
    date: string;
    kind: TimelineKind;
    title: string;
    meta: string | null;
    href: string | null;
    /** Family dates and festivals: "Book a pooja for this day" is offered. */
    bookable?: boolean;
    /** Family dates linked to a member: who the pooja is for. */
    participant_id?: number | null;
};

export type SavedItemRow = {
    id: number;
    type: SaveableType;
    key: string;
    title: string;
    meta: string | null;
    url: string | null;
    available: boolean;
    saved_at: string | null;
};

export type QuickService = {
    id: number;
    title: string;
    domain: 'pooja' | 'astrology' | 'vastu';
    requires_birth_details: boolean;
};

export type TodayPanel = {
    date: string;
    panchangam: {
        city: { name: string; slug: string };
        href: string;
        available: boolean;
        tithi: string | null;
        nakshatra: string | null;
        sunrise: string | null;
        sunset: string | null;
        paksha: string | null;
        masa: string | null;
    } | null;
    festivals: { name: string; starts_on: string; href: string }[];
    next_booking: {
        id: string;
        title: string;
        status_label: string;
        scheduled_start: string | null;
        preferred_date: string | null;
        href: string;
    } | null;
    family: {
        date: string;
        kind: FamilyDateKind;
        kind_label: string;
        label: string;
        tithi_note: string | null;
    }[];
};
