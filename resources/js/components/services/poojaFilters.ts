import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import type { PoojaFacets, PoojaFilters } from '@/types/services';

/** Value of `?city=` that lists offers regardless of city coverage. */
export const ALL_CITIES = 'all';

const optionalKeys = [
    'category',
    'mode',
    'language',
    'tradition',
    'duration',
    'budget',
] as const;

type Translate = (
    key: string,
    replacements?: Record<string, string | number>,
) => string;

/** Option labels shared by the filter sidebar and the active-filter chips. */
export function poojaOptionLabels(t: Translate) {
    return {
        mode: { home: t('At your home'), online: t('Online video') },
        duration: {
            'under-1h': t('Under 1 hour'),
            '1-2h': t('1–2 hours'),
            'over-2h': t('Over 2 hours'),
        },
        budget: {
            'upto-2500': t('Up to ₹2,500'),
            '2500-5000': t('₹2,500 – ₹5,000'),
            '5000-plus': t('Above ₹5,000'),
            quote: t('Quote after review'),
        },
        sort: [
            { value: 'featured', label: t('Featured') },
            { value: 'price-asc', label: t('Price: low to high') },
            { value: 'price-desc', label: t('Price: high to low') },
            { value: 'duration', label: t('Shortest first') },
        ],
    } as const;
}

/**
 * Pooja catalog filter state mirrored in the query string (REQ 06).
 *
 * Every change re-requests the first page (pagination resets) and keeps the
 * URL shareable. The city defaults to the visitor's selected city, so it is
 * only written to the URL when it differs from that default.
 */
export function usePoojaFilters(options: {
    initial: () => PoojaFilters;
    defaultCity: () => string | null;
    url: () => string;
    lockedCategory?: string | null;
}) {
    const state = reactive<PoojaFilters>({ ...options.initial() });
    const loading = ref(false);

    // Keep the controls in step when the server sends new filters (city change, menu links).
    watch(options.initial, (filters) => Object.assign(state, filters));

    const cityChanged = computed(
        () => state.city !== null && state.city !== options.defaultCity(),
    );

    const activeCount = computed(
        () =>
            optionalKeys.filter(
                (key) =>
                    state[key] !== null &&
                    !(key === 'category' && options.lockedCategory),
            ).length +
            (cityChanged.value ? 1 : 0) +
            (state.q ? 1 : 0),
    );

    function apply() {
        const query: Record<string, string> = {};

        if (state.q) {
            query.q = state.q;
        }

        optionalKeys.forEach((key) => {
            const value = state[key];

            if (value && !(key === 'category' && options.lockedCategory)) {
                query[key] = value;
            }
        });

        if (cityChanged.value && state.city) {
            query.city = state.city;
        }

        if (state.sort !== 'featured') {
            query.sort = state.sort;
        }

        router.get(options.url(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        });
    }

    function set<K extends keyof PoojaFilters>(key: K, value: PoojaFilters[K]) {
        state[key] = value;
        apply();
    }

    function clearAll() {
        optionalKeys.forEach((key) => {
            if (!(key === 'category' && options.lockedCategory)) {
                state[key] = null;
            }
        });
        state.q = '';
        state.city = options.defaultCity();
        state.sort = 'featured';
        apply();
    }

    /** Removable chips for every active filter, labelled for people. */
    function chips(facets: PoojaFacets, t: Translate) {
        const labels = poojaOptionLabels(t);
        const list: { key: string; label: string }[] = [];

        if (state.q) {
            list.push({ key: 'q', label: `“${state.q}”` });
        }

        if (state.category && !options.lockedCategory) {
            list.push({
                key: 'category',
                label:
                    facets.categories.find((c) => c.slug === state.category)
                        ?.name ?? state.category,
            });
        }

        if (state.mode) {
            list.push({
                key: 'mode',
                label:
                    labels.mode[state.mode as keyof typeof labels.mode] ??
                    state.mode,
            });
        }

        if (state.language) {
            list.push({ key: 'language', label: t(state.language) });
        }

        if (state.budget) {
            list.push({
                key: 'budget',
                label:
                    labels.budget[state.budget as keyof typeof labels.budget] ??
                    state.budget,
            });
        }

        if (state.duration) {
            list.push({
                key: 'duration',
                label:
                    labels.duration[
                        state.duration as keyof typeof labels.duration
                    ] ?? state.duration,
            });
        }

        if (state.tradition) {
            list.push({ key: 'tradition', label: t(state.tradition) });
        }

        if (cityChanged.value && state.city) {
            list.push({
                key: 'city',
                label:
                    state.city === ALL_CITIES
                        ? t('All cities')
                        : (facets.cities.find((c) => c.slug === state.city)
                              ?.name ?? state.city),
            });
        }

        return list;
    }

    function remove(key: string) {
        if (key === 'q') {
            set('q', '');
        } else if (key === 'city') {
            set('city', options.defaultCity());
        } else {
            set(key as (typeof optionalKeys)[number], null);
        }
    }

    return { state, loading, activeCount, apply, set, clearAll, chips, remove };
}

export type PoojaFilterControls = ReturnType<typeof usePoojaFilters>;
