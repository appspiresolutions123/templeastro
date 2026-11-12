<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        hint?: string;
        icon?: Component;
        tone?: 'blue' | 'gold' | 'red' | 'green';
        href?: string;
    }>(),
    { hint: '', icon: undefined, tone: 'blue', href: undefined },
);

const tones = {
    blue: 'from-primary/25 text-info',
    gold: 'from-gold/25 text-gold',
    red: 'from-vermilion/25 text-vermilion',
    green: 'from-success/25 text-success',
};
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="group relative overflow-hidden rounded-2xl border border-border bg-card p-4 transition"
        :class="
            href
                ? 'hover:-translate-y-0.5 hover:border-primary/40 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none'
                : ''
        "
    >
        <div
            class="pointer-events-none absolute -top-10 -right-10 size-32 rounded-full bg-gradient-to-br to-transparent blur-2xl"
            :class="tones[tone]"
            aria-hidden="true"
        />
        <div class="relative flex items-start justify-between gap-3">
            <div>
                <p class="text-sm text-muted-foreground">{{ label }}</p>
                <p class="mt-1 text-2xl font-bold tracking-tight tabular-nums">
                    {{ value }}
                </p>
                <p v-if="hint" class="mt-1 text-xs text-muted-foreground">
                    {{ hint }}
                </p>
            </div>
            <span
                v-if="icon"
                class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br to-transparent ring-1 ring-border"
                :class="tones[tone]"
            >
                <component :is="icon" class="size-5" aria-hidden="true" />
            </span>
        </div>
    </component>
</template>
