<script setup lang="ts">
import { Search, X } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { ref, watch } from 'vue';
import { cn } from '@/lib/utils';
import { useTrans } from '@/composables/useTrans';

/**
 * Search box for account lists: emits `search` after the devotee pauses typing,
 * on Enter, or when cleared. `modelValue` is the value currently applied server-side.
 */
const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        label: string;
        placeholder?: string;
        id?: string;
        class?: string;
    }>(),
    { placeholder: '', id: 'list-search', class: '' },
);

const emit = defineEmits<{ search: [value: string] }>();

const { t } = useTrans();
const term = ref(props.modelValue ?? '');

watch(
    () => props.modelValue,
    (value) => {
        if ((value ?? '') !== term.value.trim()) {
            term.value = value ?? '';
        }
    },
);

const submit = () => {
    if (term.value.trim() !== (props.modelValue ?? '')) {
        emit('search', term.value.trim());
    }
};

watchDebounced(term, submit, { debounce: 400 });

const clear = () => {
    term.value = '';
    submit();
};
</script>

<template>
    <div :class="cn('relative min-w-0', props.class)" role="search">
        <label :for="id" class="sr-only">{{ label }}</label>
        <Search
            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
        <input
            :id="id"
            v-model="term"
            type="search"
            enterkeyhint="search"
            autocomplete="off"
            maxlength="80"
            :placeholder="placeholder || label"
            class="h-11 w-full rounded-xl border border-input bg-background pr-10 pl-10 text-base shadow-xs transition outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30 [&::-webkit-search-cancel-button]:appearance-none"
            @keydown.enter.prevent="submit"
        />
        <button
            v-if="term"
            type="button"
            class="absolute top-1/2 right-1.5 grid size-8 -translate-y-1/2 place-items-center rounded-lg text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :aria-label="t('Clear search')"
            @click="clear"
        >
            <X class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
