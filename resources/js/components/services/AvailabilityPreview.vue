<script setup lang="ts">
import { CalendarDays } from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { ProviderAvailabilityPreview } from '@/types/services';

/**
 * Two-week preview of open windows built from the provider's published slots. Days without
 * open slots are shown as "on request" rather than hidden, so the strip reads as a calendar.
 */
const props = defineProps<{ availability: ProviderAvailabilityPreview }>();

const { t } = useTrans();
const { date } = useFormat();

const windows = ['morning', 'afternoon', 'evening'] as const;

const days = computed(() => {
    const open = new Map(props.availability.days.map((d) => [d.date, d]));
    const today = new Date(
        new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(
            new Date(),
        ) + 'T12:00:00+05:30',
    );

    return Array.from({ length: 14 }, (_, offset) => {
        const day = new Date(today.getTime() + offset * 86_400_000);
        const iso = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Kolkata',
        }).format(day);

        return { iso, windows: open.get(iso)?.windows ?? [] };
    });
});

const windowLabel = (window: (typeof windows)[number]) =>
    ({
        morning: t('Morning'),
        afternoon: t('Afternoon'),
        evening: t('Evening'),
    })[window];

const leadNote = computed(() =>
    props.availability.lead_hours >= 48
        ? t('Open times start :days days ahead because of preparation time.', {
              days: Math.ceil(props.availability.lead_hours / 24),
          })
        : props.availability.lead_hours >= 24
          ? t('Open times start a day ahead because of preparation time.')
          : props.availability.lead_hours > 0
            ? t(
                  'Open times start :hours hours ahead because of preparation time.',
                  { hours: props.availability.lead_hours },
              )
            : null,
);
</script>

<template>
    <div class="flex flex-col gap-3">
        <ol
            class="grid grid-cols-7 gap-1.5 sm:gap-2"
            :aria-label="t('Open times in the next two weeks')"
        >
            <li
                v-for="day in days"
                :key="day.iso"
                class="flex flex-col items-center gap-1 rounded-xl border p-1.5 text-center sm:p-2"
                :class="
                    day.windows.length
                        ? 'border-success/35 bg-success/6'
                        : 'border-border bg-card/40'
                "
            >
                <span
                    class="text-[10px] font-semibold tracking-wide text-muted-foreground uppercase"
                    >{{ date(day.iso, { weekday: 'short' }) }}</span
                >
                <span class="text-sm leading-none font-semibold">{{
                    date(day.iso, { day: 'numeric' })
                }}</span>
                <span class="flex gap-0.5" aria-hidden="true">
                    <span
                        v-for="window in windows"
                        :key="window"
                        class="size-1.5 rounded-full"
                        :class="
                            day.windows.includes(window)
                                ? 'bg-success'
                                : 'bg-muted-foreground/25'
                        "
                    />
                </span>
                <span class="sr-only">
                    {{
                        date(day.iso, {
                            weekday: 'long',
                            day: 'numeric',
                            month: 'long',
                        })
                    }}:
                    {{
                        day.windows.length
                            ? day.windows.map(windowLabel).join(', ')
                            : t('No open times — on request')
                    }}
                </span>
            </li>
        </ol>
        <p
            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span class="inline-flex items-center gap-1.5">
                <CalendarDays class="size-3.5" aria-hidden="true" />
                {{ t('Dots show morning, afternoon and evening.') }}
            </span>
            <span v-if="leadNote">{{ leadNote }}</span>
        </p>
        <p class="text-xs text-muted-foreground">
            {{
                t(
                    'Open times are hints from the provider’s calendar. Your exact time is confirmed in the offer before you pay.',
                )
            }}
        </p>
    </div>
</template>
