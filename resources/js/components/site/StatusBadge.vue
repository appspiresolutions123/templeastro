<script setup lang="ts">
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import type { Tone } from '@/types/domain';

const props = withDefaults(
    defineProps<{
        tone?: Tone | string;
        label: string;
        dot?: boolean;
        class?: string;
    }>(),
    { tone: 'info', dot: true, class: '' },
);

const styles: Record<string, string> = {
    success: 'bg-success/12 text-success ring-success/30',
    action: 'bg-gold/14 text-gold-strong ring-gold/35',
    info: 'bg-primary/12 text-info ring-primary/30',
    danger: 'bg-vermilion/12 text-vermilion ring-vermilion/35',
    warning: 'bg-warning/12 text-warning ring-warning/30',
    muted: 'bg-muted text-muted-foreground ring-border',
};

const dotStyles: Record<string, string> = {
    success: 'bg-success',
    action: 'bg-gold',
    info: 'bg-primary',
    danger: 'bg-vermilion',
    warning: 'bg-warning',
    muted: 'bg-muted-foreground',
};

const classes = computed(() =>
    cn(
        'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
        styles[props.tone] ?? styles.info,
        props.class,
    ),
);
</script>

<template>
    <span :class="classes">
        <span
            v-if="dot"
            class="size-1.5 rounded-full"
            :class="dotStyles[tone] ?? dotStyles.info"
            aria-hidden="true"
        />
        {{ label }}
    </span>
</template>
