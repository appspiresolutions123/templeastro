import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type { CitySummary, LocaleOption } from '@/types/domain';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            locale: string;
            locales: LocaleOption[];
            auth: Auth;
            saved: string[];
            unreadNotices: number;
            city: CitySummary | null;
            today: {
                date: string;
                city: string;
                city_slug: string;
                tithi: string | null;
                paksha: string | null;
                nakshatra: string | null;
            } | null;
            navigation: Record<
                | 'poojaCategories'
                | 'astrologyServices'
                | 'vastuServices'
                | 'temples'
                | 'libraryCategories',
                { label: string; slug: string }[]
            >;
            cities: CitySummary[];
            support: {
                email: string;
                hours: string;
                urgent_phone: string | null;
            };
            demoData: boolean;
            devLoginCode: string | null;
            devInbox: boolean;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
        vReveal: Directive<HTMLElement, number | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
