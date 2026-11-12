/**
 * Props for the public content module (home, search, temples, Panchangam, festivals, library).
 */
import type {
    ArticleCard,
    CitySummary,
    FestivalOccurrenceCard,
    TempleCard,
} from '@/types/domain';

export type SeoMeta = {
    title: string;
    description: string;
    canonical: string;
    alternates: { locale: string; href: string }[];
    noindex: boolean;
    type: string;
    image: string | null;
    site_name: string;
    locale: string;
    json_ld: string[];
};

export type Option = { value: string; label: string };

export type SourceNote = {
    label: string;
    url: string | null;
    kind?: string | null;
    checked_at: string | null;
};

export type PanchangamLimb = {
    number: number;
    name: string;
    paksha?: string;
    ends_at: string | null;
    next: string | null;
};

export type PanchangamWindow = {
    kind: 'auspicious' | 'inauspicious';
    name: string;
    starts: string;
    ends: string;
    note?: string;
};

export type PanchangamDetail = {
    id: number;
    date: string;
    convention: string;
    timezone: string;
    weekday: string;
    sunrise: string | null;
    sunset: string | null;
    moonrise: string | null;
    samvatsara: string | null;
    ayana: string | null;
    ritu: string | null;
    masa: string | null;
    paksha: string | null;
    tithi: PanchangamLimb;
    nakshatra: PanchangamLimb;
    yoga: PanchangamLimb;
    karana: PanchangamLimb;
    windows: PanchangamWindow[];
    notes: string | null;
    source: string;
    version: number;
    reviewed_at: string | null;
    reviewer: string | null;
    city: CitySummary | null;
};

export type PanchangamReason =
    | 'unsupported_city'
    | 'outside_range'
    | 'no_record'
    | 'no_city'
    | null;

export type DateRange = { from: string | null; to: string | null };

export type HomePanchangam = {
    status: 'available' | 'unavailable';
    reason: PanchangamReason;
    city: CitySummary | null;
    date: string;
    day: PanchangamDetail | null;
};

export type HelpCard = {
    title: string;
    slug: string;
    summary: string | null;
    category?: string;
    category_label?: string;
};

export type SearchResult = {
    type: 'services' | 'providers' | 'temples' | 'festivals' | 'articles';
    type_label: string;
    title: string;
    summary: string | null;
    url: string;
    meta: string | null;
};

export type TempleDetail = TempleCard & {
    aliases: string[];
    address: string | null;
    introduction: string | null;
    etiquette: string | null;
    accessibility_info: string | null;
    opening_notes: string | null;
    contact_phone: string | null;
    official_url: string | null;
    official_url_verified: boolean;
    map_url: string;
    has_coordinates: boolean;
    sources: SourceNote[];
    is_stale: boolean;
    reviewer: string | null;
    hidden_fields: string[];
    is_fallback: boolean;
};

export type CityWithCount = CitySummary & { temple_count: number };

export type FestivalOccurrenceDetail = FestivalOccurrenceCard & {
    sources: SourceNote[];
    reviewer: string | null;
    reviewed_at: string | null;
};

export type ArticleBlock =
    | { type: 'heading'; text: string; id?: string }
    | { type: 'paragraph'; text: string }
    | { type: 'list'; items: string[]; ordered?: boolean }
    | { type: 'quote'; text: string; cite?: string }
    | { type: 'note'; text: string }
    | {
          type: 'verse';
          original: string;
          script_lang: string;
          transliteration: string;
          meaning: string;
      };

export type ArticleDetail = ArticleCard & {
    body: ArticleBlock[];
    toc: { id: string; text: string }[];
    content_nature: string;
    author_name: string | null;
    references: {
        title: string;
        detail?: string | null;
        url?: string | null;
    }[];
    rights: Record<string, string | null> | null;
    reviewer: string | null;
    review_due_at: string | null;
    published_at: string | null;
    language: { requested: string; shown: string; is_fallback: boolean };
};

export type LibraryCategoryCard = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    icon: string | null;
    accent: string | null;
    article_count?: number;
};

export type { ArticleCard, FestivalOccurrenceCard, TempleCard };

/** One civil day in the Panchangam month view (tithi only when a reviewed record exists). */
export type PanchangamMonthDay = {
    date: string;
    tithi: string | null;
    paksha: string | null;
    nakshatra: string | null;
    festivals: {
        name: string;
        slug: string;
        year: number;
        /** Observance periods longer than a few days (shown quietly). */
        period: boolean;
    }[];
};

export type PanchangamMonth = {
    month: string;
    days: PanchangamMonthDay[];
};
