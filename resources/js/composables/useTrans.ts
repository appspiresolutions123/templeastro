import { usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

/**
 * Per-area JSON dictionaries in lang/json/<area>/<locale>.json are shared
 * with Laravel's __() so server and client strings stay in one place.
 * English strings are the keys; missing keys fall back to English.
 *
 * Dictionaries load lazily per locale, so English visitors never download the
 * Telugu strings. The first page waits for its locale before mounting (see
 * app.ts) and visits to another locale preload it, so text never flashes.
 */
const loaders = import.meta.glob<Record<string, string>>(
    '../../../lang/json/*/*.json',
    { import: 'default' },
);

const dictionaries = reactive<Record<string, Record<string, string>>>({});
const pending: Record<string, Promise<void>> = {};

export function loadLocale(locale: string): Promise<void> {
    const files = Object.entries(loaders).filter(([path]) =>
        path.endsWith(`/${locale}.json`),
    );

    if (!files.length) {
        return Promise.resolve();
    }

    pending[locale] ??= Promise.all(files.map(([, load]) => load()))
        .then((parts) => {
            dictionaries[locale] = Object.assign({}, ...parts);
        })
        .catch(() => {
            // A failed chunk load falls back to English keys; allow a retry later.
            delete pending[locale];
        });

    return pending[locale];
}

export type Replacements = Record<string, string | number>;

export function translate(
    locale: string,
    key: string,
    replacements: Replacements = {},
): string {
    let value = dictionaries[locale]?.[key] ?? key;

    for (const [name, replacement] of Object.entries(replacements)) {
        value = value.replaceAll(`:${name}`, String(replacement));
    }

    return value;
}

export function useTrans() {
    const page = usePage();
    const locale = computed(() => (page.props.locale as string) || 'en');

    const t = (key: string, replacements: Replacements = {}) =>
        translate(locale.value, key, replacements);

    return { t, locale };
}
