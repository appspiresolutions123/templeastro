<script setup lang="ts">
import { ChevronLeft, ChevronRight, Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { show as panchangamShow } from '@/routes/panchangam';
import type { DateRange, PanchangamMonth } from '@/types/public';

/**
 * Month calendar for a city: the tithi of each published day and the festivals on it, each
 * day linking to its full Panchangam page. Unpublished days stay blank — nothing is estimated.
 */
const props = defineProps<{
    month: PanchangamMonth;
    citySlug: string;
    selected: string;
    today: string;
    range: DateRange;
}>();

const emit = defineEmits<{ go: [date: string] }>();

const { t, locale } = useTrans();
const { date } = useFormat();

const label = computed(() =>
    date(`${props.month.month}-01`, { month: 'long', year: 'numeric' }),
);

const cells = computed(() => {
    const first = props.month.days[0]?.date ?? `${props.month.month}-01`;
    const weekday = new Date(`${first}T12:00:00Z`).getUTCDay();
    const offset = (weekday + 6) % 7;

    return [...Array.from({ length: offset }, () => null), ...props.month.days];
});

const weekdays = computed(() =>
    Array.from({ length: 7 }, (_, i) =>
        date(`2024-01-0${i + 1}`, { weekday: 'short' }),
    ),
);

const shiftMonth = (delta: number) => {
    const [year, month] = props.month.month.split('-').map(Number);
    const target = new Date(Date.UTC(year, month - 1 + delta, 1));

    return `${target.getUTCFullYear()}-${String(target.getUTCMonth() + 1).padStart(2, '0')}-01`;
};

const prevMonth = computed(() => {
    const target = shiftMonth(-1);
    const lastOfPrev = new Date(`${props.month.month}-01T12:00:00Z`);
    lastOfPrev.setUTCDate(0);
    const end = lastOfPrev.toISOString().slice(0, 10);

    return !props.range.from || end >= props.range.from
        ? props.range.from && target < props.range.from
            ? props.range.from
            : target
        : null;
});

const nextMonth = computed(() => {
    const target = shiftMonth(1);

    return !props.range.to || target <= props.range.to ? target : null;
});

const href = (day: string) =>
    panchangamShow.url({
        locale: locale.value,
        city: props.citySlug,
        date: day,
    });

type Day = PanchangamMonth['days'][number];

/** A festival day (not just inside a long observance period such as a holy month). */
const isFestival = (cell: Day) => cell.festivals.some((f) => !f.period);
const sortedFestivals = (cell: Day) =>
    [...cell.festivals].sort((a, b) => Number(a.period) - Number(b.period));

const published = computed(
    () => props.month.days.filter((day) => day.tithi).length,
);
</script>

<template>
    <section
        aria-labelledby="month-heading"
        class="rounded-2xl border border-border bg-card p-4 sm:p-5"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 id="month-heading" class="text-xl font-bold">
                    {{ t('Month view') }} · {{ label }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Tithi at sunrise for each day, with festivals. Tap a day for full details.',
                        )
                    }}
                </p>
            </div>
            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    class="grid size-10 place-items-center rounded-full border border-border bg-card transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-40"
                    :disabled="!prevMonth"
                    :aria-label="t('Previous month')"
                    @click="prevMonth && emit('go', prevMonth)"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="grid size-10 place-items-center rounded-full border border-border bg-card transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-40"
                    :disabled="!nextMonth"
                    :aria-label="t('Next month')"
                    @click="nextMonth && emit('go', nextMonth)"
                >
                    <ChevronRight class="size-4" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div
            class="mt-4 grid grid-cols-7 gap-1 text-center sm:gap-1.5"
            role="presentation"
        >
            <span
                v-for="weekday in weekdays"
                :key="weekday"
                class="pb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                aria-hidden="true"
                >{{ weekday }}</span
            >
        </div>
        <ol class="grid grid-cols-7 gap-1 sm:gap-1.5" :aria-label="label">
            <template
                v-for="(cell, index) in cells"
                :key="cell?.date ?? `blank-${index}`"
            >
                <li v-if="!cell" aria-hidden="true" />
                <li v-else class="min-w-0">
                    <a
                        :href="href(cell.date)"
                        @click.prevent="emit('go', cell.date)"
                        class="flex h-full min-h-16 flex-col items-start gap-0.5 overflow-hidden rounded-lg border p-1 text-left transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none sm:min-h-24 sm:p-2"
                        :class="[
                            cell.date === selected
                                ? 'border-gold/70 bg-gold/10'
                                : isFestival(cell)
                                  ? 'border-vermilion/30 bg-vermilion/5'
                                  : 'border-border bg-background/40',
                        ]"
                        :aria-current="
                            cell.date === selected ? 'date' : undefined
                        "
                    >
                        <span
                            class="flex w-full items-center justify-between gap-1"
                        >
                            <span
                                class="text-sm font-semibold"
                                :class="
                                    cell.date === today
                                        ? 'grid size-6 place-items-center rounded-full bg-primary text-primary-foreground'
                                        : ''
                                "
                                >{{ Number(cell.date.slice(8, 10)) }}</span
                            >
                            <Sparkles
                                v-if="isFestival(cell)"
                                class="size-3 shrink-0 text-vermilion"
                                aria-hidden="true"
                            />
                        </span>
                        <span
                            v-if="cell.tithi"
                            class="w-full truncate text-[10px] leading-tight text-muted-foreground sm:line-clamp-2 sm:text-xs sm:whitespace-normal"
                            >{{ cell.tithi }}</span
                        >
                        <span
                            v-for="festival in sortedFestivals(cell).slice(
                                0,
                                1,
                            )"
                            :key="festival.slug"
                            class="hidden w-full truncate text-[11px] font-medium sm:block"
                            :class="
                                festival.period
                                    ? 'text-gold/80'
                                    : 'text-vermilion'
                            "
                            >{{ festival.name }}</span
                        >
                        <span class="sr-only">
                            {{
                                date(cell.date, {
                                    weekday: 'long',
                                    day: 'numeric',
                                    month: 'long',
                                })
                            }}.
                            {{
                                cell.tithi
                                    ? `${t('Tithi')}: ${cell.paksha ?? ''} ${cell.tithi}.`
                                    : t('No reviewed record for this date yet')
                            }}
                            {{ cell.festivals.map((f) => f.name).join(', ') }}
                        </span>
                    </a>
                </li>
            </template>
        </ol>
        <p
            class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span class="inline-flex items-center gap-1.5"
                ><Sparkles class="size-3 text-vermilion" aria-hidden="true" />
                {{ t('Festival') }}</span
            >
            <span class="inline-flex items-center gap-1.5"
                ><span
                    class="size-2 rounded-full bg-gold/80"
                    aria-hidden="true"
                />
                {{ t('Observance period') }}</span
            >
            <span>{{
                t(':count of :total days published for this city', {
                    count: published,
                    total: month.days.length,
                })
            }}</span>
        </p>
    </section>
</template>
