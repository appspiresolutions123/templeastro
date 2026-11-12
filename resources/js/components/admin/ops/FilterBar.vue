<script setup lang="ts">
/*
 * Responsive filter row: wraps controls and offers Apply / Clear.
 * The page owns the filter state (see useQueryFilters).
 */
import { Button } from '@/components/ui/button';

defineProps<{ dirty?: boolean; label?: string }>();
const emit = defineEmits<{ apply: []; clear: [] }>();
</script>

<template>
    <form
        role="search"
        :aria-label="label ?? 'Filters'"
        class="flex flex-col gap-3 rounded-2xl border border-border bg-card/60 p-4 sm:flex-row sm:flex-wrap sm:items-end"
        @submit.prevent="emit('apply')"
    >
        <slot />
        <div class="flex gap-2 sm:ml-auto">
            <Button type="submit" size="sm" class="min-h-9">Apply</Button>
            <Button
                v-if="dirty"
                type="button"
                size="sm"
                variant="ghost"
                class="min-h-9"
                @click="emit('clear')"
                >Clear</Button
            >
        </div>
    </form>
</template>
