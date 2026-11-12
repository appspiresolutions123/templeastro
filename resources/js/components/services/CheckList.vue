<script setup lang="ts">
import { Check, Circle, X } from '@lucide/vue';

withDefaults(
    defineProps<{
        items: string[];
        variant?: 'include' | 'exclude' | 'neutral';
    }>(),
    { variant: 'include' },
);
</script>

<template>
    <ul class="flex flex-col gap-2.5">
        <li
            v-for="item in items"
            :key="item"
            class="flex items-start gap-2.5 text-sm"
        >
            <span
                class="mt-0.5 grid size-5 shrink-0 grid-cols-1 place-items-center rounded-full"
                :class="{
                    'bg-success/15 text-success': variant === 'include',
                    'bg-vermilion/12 text-vermilion': variant === 'exclude',
                    'bg-muted text-muted-foreground': variant === 'neutral',
                }"
                aria-hidden="true"
            >
                <Check v-if="variant === 'include'" class="size-3" />
                <X v-else-if="variant === 'exclude'" class="size-3" />
                <Circle v-else class="size-2" />
            </span>
            <span class="text-foreground/90">{{ item }}</span>
        </li>
    </ul>
</template>
