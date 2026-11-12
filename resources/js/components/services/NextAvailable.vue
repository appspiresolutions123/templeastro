<script setup lang="ts">
import { CalendarCheck } from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { AvailabilityHint } from '@/types/services';

/**
 * "Next open: Thu 14 Nov · Morning" from a real open slot. Shows an honest fallback when the
 * provider has published no open slots — operations still arranges a time on request.
 */
const props = withDefaults(
    defineProps<{
        hint: AvailabilityHint | null | undefined;
        size?: 'sm' | 'md';
        showEmpty?: boolean;
    }>(),
    { size: 'sm', showEmpty: true },
);

const { t } = useTrans();
const { date } = useFormat();

const windowLabel = computed(
    () =>
        ({
            morning: t('Morning'),
            afternoon: t('Afternoon'),
            evening: t('Evening'),
        })[props.hint?.window ?? 'morning'],
);
const label = computed(() =>
    props.hint
        ? `${date(props.hint.date, { weekday: 'short', day: 'numeric', month: 'short' })} · ${windowLabel.value}`
        : null,
);
</script>

<template>
    <p
        v-if="hint || showEmpty"
        class="inline-flex items-start gap-1.5"
        :class="size === 'sm' ? 'text-xs' : 'text-sm'"
    >
        <CalendarCheck
            class="mt-px shrink-0"
            :class="[
                size === 'sm' ? 'size-3.5' : 'size-4',
                hint ? 'text-success' : 'text-muted-foreground',
            ]"
            aria-hidden="true"
        />
        <span v-if="hint">
            <span class="text-muted-foreground">{{ t('Next open') }}:</span>
            {{ ' '
            }}<span class="font-medium text-foreground">{{ label }}</span>
        </span>
        <span v-else class="text-muted-foreground">{{
            t('Times arranged on request')
        }}</span>
    </p>
</template>
