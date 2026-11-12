<script setup lang="ts">
/*
 * Filter row for partner lists: a search box (slot `search`) always visible, other filters
 * inline on wide screens and behind a "Filters" toggle on phones, plus "Clear filters".
 */
import { SlidersHorizontal, X } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';

withDefaults(defineProps<{ active?: number; label: string }>(), {
    active: 0,
});
const emit = defineEmits<{ clear: [] }>();

const { t } = useTrans();
const expanded = ref(false);
</script>

<template>
    <div
        role="search"
        :aria-label="label"
        class="flex flex-col gap-3 rounded-2xl border border-border bg-card/60 p-3 lg:flex-row lg:flex-wrap lg:items-end"
    >
        <div v-if="$slots.search" class="flex gap-2 lg:min-w-64 lg:flex-1">
            <div class="min-w-0 flex-1"><slot name="search" /></div>
            <Button
                v-if="$slots.default"
                type="button"
                variant="outline"
                class="h-9 lg:hidden"
                :aria-expanded="expanded"
                @click="expanded = !expanded"
            >
                <SlidersHorizontal aria-hidden="true" />
                <span class="sr-only sm:not-sr-only">{{ t('Filters') }}</span>
                <span
                    v-if="active"
                    class="rounded-full bg-primary px-1.5 text-xs text-primary-foreground tabular-nums"
                    >{{ active }}</span
                >
            </Button>
        </div>
        <div
            v-if="$slots.default"
            class="grid-cols-2 gap-3 sm:grid-cols-3 lg:flex lg:flex-wrap lg:items-end"
            :class="$slots.search && !expanded ? 'hidden' : 'grid'"
        >
            <slot />
        </div>
        <Button
            v-if="active"
            type="button"
            variant="ghost"
            size="sm"
            class="h-9 self-start text-muted-foreground lg:self-auto"
            @click="emit('clear')"
            ><X aria-hidden="true" /> {{ t('Clear filters') }}</Button
        >
    </div>
</template>
