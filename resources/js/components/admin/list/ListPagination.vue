<script setup lang="ts">
/*
 * Pagination footer for admin lists: "1–25 of 340", rows-per-page and page links.
 * Changing rows per page keeps every other query parameter and resets to page 1.
 * The server validates `per_page` (see Concerns\PaginatesLists).
 */
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        paginator: {
            links: { url: string | null; label: string; active: boolean }[];
            from: number | null;
            to: number | null;
            total: number;
            per_page: number;
        };
        perPageOptions?: number[];
        /** Hide the rows-per-page selector (for lists whose server ignores per_page). */
        fixed?: boolean;
    }>(),
    { perPageOptions: () => [10, 25, 50, 100], fixed: false },
);

const page = usePage();

const clean = (label: string) =>
    label
        .replace('&laquo;', '')
        .replace('&raquo;', '')
        .replace('Previous', '')
        .replace('Next', '')
        .trim();

const pageLinks = computed(() => props.paginator.links.slice(1, -1));
const previous = computed(() => props.paginator.links[0]);
const next = computed(
    () => props.paginator.links[props.paginator.links.length - 1],
);

const changePerPage = (event: Event) => {
    const [path, qs] = page.url.split('?');
    const query = new URLSearchParams(qs ?? '');
    query.set('per_page', (event.target as HTMLSelectElement).value);
    query.delete('page');
    router.get(`${path}?${query.toString()}`, undefined, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
};
</script>

<template>
    <nav
        v-if="paginator.total > 0"
        class="flex flex-col items-center justify-between gap-3 text-sm sm:flex-row"
        aria-label="Pagination"
    >
        <div class="flex items-center gap-4 text-muted-foreground">
            <p class="tabular-nums">
                {{ paginator.from ?? 0 }}–{{ paginator.to ?? 0 }} of
                {{ paginator.total.toLocaleString('en-IN') }}
            </p>
            <label v-if="!fixed" class="flex items-center gap-2">
                <span class="hidden sm:inline">Rows</span>
                <select
                    :value="paginator.per_page"
                    class="h-8 rounded-md border border-input bg-input/30 px-2 text-sm text-foreground outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    aria-label="Rows per page"
                    @change="changePerPage"
                >
                    <option
                        v-for="option in perPageOptions"
                        :key="option"
                        :value="option"
                    >
                        {{ option }}
                    </option>
                </select>
            </label>
        </div>

        <ul v-if="paginator.links.length > 3" class="flex items-center gap-1">
            <li>
                <component
                    :is="previous?.url ? Link : 'span'"
                    :href="previous?.url ?? undefined"
                    preserve-scroll
                    class="grid size-8 place-items-center rounded-md transition"
                    :class="
                        previous?.url
                            ? 'text-muted-foreground hover:bg-muted hover:text-foreground'
                            : 'text-muted-foreground/40'
                    "
                    aria-label="Previous page"
                >
                    <ChevronLeft class="size-4" />
                </component>
            </li>
            <li
                v-for="(link, index) in pageLinks"
                :key="index"
                :class="
                    link.active || !link.url
                        ? ''
                        : 'hidden first:block last:block sm:block'
                "
            >
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="grid h-8 min-w-8 place-items-center rounded-md px-2 tabular-nums transition"
                    :class="
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    :aria-current="link.active ? 'page' : undefined"
                >
                    {{ clean(link.label) }}
                </Link>
                <span
                    v-else
                    class="grid h-8 min-w-8 place-items-center px-1 text-muted-foreground/50"
                    aria-hidden="true"
                    >{{ clean(link.label) }}</span
                >
            </li>
            <li>
                <component
                    :is="next?.url ? Link : 'span'"
                    :href="next?.url ?? undefined"
                    preserve-scroll
                    class="grid size-8 place-items-center rounded-md transition"
                    :class="
                        next?.url
                            ? 'text-muted-foreground hover:bg-muted hover:text-foreground'
                            : 'text-muted-foreground/40'
                    "
                    aria-label="Next page"
                >
                    <ChevronRight class="size-4" />
                </component>
            </li>
        </ul>
    </nav>
</template>
