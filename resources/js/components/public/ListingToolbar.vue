<script setup lang="ts">
import { Loader2, Search, SlidersHorizontal, X } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { useTrans } from '@/composables/useTrans';

export type SortOption = { value: string; label: string };

const props = withDefaults(
    defineProps<{
        /** Current search text from the server (kept in the URL). */
        search?: string | null;
        searchLabel?: string;
        searchPlaceholder?: string;
        /** Summary such as "12 poojas found", announced politely. */
        resultLabel: string;
        sort?: string | null;
        sortOptions?: SortOption[];
        /** Active filter count, shown on the mobile "Filters" button. */
        filterCount?: number;
        /** Render the mobile "Filters" button that opens the filter drawer. */
        withFilterToggle?: boolean;
        loading?: boolean;
        idPrefix: string;
    }>(),
    {
        search: null,
        searchLabel: '',
        searchPlaceholder: '',
        sort: null,
        sortOptions: () => [],
        filterCount: 0,
        withFilterToggle: false,
        loading: false,
    },
);

const emit = defineEmits<{
    search: [value: string];
    sort: [value: string];
    openFilters: [];
}>();

const { t } = useTrans();
const text = ref(props.search ?? '');
let timer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => props.search,
    (value) => {
        if ((value ?? '') !== text.value.trim()) {
            text.value = value ?? '';
        }
    },
);

function queue() {
    clearTimeout(timer);
    timer = setTimeout(submit, 400);
}

function submit() {
    clearTimeout(timer);

    if (text.value.trim() !== (props.search ?? '')) {
        emit('search', text.value.trim());
    }
}

function clearSearch() {
    text.value = '';
    submit();
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <form
            v-if="search !== null"
            role="search"
            class="relative w-full sm:max-w-sm"
            @submit.prevent="submit"
        >
            <label :for="`${idPrefix}-search`" class="sr-only">{{
                searchLabel || t('Search')
            }}</label>
            <Search
                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <input
                :id="`${idPrefix}-search`"
                v-model="text"
                type="search"
                enterkeyhint="search"
                autocomplete="off"
                :placeholder="searchPlaceholder"
                class="h-11 w-full rounded-full border border-border bg-card/70 pr-10 pl-10 text-base text-foreground transition placeholder:text-muted-foreground/80 hover:border-primary/40 focus-visible:border-primary focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none sm:text-sm [&::-webkit-search-cancel-button]:hidden"
                @input="queue"
            />
            <Loader2
                v-if="loading"
                class="absolute top-1/2 right-3.5 size-4 -translate-y-1/2 animate-spin text-muted-foreground"
                aria-hidden="true"
            />
            <button
                v-else-if="text"
                type="button"
                class="absolute top-1/2 right-2 grid size-7 -translate-y-1/2 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground"
                :aria-label="t('Clear search')"
                @click="clearSearch"
            >
                <X class="size-4" aria-hidden="true" />
            </button>
        </form>

        <div
            class="flex flex-wrap items-center justify-between gap-2 sm:justify-end"
            :class="search === null ? 'w-full' : ''"
        >
            <p
                class="text-sm font-medium text-muted-foreground"
                role="status"
                aria-live="polite"
                :class="search === null ? 'mr-auto' : 'sm:mr-2'"
            >
                {{ resultLabel }}
            </p>
            <div class="flex items-center gap-2">
                <button
                    v-if="withFilterToggle"
                    type="button"
                    class="inline-flex h-10 items-center gap-2 rounded-full border border-border bg-card px-4 text-sm font-medium transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none lg:hidden"
                    @click="emit('openFilters')"
                >
                    <SlidersHorizontal class="size-4" aria-hidden="true" />
                    {{ t('Filters') }}
                    <span
                        v-if="filterCount"
                        class="grid min-w-5 place-items-center rounded-full bg-gold px-1.5 text-xs font-bold text-gold-foreground"
                        >{{ filterCount }}</span
                    >
                </button>
                <template v-if="sortOptions.length">
                    <label
                        :for="`${idPrefix}-sort`"
                        class="hidden text-sm text-muted-foreground sm:inline"
                        >{{ t('Sort by') }}</label
                    >
                    <select
                        :id="`${idPrefix}-sort`"
                        :value="sort ?? sortOptions[0].value"
                        :aria-label="t('Sort by')"
                        class="h-10 max-w-48 rounded-full border border-border bg-card pr-8 pl-4 text-sm text-foreground transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none [&>option]:bg-card"
                        @change="
                            emit(
                                'sort',
                                ($event.target as HTMLSelectElement).value,
                            )
                        "
                    >
                        <option
                            v-for="option in sortOptions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                </template>
            </div>
        </div>
    </div>
</template>
