<script setup lang="ts">
/*
 * Segmented status tabs for partner lists. Each tab is a link (shareable, keeps filters) with an optional count.
 * Counts are highlighted only on tabs marked `urgent`, so attention goes where action is needed.
 */
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';

defineProps<{
    label: string;
    tabs: {
        key: string;
        label: string;
        href: string;
        active: boolean;
        count?: number | null;
        urgent?: boolean;
    }[];
}>();

const nav = ref<HTMLElement | null>(null);

/* Keep the active tab visible when the strip scrolls on phones. */
onMounted(() =>
    nav.value
        ?.querySelector('[aria-current="page"]')
        ?.scrollIntoView({ block: 'nearest', inline: 'nearest' }),
);
</script>

<template>
    <nav
        ref="nav"
        :aria-label="label"
        class="-mx-4 scrollbar-none overflow-x-auto px-4 md:mx-0 md:px-0"
    >
        <div
            class="inline-flex min-w-max gap-1 rounded-xl border border-border bg-card/70 p-1"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="tab.href"
                preserve-scroll
                class="inline-flex min-h-9 items-center gap-2 rounded-lg px-3.5 text-sm font-medium whitespace-nowrap transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                :class="
                    tab.active
                        ? 'bg-primary/20 text-foreground shadow-sm ring-1 ring-primary/40'
                        : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                "
                :aria-current="tab.active ? 'page' : undefined"
            >
                {{ tab.label }}
                <span
                    v-if="tab.count !== undefined && tab.count !== null"
                    class="min-w-5 rounded-full px-1.5 text-center text-xs tabular-nums"
                    :class="
                        tab.urgent && tab.count > 0
                            ? 'bg-gold/20 text-gold'
                            : 'bg-muted text-muted-foreground'
                    "
                    >{{ tab.count }}</span
                >
            </Link>
        </div>
    </nav>
</template>
