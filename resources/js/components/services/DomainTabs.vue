<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    tabs: { label: string; href: string; active: boolean }[];
    label: string;
}>();
</script>

<template>
    <nav
        :aria-label="label"
        class="scrollbar-none flex w-fit max-w-full gap-1 overflow-x-auto rounded-full border border-border bg-card/70 p-1"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.href"
            :href="tab.href"
            :aria-current="tab.active ? 'page' : undefined"
            class="inline-flex min-h-9 shrink-0 items-center rounded-full px-4 text-sm font-medium transition"
            :class="
                tab.active
                    ? 'bg-primary text-primary-foreground'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
</template>
