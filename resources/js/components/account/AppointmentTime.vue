<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { windowLabels } from './helpers';

const props = withDefaults(
    defineProps<{
        start: string | null;
        timezone?: string;
        preferredDate?: string | null;
        preferredWindow?: string | null;
        showLocal?: boolean;
        hint?: boolean;
    }>(),
    {
        timezone: 'Asia/Kolkata',
        preferredDate: null,
        preferredWindow: null,
        showLocal: false,
        hint: true,
    },
);

const { t } = useTrans();
const { appointment, date } = useFormat();

const viewerZone = ref<string | null>(null);

onMounted(() => {
    viewerZone.value = Intl.DateTimeFormat().resolvedOptions().timeZone ?? null;
});

/* Offset in minutes of a zone at the appointment time (aliases such as Asia/Calcutta match Asia/Kolkata). */
const offsetAt = (instant: Date, timeZone: string) => {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone,
        hourCycle: 'h23',
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
        hour: 'numeric',
        minute: 'numeric',
    }).formatToParts(instant);
    const value = (type: string) =>
        Number(parts.find((part) => part.type === type)?.value ?? 0);

    return (
        (Date.UTC(
            value('year'),
            value('month') - 1,
            value('day'),
            value('hour'),
            value('minute'),
        ) -
            instant.getTime()) /
        60_000
    );
};

const localLine = computed(() => {
    if (!props.showLocal || !props.start || !viewerZone.value) {
        return null;
    }

    const instant = new Date(props.start);

    return Math.round(offsetAt(instant, viewerZone.value)) ===
        Math.round(offsetAt(instant, props.timezone))
        ? null
        : appointment(props.start, viewerZone.value);
});
</script>

<template>
    <span class="inline-flex flex-col">
        <template v-if="start">
            <time :datetime="start" class="font-medium">{{
                appointment(start, timezone)
            }}</time>
            <span v-if="localLine" class="text-xs text-muted-foreground">{{
                t('Your time: :time', { time: localLine })
            }}</span>
        </template>
        <template v-else-if="preferredDate">
            <span>
                {{ t('Preferred: :date', { date: date(preferredDate) }) }}
                <template v-if="preferredWindow">
                    ·
                    {{
                        t(windowLabels[preferredWindow] ?? preferredWindow)
                    }}</template
                >
            </span>
            <span v-if="hint" class="text-xs text-muted-foreground">{{
                t('Exact time confirmed in your offer')
            }}</span>
        </template>
        <span v-else class="text-muted-foreground">{{
            t('Time to be confirmed')
        }}</span>
    </span>
</template>
