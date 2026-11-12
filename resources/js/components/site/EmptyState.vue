<script setup lang="ts">
import { SearchX } from '@lucide/vue';
import type { Component } from 'vue';

withDefaults(
    defineProps<{ title: string; description?: string; icon?: Component }>(),
    { description: '', icon: () => SearchX },
);
</script>

<template>
    <div
        class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-card/40 px-6 py-14 text-center"
    >
        <span
            class="mb-4 grid size-14 place-items-center rounded-2xl bg-gradient-to-br from-primary/25 to-vermilion/15 ring-1 ring-primary/25"
        >
            <component :is="icon" class="size-6 text-gold" aria-hidden="true" />
        </span>
        <h3 class="text-lg font-semibold">{{ title }}</h3>
        <p
            v-if="description"
            class="mt-1.5 max-w-md text-sm text-muted-foreground"
        >
            {{ description }}
        </p>
        <div
            v-if="$slots.default"
            class="mt-5 flex flex-wrap justify-center gap-2"
        >
            <slot />
        </div>
    </div>
</template>
