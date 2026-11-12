import { router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';

type QueryValue = string | number;

export type FilterChipDefinition = {
    /** Human label shown before the value, e.g. "Status". */
    label: string;
    /** Options used to turn a stored value into its label. */
    options?: { value: string | number; label: string }[];
    /** Custom formatter for values that are not options (dates, ids…). */
    format?: (value: string) => string;
};

export type ActiveFilterChip = { key: string; label: string; value: string };

/** Query keys that never show as removable chips. */
const NON_FILTER_KEYS = new Set(['page', 'per_page', 'sort', 'tab']);

/**
 * Filter state mirrored in the query string so every list is shareable.
 * `initial` is the server-echoed filter object; empty values are dropped from the URL.
 *
 * Besides the original apply / clear / hrefWith helpers this exposes:
 * - `applyDebounced()` for search boxes (auto-applies after typing stops),
 * - `chips(definitions)` for the active-filter chip row,
 * - `remove(key)` to drop one filter,
 * - `sortBy(key)` to cycle a column sort (`key` → `-key` → default),
 * - `processing`, true while a filter visit is in flight (for skeletons).
 */
export function useQueryFilters<
    T extends Record<string, string | number | null | undefined>,
>(url: string, initial: T) {
    const page = usePage();
    /* null from the server becomes '' so NativeSelect shows its placeholder. */
    const filters = reactive(
        Object.fromEntries(
            Object.entries(initial).map(([key, value]) => [key, value ?? '']),
        ),
    ) as T;
    const processing = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;

    const clean = (
        values: Record<string, unknown>,
    ): Record<string, QueryValue> =>
        Object.fromEntries(
            Object.entries(values).filter(
                ([, value]) =>
                    value !== '' && value !== null && value !== undefined,
            ),
        ) as Record<string, QueryValue>;

    /** Query keys outside the filter object (per_page, sort…) survive filter changes. */
    const passthrough = () => {
        const current = Object.fromEntries(
            new URLSearchParams(page.url.split('?')[1] ?? ''),
        );

        return Object.fromEntries(
            Object.entries(current).filter(
                ([key]) => !(key in filters) && key !== 'page',
            ),
        );
    };

    const visit = (query: Record<string, unknown>) => {
        router.get(url, clean(query), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
        });
    };

    const apply = (overrides: Partial<T> = {}) => {
        clearTimeout(timer);
        Object.assign(filters, overrides);
        visit({ ...passthrough(), ...filters });
    };

    const applyDebounced = (delay = 350) => {
        clearTimeout(timer);
        timer = setTimeout(() => apply(), delay);
    };

    const clear = () => {
        clearTimeout(timer);
        Object.keys(filters).forEach((key) => {
            (filters as Record<string, unknown>)[key] = '';
        });
        const keep = Object.fromEntries(
            Object.entries(passthrough()).filter(([key]) =>
                ['per_page', 'tab'].includes(key),
            ),
        );
        visit(keep);
    };

    const remove = (key: string) => {
        (filters as Record<string, unknown>)[key] = '';
        apply();
    };

    const isDirty = computed(() => Object.keys(clean(filters)).length > 0);

    /**
     * Build a link for a chip that changes one or more filters. Starts from the
     * current URL query (not the setup-time snapshot) and always resets paging.
     */
    const hrefWith = (overrides: Record<string, string | number | null>) => {
        const current = Object.fromEntries(
            new URLSearchParams(page.url.split('?')[1] ?? ''),
        );
        const query = new URLSearchParams(
            Object.entries(clean({ ...current, ...overrides, page: null })).map(
                ([key, value]) => [key, String(value)],
            ),
        );
        const qs = query.toString();

        return qs ? `${url}?${qs}` : url;
    };

    /** Removable chips for every applied (URL) filter that has a definition. */
    const chips = (
        definitions: Partial<Record<keyof T & string, FilterChipDefinition>>,
    ): ActiveFilterChip[] => {
        const applied = new URLSearchParams(page.url.split('?')[1] ?? '');

        return Object.entries(definitions).flatMap(([key, definition]) => {
            const raw = applied.get(key);

            if (
                NON_FILTER_KEYS.has(key) ||
                !definition ||
                raw === '' ||
                raw === null ||
                raw === undefined
            ) {
                return [];
            }

            const value = String(raw);
            const def = definition as FilterChipDefinition;
            const option = def.options?.find((o) => String(o.value) === value);

            return [
                {
                    key,
                    label: def.label,
                    value: option?.label ?? def.format?.(value) ?? value,
                },
            ];
        });
    };

    /** Current sort from the URL (`key` ascending, `-key` descending). */
    const currentSort = computed(
        () =>
            new URLSearchParams(page.url.split('?')[1] ?? '').get('sort') ?? '',
    );

    /** Cycle a column: ascending → descending → default order. */
    const sortBy = (key: string, firstDirection: 'asc' | 'desc' = 'asc') => {
        const current = currentSort.value;
        const asc = key;
        const desc = `-${key}`;
        const order = firstDirection === 'asc' ? [asc, desc] : [desc, asc];
        const next =
            current === order[0]
                ? order[1]
                : current === order[1]
                  ? ''
                  : order[0];

        if ('sort' in filters) {
            (filters as Record<string, unknown>).sort = next;
            apply();

            return;
        }

        visit({ ...passthrough(), ...filters, sort: next });
    };

    onBeforeUnmount(() => clearTimeout(timer));

    return {
        filters,
        apply,
        applyDebounced,
        clear,
        remove,
        isDirty,
        hrefWith,
        chips,
        sortBy,
        currentSort,
        processing,
    };
}
