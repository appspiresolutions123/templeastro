<script setup lang="ts">
import { ExternalLink as ExternalIcon } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

/**
 * Link that leaves Temple Astro. Always labelled as external and opened safely.
 */
defineProps<{ href: string; label: string; description?: string }>();

const { t } = useTrans();
</script>

<template>
    <a
        :href="href"
        target="_blank"
        rel="noopener noreferrer nofollow"
        class="group inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 text-sm font-medium transition hover:border-primary/50 focus-visible:ring-4 focus-visible:ring-primary/25 focus-visible:outline-none"
    >
        <span class="min-w-0">
            <span class="block">{{ label }}</span>
            <span
                v-if="description"
                class="block text-xs font-normal text-muted-foreground"
                >{{ description }}</span
            >
        </span>
        <span
            class="ml-auto inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground"
        >
            <ExternalIcon class="size-3" aria-hidden="true" />
            {{ t('External') }}
        </span>
        <span class="sr-only"
            >({{ t('opens an external website in a new tab') }})</span
        >
    </a>
</template>
