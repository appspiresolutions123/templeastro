<script setup lang="ts">
import { BadgeCheck } from '@lucide/vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';

withDefaults(
    defineProps<{
        source?: string | null;
        reviewedAt?: string | null;
        reviewer?: string | null;
        label?: string;
    }>(),
    { source: null, reviewedAt: null, reviewer: null, label: '' },
);

const { t } = useTrans();
const { date } = useFormat();
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border border-border/70 bg-card/50 px-4 py-3 text-xs text-muted-foreground"
    >
        <span
            class="inline-flex items-center gap-1.5 font-medium text-foreground/90"
        >
            <BadgeCheck class="size-4 text-success" aria-hidden="true" />
            {{ label || t('Provenance') }}
        </span>
        <span v-if="source"
            >{{ t('Source') }}:
            <span class="text-foreground/80">{{ source }}</span></span
        >
        <span v-if="reviewedAt"
            >{{ t('Last reviewed') }}:
            <span class="text-foreground/80">{{ date(reviewedAt) }}</span></span
        >
        <span v-if="reviewer"
            >{{ t('Reviewer') }}:
            <span class="text-foreground/80">{{ reviewer }}</span></span
        >
        <slot />
    </div>
</template>
