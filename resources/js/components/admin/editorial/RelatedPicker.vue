<script setup lang="ts">
/*
 * Searchable multi-select for curated cross-links. Selected items stay on top in
 * curated order; records that are not live are marked because they stay hidden publicly.
 */
import { Check, Search, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { RelatedOption } from '@/types/admin-editorial';

const model = defineModel<number[] | null>({ default: () => [] });

const props = withDefaults(
    defineProps<{
        id: string;
        legend: string;
        options: RelatedOption[];
        error?: string;
        max?: number;
    }>(),
    { error: undefined, max: 12 },
);

const query = ref('');
const selected = computed(() => model.value ?? []);
const selectedOptions = computed(() =>
    selected.value
        .map((value) => props.options.find((option) => option.value === value))
        .filter((option): option is RelatedOption => !!option),
);
const matches = computed(() => {
    const needle = query.value.trim().toLowerCase();

    return props.options
        .filter((option) => !selected.value.includes(option.value))
        .filter(
            (option) =>
                !needle ||
                option.label.toLowerCase().includes(needle) ||
                (option.hint ?? '').toLowerCase().includes(needle),
        )
        .slice(0, 24);
});

const add = (value: number) => {
    if (selected.value.length >= props.max) {
        return;
    }

    model.value = [...selected.value, value];
};
const remove = (value: number) => {
    model.value = selected.value.filter((existing) => existing !== value);
};
</script>

<template>
    <fieldset
        class="grid gap-2"
        :aria-describedby="error ? `${id}-error` : undefined"
    >
        <legend class="mb-1 text-sm font-medium">
            {{ legend }}
            <span class="text-xs font-normal text-muted-foreground"
                >({{ selected.length }}/{{ max }})</span
            >
        </legend>
        <ul v-if="selectedOptions.length" class="flex flex-wrap gap-2">
            <li v-for="option in selectedOptions" :key="option.value">
                <button
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-primary/50 bg-primary/15 px-3 text-sm"
                    :aria-label="`Remove ${option.label}`"
                    @click="remove(option.value)"
                >
                    <Check class="size-3.5 text-primary" aria-hidden="true" />
                    {{ option.label }}
                    <span
                        v-if="option.hint"
                        class="text-xs text-muted-foreground"
                        >{{ option.hint }}</span
                    >
                    <X
                        class="size-3.5 text-muted-foreground"
                        aria-hidden="true"
                    />
                </button>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">
            None curated — the public page shows automatic suggestions instead.
        </p>
        <label :for="`${id}-search`" class="sr-only">Search {{ legend }}</label>
        <div
            class="flex items-center gap-2 rounded-xl border border-input bg-background px-3 focus-within:ring-[3px] focus-within:ring-ring/50"
        >
            <Search class="size-4 text-muted-foreground" aria-hidden="true" />
            <input
                :id="`${id}-search`"
                v-model="query"
                type="search"
                class="h-10 min-w-0 flex-1 bg-transparent text-sm outline-none"
                placeholder="Filter…"
                autocomplete="off"
            />
        </div>
        <div class="flex max-h-40 flex-wrap gap-2 overflow-y-auto">
            <button
                v-for="option in matches"
                :key="option.value"
                type="button"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-border px-3 text-sm text-muted-foreground transition hover:border-primary/40 hover:text-foreground disabled:opacity-50"
                :disabled="selected.length >= max"
                @click="add(option.value)"
            >
                {{ option.label }}
                <span v-if="option.hint" class="text-xs">{{
                    option.hint
                }}</span>
            </button>
            <p v-if="!matches.length" class="text-sm text-muted-foreground">
                No matches.
            </p>
        </div>
        <p
            v-if="error"
            :id="`${id}-error`"
            class="text-sm text-vermilion"
            role="alert"
        >
            {{ error }}
        </p>
    </fieldset>
</template>
