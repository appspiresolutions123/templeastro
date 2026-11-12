<script setup lang="ts">
/*
 * Search box with a leading icon and a clear button.
 */
import { Search, X } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

const model = defineModel<string | number | null | undefined>({
    default: '',
});

defineProps<{ id: string; label: string; placeholder?: string }>();

const { t } = useTrans();
</script>

<template>
    <div class="relative">
        <label :for="id" class="sr-only">{{ label }}</label>
        <Search
            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
        <input
            :id="id"
            v-model="model"
            type="search"
            maxlength="80"
            autocomplete="off"
            :placeholder="placeholder ?? label"
            class="h-9 w-full min-w-0 rounded-md border border-input bg-input/30 pr-9 pl-9 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-search-cancel-button]:hidden"
        />
        <button
            v-if="model"
            type="button"
            class="absolute top-1/2 right-1.5 grid size-7 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
            :aria-label="t('Clear search')"
            @click="model = ''"
        >
            <X class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
