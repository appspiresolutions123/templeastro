import { onMounted, ref } from 'vue';

/**
 * "Recently viewed" pages kept only on this device (localStorage). Nothing is sent to the
 * server. Storage can be unavailable (private mode, blocked site data), so every access is
 * guarded and the feature quietly turns off.
 */
export type RecentKind = 'service' | 'provider' | 'temple' | 'pilgrimage';

export type RecentItem = {
    kind: RecentKind;
    title: string;
    subtitle?: string | null;
    url: string;
    viewed_at: number;
    /** Titles seen per language, so the strip follows the language switch. */
    titles?: Record<string, string>;
};

const STORAGE_KEY = 'ta.recently-viewed.v1';
const MAX_ITEMS = 12;

function read(): RecentItem[] {
    try {
        const parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '[]');

        return Array.isArray(parsed)
            ? parsed.filter(
                  (item): item is RecentItem =>
                      typeof item?.url === 'string' &&
                      typeof item?.title === 'string',
              )
            : [];
    } catch {
        return [];
    }
}

function write(items: RecentItem[]) {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
    } catch {
        // Storage unavailable: the strip simply stays empty.
    }
}

/** Strip the locale prefix so the same page viewed in English and Telugu is one entry. */
const pageKey = (url: string) => url.replace(/^\/(en|te)(?=\/|$)/, '');

/** Record a page view (call from a detail page once it has mounted). */
export function rememberView(
    item: Omit<RecentItem, 'viewed_at' | 'titles'>,
    locale: string,
) {
    const all = read();
    const previous = all.find(
        (existing) => pageKey(existing.url) === pageKey(item.url),
    );
    const items = all.filter(
        (existing) => pageKey(existing.url) !== pageKey(item.url),
    );

    write(
        [
            {
                ...item,
                viewed_at: Date.now(),
                titles: { ...previous?.titles, [locale]: item.title },
            },
            ...items,
        ].slice(0, MAX_ITEMS),
    );
}

export function useRecentlyViewed(kinds?: RecentKind[]) {
    const items = ref<RecentItem[]>([]);

    const load = () => {
        items.value = read().filter(
            (item) => !kinds || kinds.includes(item.kind),
        );
    };

    const clear = () => {
        const keep = kinds
            ? read().filter((item) => !kinds.includes(item.kind))
            : [];
        write(keep);
        load();
    };

    onMounted(load);

    return { items, clear, reload: load };
}
