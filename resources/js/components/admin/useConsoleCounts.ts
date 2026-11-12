import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { NavCountKey } from '@/components/admin/nav';

const counts = ref<Partial<Record<NavCountKey, number>>>({});
let lastFetched = 0;
let inFlight: Promise<void> | null = null;

const MIN_INTERVAL_MS = 30_000;

async function refresh(force = false): Promise<void> {
    if (inFlight || (!force && Date.now() - lastFetched < MIN_INTERVAL_MS)) {
        return;
    }

    inFlight = fetch('/admin/console/counts', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    })
        .then((response) => (response.ok ? response.json() : null))
        .then((data) => {
            if (data?.counts) {
                counts.value = data.counts;
            }

            lastFetched = Date.now();
        })
        .catch(() => {
            // Counts are a convenience; the sidebar works without them.
        })
        .finally(() => {
            inFlight = null;
        });

    return inFlight;
}

/**
 * Actionable queue sizes for the sidebar. Fetched once, then refreshed after
 * navigations (at most every 30 s) and immediately after any form submission.
 */
export function useConsoleCounts() {
    let stop: (() => void) | undefined;

    onMounted(() => {
        void refresh();
        stop = router.on('finish', (event) => {
            const method = event.detail.visit.method;
            void refresh(method !== 'get');
        });
    });

    onBeforeUnmount(() => stop?.());

    return { counts };
}
