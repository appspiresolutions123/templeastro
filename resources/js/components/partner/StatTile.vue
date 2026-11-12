<script setup lang="ts">
/*
 * Dashboard figure that links to the list behind it. `urgent` tiles with a value draw attention.
 */
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        label: string;
        value: number;
        href: string;
        icon: Component;
        urgent?: boolean;
        hint?: string;
    }>(),
    { urgent: false, hint: '' },
);
</script>

<template>
    <Link
        :href="href"
        class="group relative flex flex-col gap-3 overflow-hidden rounded-2xl border bg-card p-4 transition hover:-translate-y-0.5 hover:border-primary/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        :class="urgent && value > 0 ? 'border-gold/40' : 'border-border'"
    >
        <div class="flex items-center justify-between gap-2">
            <span
                class="grid size-9 place-items-center rounded-xl"
                :class="
                    urgent && value > 0
                        ? 'bg-gold/15 text-gold'
                        : 'bg-primary/15 text-info'
                "
            >
                <component :is="icon" class="size-4.5" aria-hidden="true" />
            </span>
            <span
                v-if="urgent && value > 0"
                class="size-2 animate-pulse rounded-full bg-gold"
                aria-hidden="true"
            />
        </div>
        <div>
            <p class="text-2xl font-bold tabular-nums">{{ value }}</p>
            <p class="mt-0.5 text-xs leading-snug text-muted-foreground">
                {{ label }}
            </p>
            <p v-if="hint" class="mt-1 text-[11px] text-muted-foreground/80">
                {{ hint }}
            </p>
        </div>
    </Link>
</template>
