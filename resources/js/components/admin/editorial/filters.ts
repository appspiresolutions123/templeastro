import { router } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';

/**
 * Reactive list filters mirrored into the query string (shareable URLs).
 * Text fields are debounced; empty values are dropped from the URL.
 */
export function useQueryFilters<
    T extends Record<string, string | number | null | undefined>,
>(url: string, initial: T, debounced: (keyof T)[] = ['search']) {
    const filters = reactive({ ...initial }) as T;
    let timer: ReturnType<typeof setTimeout> | undefined;

    const apply = () => {
        const query = Object.fromEntries(
            Object.entries(filters).filter(
                ([, value]) =>
                    value !== null && value !== undefined && value !== '',
            ),
        );

        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    watch(
        () => ({ ...filters }),
        (next, previous) => {
            clearTimeout(timer);
            const onlyText = Object.keys(next).every(
                (key) =>
                    next[key] === previous[key] ||
                    debounced.includes(key as keyof T),
            );
            timer = setTimeout(apply, onlyText ? 350 : 0);
        },
    );

    const reset = () => {
        Object.keys(filters).forEach((key) => {
            (filters as Record<string, unknown>)[key] = null;
        });
    };

    const active = () =>
        Object.values(filters).some(
            (value) => value !== null && value !== undefined && value !== '',
        );

    return { filters, reset, active };
}

/** Pretty-print a value for diffs and previews. */
export function displayValue(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (Array.isArray(value)) {
        if (!value.length) {
            return '—';
        }

        if (value.every((item) => item === null || typeof item !== 'object')) {
            return value.map((item) => `• ${displayValue(item)}`).join('\n');
        }

        return JSON.stringify(value, null, 2);
    }

    if (typeof value === 'object') {
        const entries = Object.entries(value as Record<string, unknown>);

        if (!entries.length) {
            return '—';
        }

        if (
            entries.every(
                ([, item]) =>
                    item === null ||
                    typeof item !== 'object' ||
                    Array.isArray(item),
            )
        ) {
            return entries
                .map(([key, item]) => {
                    const text = displayValue(item);

                    return text.includes('\n')
                        ? `${key}:\n${text.replace(/^/gm, '  ')}`
                        : `${key}: ${text}`;
                })
                .join('\n');
        }

        return JSON.stringify(value, null, 2);
    }

    if (typeof value === 'number' || typeof value === 'bigint') {
        return value.toString();
    }

    return typeof value === 'string' ? value : '—';
}

/** "3 h", "2 d" style age. */
export function ageLabel(hours: number | null | undefined): string {
    if (hours === null || hours === undefined) {
        return '—';
    }

    return hours < 48 ? `${hours} h` : `${Math.floor(hours / 24)} d`;
}

/** Read Laravel's XSRF cookie for fetch-based downloads. */
export function xsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1]) : '';
}
