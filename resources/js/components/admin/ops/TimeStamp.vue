<script setup lang="ts">
/*
 * Absolute timestamp (IST) with a relative hint, rendered in a <time> element.
 */
import { useFormat } from '@/composables/useFormat';

withDefaults(
    defineProps<{
        value: string | null | undefined;
        relative?: boolean;
        timezone?: string;
    }>(),
    {
        relative: true,
        timezone: 'Asia/Kolkata',
    },
);

const { dateTime, relative: rel, zoneLabel } = useFormat();
</script>

<template>
    <time v-if="value" :datetime="value" class="whitespace-nowrap">
        {{ dateTime(value, timezone) }} {{ zoneLabel(timezone) }}
        <span v-if="relative" class="block text-xs text-muted-foreground">{{
            rel(value)
        }}</span>
    </time>
    <span v-else class="text-muted-foreground">—</span>
</template>
