import type { ProviderCard } from '@/types/domain';

export type AstrologerPackage = {
    id: number;
    title: string;
    slug: string;
    duration_minutes: number;
    price_label: string;
};

export type HomeAstrologer = ProviderCard & {
    packages: AstrologerPackage[];
    from_price: string | null;
};

export type HomeStats = {
    providers: number;
    services: number;
    temples: number;
    cities: number;
    articles: number;
};

export type HomeSectionKey =
    | 'hero'
    | 'marquee'
    | 'domains'
    | 'consult'
    | 'poojas'
    | 'pilgrimage'
    | 'vastu'
    | 'daily'
    | 'moments'
    | 'how'
    | 'temples'
    | 'library'
    | 'reviews'
    | 'trust'
    | 'family'
    | 'partners'
    | 'faq'
    | 'cta';

/** Managed section content; strings are passed through t() so defaults translate. */
export type HomeSection = {
    key: HomeSectionKey;
    visible: boolean;
    eyebrow: string | null;
    title: string;
    subtitle: string | null;
    image: string | null;
    /** Background video URL, or null when the section has none (or the editor chose none). */
    video: string | null;
    /** Poster shown before the video plays, with reduced motion, or if it fails. */
    poster: string | null;
    items: (number | string)[];
    words: string[];
};
