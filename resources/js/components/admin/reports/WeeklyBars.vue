<script setup lang="ts">
/*
 * Weekly bar chart in plain SVG (no chart library): stacked or side-by-side series with a
 * legend, value tooltips and a visually hidden table as the accessible equivalent.
 */
import { computed } from 'vue';

export type BarSeries = {
    label: string;
    values: number[];
    /** CSS colour, e.g. 'var(--primary)'. */
    color: string;
};

const props = withDefaults(
    defineProps<{
        weeks: string[];
        series: BarSeries[];
        label: string;
        stacked?: boolean;
        format?: (value: number) => string;
        height?: number;
    }>(),
    {
        stacked: true,
        format: (value: number) => value.toLocaleString('en-IN'),
        height: 200,
    },
);

const width = 640;
const padBottom = 22;
const padTop = 16;

const visible = computed(() =>
    props.series.filter((s) => s.values.some((v) => v > 0)),
);

const max = computed(() => {
    const values = props.weeks.map((_, index) =>
        props.stacked
            ? visible.value.reduce((sum, s) => sum + (s.values[index] ?? 0), 0)
            : Math.max(0, ...visible.value.map((s) => s.values[index] ?? 0)),
    );

    return Math.max(1, ...values);
});

const slot = computed(() => width / Math.max(1, props.weeks.length));
const groupWidth = computed(() => Math.max(4, slot.value * 0.68));
const labelEvery = computed(() => Math.ceil(props.weeks.length / 12));
const usable = computed(() => props.height - padBottom - padTop);

const bars = computed(() =>
    props.weeks.flatMap((week, index) => {
        const x0 = index * slot.value + (slot.value - groupWidth.value) / 2;
        let stackTop = props.height - padBottom;

        return visible.value.map((s, seriesIndex) => {
            const value = s.values[index] ?? 0;
            const h =
                value === 0
                    ? 0
                    : Math.max(2, (value / max.value) * usable.value);

            if (props.stacked) {
                stackTop -= h;

                return {
                    key: `${index}-${seriesIndex}`,
                    x: x0,
                    y: stackTop,
                    w: groupWidth.value,
                    h,
                    color: s.color,
                    title: `${week}: ${s.label} ${props.format(value)}`,
                };
            }

            const w = groupWidth.value / visible.value.length;

            return {
                key: `${index}-${seriesIndex}`,
                x: x0 + seriesIndex * w,
                y: props.height - padBottom - h,
                w: Math.max(2, w - 1),
                h,
                color: s.color,
                title: `${week}: ${s.label} ${props.format(value)}`,
            };
        });
    }),
);

const totals = computed(() =>
    visible.value.map((s) => ({
        label: s.label,
        color: s.color,
        total: s.values.reduce((sum, v) => sum + v, 0),
    })),
);
</script>

<template>
    <figure class="grid gap-3">
        <figcaption class="sr-only">{{ label }}</figcaption>
        <p
            v-if="!visible.length"
            class="grid h-40 place-items-center rounded-xl border border-dashed border-border text-sm text-muted-foreground"
        >
            No data in this range.
        </p>
        <template v-else>
            <svg
                :viewBox="`0 0 ${width} ${height}`"
                class="w-full"
                :style="{ height: `${height}px` }"
                role="img"
                :aria-label="`${label}. ${totals.map((t) => `${t.label}: ${format(t.total)}`).join('; ')}`"
                preserveAspectRatio="none"
            >
                <line
                    v-for="fraction in [0.5, 1]"
                    :key="fraction"
                    :x1="0"
                    :x2="width"
                    :y1="height - padBottom - usable * fraction"
                    :y2="height - padBottom - usable * fraction"
                    class="stroke-border/50"
                    stroke-dasharray="3 4"
                    stroke-width="1"
                />
                <line
                    :x1="0"
                    :x2="width"
                    :y1="height - padBottom"
                    :y2="height - padBottom"
                    class="stroke-border"
                    stroke-width="1"
                />
                <rect
                    v-for="bar in bars"
                    :key="bar.key"
                    :x="bar.x"
                    :y="bar.y"
                    :width="bar.w"
                    :height="bar.h"
                    rx="2"
                    :style="{ fill: bar.color }"
                >
                    <title>{{ bar.title }}</title>
                </rect>
                <template v-for="(week, index) in weeks" :key="week">
                    <text
                        v-if="index % labelEvery === 0"
                        :x="index * slot + slot / 2"
                        :y="height - 6"
                        text-anchor="middle"
                        font-size="10"
                        class="fill-muted-foreground"
                    >
                        {{ week }}
                    </text>
                </template>
            </svg>
            <p class="text-[11px] text-muted-foreground">
                Top line = {{ format(max) }} per week. Hover a bar for its
                value.
            </p>
            <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                <li
                    v-for="total in totals"
                    :key="total.label"
                    class="inline-flex items-center gap-1.5"
                >
                    <span
                        class="size-2.5 rounded-sm"
                        :style="{ background: total.color }"
                        aria-hidden="true"
                    />
                    <span class="text-muted-foreground">{{ total.label }}</span>
                    <span class="font-semibold tabular-nums">{{
                        format(total.total)
                    }}</span>
                </li>
            </ul>
        </template>
        <table class="sr-only">
            <caption>
                {{
                    label
                }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">Week of</th>
                    <th v-for="s in series" :key="s.label" scope="col">
                        {{ s.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(week, index) in weeks" :key="week">
                    <td>{{ week }}</td>
                    <td v-for="s in series" :key="s.label">
                        {{ format(s.values[index] ?? 0) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </figure>
</template>
