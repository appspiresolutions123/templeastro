<script setup lang="ts">
import {
    AlertTriangle,
    CheckCircle2,
    Info,
    ShieldAlert,
    Sparkles,
} from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        tone?: 'info' | 'warning' | 'danger' | 'success' | 'gold';
        title?: string;
        class?: string;
    }>(),
    { tone: 'info', title: '', class: '' },
);

const config = computed(
    () =>
        ({
            info: {
                icon: Info,
                box: 'border-primary/30 bg-primary/8',
                icon_c: 'text-info',
            },
            warning: {
                icon: AlertTriangle,
                box: 'border-warning/35 bg-warning/8',
                icon_c: 'text-warning',
            },
            danger: {
                icon: ShieldAlert,
                box: 'border-vermilion/40 bg-vermilion/8',
                icon_c: 'text-vermilion',
            },
            success: {
                icon: CheckCircle2,
                box: 'border-success/35 bg-success/8',
                icon_c: 'text-success',
            },
            gold: {
                icon: Sparkles,
                box: 'border-gold/35 bg-gold/8',
                icon_c: 'text-gold',
            },
        })[props.tone],
);
</script>

<template>
    <div
        :class="
            cn(
                'flex gap-3 rounded-xl border p-4 text-sm',
                config.box,
                props.class,
            )
        "
        :role="tone === 'danger' || tone === 'warning' ? 'alert' : 'note'"
    >
        <component
            :is="config.icon"
            class="mt-0.5 size-5 shrink-0"
            :class="config.icon_c"
            aria-hidden="true"
        />
        <div class="min-w-0 space-y-1">
            <p v-if="title" class="font-semibold text-foreground">
                {{ title }}
            </p>
            <div
                class="text-muted-foreground [&_a]:font-medium [&_a]:text-foreground [&_a]:underline"
            >
                <slot />
            </div>
        </div>
    </div>
</template>
