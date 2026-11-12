<script setup lang="ts" generic="T extends string | null">
import { cn } from '@/lib/utils';
import type { FilterTab } from './filters';

/**
 * Segmented status tabs with counts. `attention` highlights a non-zero count in gold
 * (for example bookings that need the devotee's action).
 */

const props = withDefaults(
    defineProps<{
        items: FilterTab<T>[];
        modelValue: T;
        label: string;
        size?: 'md' | 'sm';
        class?: string;
    }>(),
    { size: 'md', class: '' },
);

const emit = defineEmits<{ select: [value: T] }>();
</script>

<template>
    <div
        :class="
            cn(
                '-mx-4 scrollbar-none overflow-x-auto px-4 sm:mx-0 sm:px-0',
                props.class,
            )
        "
    >
        <div
            role="group"
            :aria-label="label"
            class="inline-flex min-w-max gap-1 rounded-2xl border border-border bg-card/60 p-1"
        >
            <button
                v-for="item in items"
                :key="String(item.value)"
                type="button"
                class="inline-flex shrink-0 items-center gap-2 rounded-xl font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                :class="[
                    size === 'sm'
                        ? 'min-h-9 px-3 text-sm'
                        : 'min-h-10 px-3.5 text-sm',
                    modelValue === item.value
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                ]"
                :aria-pressed="modelValue === item.value"
                @click="emit('select', item.value)"
            >
                {{ item.label }}
                <span
                    v-if="item.count !== undefined"
                    class="min-w-5 rounded-full px-1.5 text-center text-xs leading-5 tabular-nums"
                    :class="
                        modelValue === item.value
                            ? 'bg-primary-foreground/20'
                            : item.attention && item.count > 0
                              ? 'bg-gold/20 text-gold'
                              : 'bg-muted text-muted-foreground'
                    "
                    >{{ item.count }}</span
                >
            </button>
        </div>
    </div>
</template>
