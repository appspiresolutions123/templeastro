import { router } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';

type FilterValue = string | number | null | undefined;

/**
 * List filters mirrored in the query string (shareable links, back button works).
 * Selects and dates apply on change; the `q` search applies after a short pause.
 * Keys in `persistent` (e.g. the active tab) survive "Clear filters" and do not count as filters.
 * `loading` is true while this list is reloading, so pages can show a skeleton.
 */
export function usePartnerFilters<T extends Record<string, FilterValue>>(
    url: string,
    initial: T,
    persistent: (keyof T)[] = [],
) {
    const filters = reactive({ ...initial }) as T;
    const loading = ref(false);

    const clean = (values: Record<string, FilterValue>) =>
        Object.fromEntries(
            Object.entries(values).filter(
                ([, value]) =>
                    value !== '' && value !== null && value !== undefined,
            ),
        ) as Record<string, string | number>;

    const apply = (overrides: Partial<T> = {}) => {
        Object.assign(filters, overrides);
        router.get(url, clean(filters), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const clear = () => {
        Object.keys(filters).forEach((key) => {
            if (!persistent.includes(key as keyof T)) {
                (filters as Record<string, FilterValue>)[key] = '';
            }
        });
        apply();
    };

    const activeCount = computed(
        () =>
            Object.keys(
                clean(
                    Object.fromEntries(
                        Object.entries(filters).filter(
                            ([key]) => !persistent.includes(key as keyof T),
                        ),
                    ),
                ),
            ).length,
    );

    /** Link to the same list with some filters changed (paging resets). */
    const hrefWith = (overrides: Partial<Record<keyof T, FilterValue>>) => {
        const query = new URLSearchParams(
            Object.entries(clean({ ...filters, ...overrides })).map(
                ([key, value]) => [key, String(value)],
            ),
        ).toString();

        return query ? `${url}?${query}` : url;
    };

    let timer: ReturnType<typeof setTimeout> | undefined;

    if ('q' in initial) {
        watch(
            () => filters.q,
            (value, previous) => {
                if (value === previous) {
                    return;
                }

                clearTimeout(timer);
                timer = setTimeout(() => apply(), 350);
            },
        );
    }

    const removers: (() => void)[] = [];
    const path = url.split('?')[0];

    onMounted(() => {
        removers.push(
            router.on('start', (event) => {
                const visit = event.detail.visit;

                if (
                    visit.method === 'get' &&
                    visit.url.pathname === path &&
                    !visit.prefetch
                ) {
                    loading.value = true;
                }
            }),
            router.on('finish', () => (loading.value = false)),
        );
    });

    onBeforeUnmount(() => {
        clearTimeout(timer);
        removers.forEach((remove) => remove());
    });

    return { filters, apply, clear, activeCount, hrefWith, loading };
}
