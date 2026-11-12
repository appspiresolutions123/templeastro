<script setup lang="ts">
import { useFormat } from '@/composables/useFormat';
import type { TimelineEvent } from '@/types/domain';

defineProps<{ events: TimelineEvent[]; showInternal?: boolean }>();

const { dateTime } = useFormat();

const dot: Record<string, string> = {
    success: 'bg-success ring-success/30',
    action: 'bg-gold ring-gold/30',
    info: 'bg-primary ring-primary/30',
    danger: 'bg-vermilion ring-vermilion/30',
    muted: 'bg-muted-foreground ring-border',
    warning: 'bg-warning ring-warning/30',
};
</script>

<template>
    <ol class="relative space-y-5 border-l border-border pl-6">
        <li
            v-for="event in events.filter(
                (e) => showInternal || e.visibility === 'public',
            )"
            :key="event.id"
            class="relative"
        >
            <span
                class="absolute top-1.5 -left-[1.95rem] size-3 rounded-full ring-4"
                :class="dot[event.tone] ?? dot.info"
                aria-hidden="true"
            />
            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                <p class="font-medium">{{ event.label }}</p>
                <span
                    v-if="event.visibility === 'internal'"
                    class="rounded bg-warning/15 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-warning uppercase"
                    >Internal</span
                >
                <time
                    class="text-xs text-muted-foreground"
                    :datetime="event.created_at ?? undefined"
                >
                    {{ dateTime(event.created_at) }}
                </time>
            </div>
            <p v-if="event.message" class="mt-1 text-sm text-muted-foreground">
                {{ event.message }}
            </p>
            <p
                v-if="event.actor"
                class="mt-0.5 text-xs text-muted-foreground/80"
            >
                {{ event.actor }}
            </p>
        </li>
    </ol>
</template>
