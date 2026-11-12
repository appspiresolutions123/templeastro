<script setup lang="ts">
/*
 * Standard list toolbar: search (auto-applies as you type), compact inline filters,
 * an optional "More filters" row, result count, actions (export…) and the active
 * filter chips with "Clear all". The page owns the filter state (useQueryFilters).
 *
 * Slots:
 * - default:  inline filters (NativeSelect with a placeholder works best, no labels)
 * - advanced: secondary filters revealed by "More filters"
 * - actions:  right-aligned buttons such as Export
 */
import { ListFilter, Search, X } from '@lucide/vue';
import { computed, ref, useSlots } from 'vue';
import DensityToggle from '@/components/admin/list/DensityToggle.vue';
import type { ActiveFilterChip } from '@/components/admin/ops/useQueryFilters';
import { Button } from '@/components/ui/button';

const search = defineModel<string | number | null | undefined>('search');

const props = withDefaults(
    defineProps<{
        /** Total rows matching the current filters. */
        total?: number | null;
        /** Singular / plural noun for the count, e.g. ['booking', 'bookings']. */
        noun?: [string, string];
        searchPlaceholder?: string;
        searchLabel?: string;
        /** Hide the search box for lists without text search. */
        searchable?: boolean;
        chips?: ActiveFilterChip[];
        /** Open the advanced row on first render (e.g. when one of its filters is active). */
        advancedOpen?: boolean;
        label?: string;
        /** Show the table density switch (lists rendered with DataTable). */
        density?: boolean;
    }>(),
    {
        total: null,
        noun: () => ['result', 'results'],
        searchPlaceholder: 'Search…',
        searchLabel: 'Search',
        searchable: true,
        chips: () => [],
        advancedOpen: false,
        label: 'Filters',
        density: true,
    },
);

const emit = defineEmits<{
    search: [];
    remove: [key: string];
    clear: [];
}>();

const slots = useSlots();
const showAdvanced = ref(props.advancedOpen);
const hasSearch = computed(() => `${search.value ?? ''}`.length > 0);

const countLabel = computed(() =>
    props.total === null || props.total === undefined
        ? ''
        : `${props.total.toLocaleString('en-IN')} ${props.total === 1 ? props.noun[0] : props.noun[1]}`,
);

const clearSearch = () => {
    search.value = '';
    emit('search');
};
</script>

<template>
    <div class="flex flex-col gap-3">
        <form
            role="search"
            :aria-label="label"
            class="flex flex-col gap-2 lg:flex-row lg:flex-wrap lg:items-center"
            @submit.prevent="emit('search')"
        >
            <div v-if="searchable" class="relative w-full lg:w-72 lg:flex-none">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    v-model="search"
                    type="search"
                    autocomplete="off"
                    :aria-label="searchLabel"
                    :placeholder="searchPlaceholder"
                    class="h-9 w-full min-w-0 rounded-lg border border-input bg-input/30 pr-8 pl-9 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-search-cancel-button]:hidden"
                    @input="emit('search')"
                />
                <button
                    v-if="hasSearch"
                    type="button"
                    class="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label="Clear search"
                    @click="clearSearch"
                >
                    <X class="size-3.5" />
                </button>
            </div>

            <div
                v-if="slots.default"
                class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center [&>*]:min-w-0 sm:[&>*]:w-auto sm:[&>*]:min-w-40"
            >
                <slot />
            </div>

            <Button
                v-if="slots.advanced"
                type="button"
                variant="ghost"
                size="sm"
                class="h-9 self-start text-muted-foreground lg:self-auto"
                :aria-expanded="showAdvanced"
                @click="showAdvanced = !showAdvanced"
            >
                <ListFilter class="size-4" aria-hidden="true" />
                {{ showAdvanced ? 'Fewer filters' : 'More filters' }}
            </Button>

            <div class="flex items-center gap-2 lg:ml-auto">
                <p
                    v-if="countLabel"
                    class="text-sm whitespace-nowrap text-muted-foreground tabular-nums"
                    aria-live="polite"
                >
                    {{ countLabel }}
                </p>
                <div class="ml-auto flex gap-2 lg:ml-0">
                    <slot name="actions" />
                    <DensityToggle v-if="density" />
                </div>
            </div>

            <!-- Enter in the search box applies immediately. -->
            <button type="submit" class="sr-only" tabindex="-1">
                Apply filters
            </button>
        </form>

        <div
            v-if="slots.advanced && showAdvanced"
            class="grid grid-cols-2 gap-2 rounded-xl border border-border/70 bg-card/50 p-3 sm:flex sm:flex-wrap sm:items-end [&>*]:min-w-0 sm:[&>*]:min-w-40"
        >
            <slot name="advanced" />
        </div>

        <div
            v-if="chips.length"
            class="flex flex-wrap items-center gap-1.5"
            aria-label="Active filters"
        >
            <span
                v-for="chip in chips"
                :key="chip.key"
                class="inline-flex h-7 items-center gap-1 rounded-full border border-primary/30 bg-primary/10 pr-1 pl-2.5 text-xs"
            >
                <span class="text-muted-foreground">{{ chip.label }}:</span>
                <span class="max-w-48 truncate font-medium">{{
                    chip.value
                }}</span>
                <button
                    type="button"
                    class="grid size-5 place-items-center rounded-full text-muted-foreground hover:bg-primary/20 hover:text-foreground"
                    :aria-label="`Remove filter ${chip.label}: ${chip.value}`"
                    @click="emit('remove', chip.key)"
                >
                    <X class="size-3" />
                </button>
            </span>
            <button
                type="button"
                class="ml-1 h-7 rounded-full px-2 text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                @click="emit('clear')"
            >
                Clear all
            </button>
        </div>
    </div>
</template>
