import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { localePath } from '@/lib/links';

export type SearchSuggestion = {
    type: string;
    type_label: string;
    title: string;
    meta: string | null;
    url: string;
};

/**
 * Debounced instant suggestions from the public search index (published content only).
 * Stale responses are dropped so a slow earlier request never overwrites newer typing.
 */
export function useSearchSuggestions(query: Ref<string>, locale: Ref<string>) {
    const items = ref<SearchSuggestion[]>([]);
    const total = ref(0);
    const loading = ref(false);
    const open = ref(false);
    const active = ref(-1);

    let timer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | null = null;

    const reset = () => {
        items.value = [];
        total.value = 0;
        active.value = -1;
        loading.value = false;
    };

    async function load(term: string) {
        controller?.abort();
        controller = new AbortController();

        try {
            const response = await fetch(
                `${localePath(locale.value, '/search/suggest')}?q=${encodeURIComponent(term)}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            );

            if (!response.ok) {
                reset();

                return;
            }

            const data = (await response.json()) as {
                query: string;
                items: SearchSuggestion[];
                total: number;
            };

            if (data.query !== query.value.trim()) {
                return;
            }

            items.value = data.items;
            total.value = data.total;
            active.value = -1;
            loading.value = false;
        } catch (error) {
            if ((error as DOMException)?.name !== 'AbortError') {
                reset();
            }
        }
    }

    watch(query, (value) => {
        clearTimeout(timer);
        const term = value.trim();

        if (term.length < 2) {
            controller?.abort();
            reset();

            return;
        }

        loading.value = true;
        timer = setTimeout(() => load(term), 220);
    });

    onBeforeUnmount(() => {
        clearTimeout(timer);
        controller?.abort();
    });

    const select = (item: SearchSuggestion) => {
        open.value = false;
        router.visit(item.url);
    };

    /**
     * Arrow keys move through suggestions, Enter opens the highlighted one (otherwise the form
     * submits to the full results page) and Escape closes the list.
     */
    const onKeydown = (event: KeyboardEvent) => {
        const count = items.value.length;

        if (event.key === 'ArrowDown' && count) {
            event.preventDefault();
            open.value = true;
            active.value = (active.value + 1) % count;
        } else if (event.key === 'ArrowUp' && count) {
            event.preventDefault();
            open.value = true;
            active.value = active.value <= 0 ? count - 1 : active.value - 1;
        } else if (event.key === 'Enter' && open.value && active.value >= 0) {
            event.preventDefault();
            select(items.value[active.value]);
        } else if (event.key === 'Escape' && open.value) {
            event.preventDefault();
            open.value = false;
            active.value = -1;
        }
    };

    return { items, total, loading, open, active, select, onKeydown };
}
