import { router } from '@inertiajs/vue3';

export type FilterTab<V> = {
    value: V;
    label: string;
    count?: number;
    attention?: boolean;
};

export type QueryValue = string | number | null | undefined;

/** Drop empty values so URLs stay short and shareable. */
export const cleanQuery = (
    query: Record<string, QueryValue>,
): Record<string, string> =>
    Object.fromEntries(
        Object.entries(query)
            .filter(([, value]) => value !== null && value !== undefined)
            .map(([key, value]) => [key, String(value)])
            .filter(([, value]) => value !== ''),
    );

/**
 * Reload a list with new filters kept in the URL. The server validates every value;
 * page state (open forms, focus) and scroll position are preserved.
 */
export function applyFilters(
    url: string,
    query: Record<string, QueryValue>,
    only?: string[],
): void {
    router.get(url, cleanQuery(query), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        ...(only ? { only } : {}),
    });
}
