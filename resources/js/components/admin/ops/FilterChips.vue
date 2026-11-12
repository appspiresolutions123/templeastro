<script setup lang="ts">
/*
 * Chip links for quick views / status groups. Each option carries its own href so filters stay shareable.
 */
import { Link } from '@inertiajs/vue3';

defineProps<{
    options: {
        key: string;
        label: string;
        href: string;
        active: boolean;
        count?: number | null;
    }[];
    label: string;
}>();
</script>

<template>
    <nav
        :aria-label="label"
        class="-mx-1 scrollbar-none flex gap-2 overflow-x-auto px-1 pb-1"
    >
        <Link
            v-for="option in options"
            :key="option.key"
            :href="option.href"
            preserve-scroll
            class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 text-sm transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            :class="
                option.active
                    ? 'border-primary/50 bg-primary/15 font-medium text-foreground'
                    : 'border-border text-muted-foreground hover:border-primary/30 hover:text-foreground'
            "
            :aria-current="option.active ? 'page' : undefined"
        >
            {{ option.label }}
            <span
                v-if="option.count !== undefined && option.count !== null"
                class="rounded-full bg-muted px-1.5 text-xs tabular-nums"
                >{{ option.count }}</span
            >
        </Link>
    </nav>
</template>
