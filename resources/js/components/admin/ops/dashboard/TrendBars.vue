<script setup lang="ts">
/*
 * Hand-drawn SVG bar chart for daily request counts, with a visually hidden table
 * as the accessible equivalent. No chart library.
 */
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';

const props = defineProps<{
    points: { date: string; count: number }[];
    label: string;
}>();

const { date } = useFormat();

const width = 560;
const height = 160;
const padBottom = 22;
const padTop = 18;

const max = computed(() =>
    Math.max(1, ...props.points.map((point) => point.count)),
);
const total = computed(() =>
    props.points.reduce((sum, point) => sum + point.count, 0),
);
const slot = computed(() => width / Math.max(1, props.points.length));
const barWidth = computed(() => Math.max(6, slot.value * 0.58));

const bars = computed(() =>
    props.points.map((point, index) => {
        const usable = height - padBottom - padTop;
        const barHeight =
            point.count === 0
                ? 2
                : Math.max(4, (point.count / max.value) * usable);

        return {
            ...point,
            x: index * slot.value + (slot.value - barWidth.value) / 2,
            y: height - padBottom - barHeight,
            height: barHeight,
            isToday: index === props.points.length - 1,
            day: date(point.date, { day: 'numeric' }),
            showLabel: index % 2 === (props.points.length - 1) % 2,
        };
    }),
);
</script>

<template>
    <figure class="grid gap-3">
        <figcaption class="flex items-baseline justify-between gap-3">
            <span class="text-sm text-muted-foreground">{{ label }}</span>
            <span class="text-sm"
                ><span class="text-xl font-bold tabular-nums">{{ total }}</span>
                <span class="text-muted-foreground">in 14 days</span></span
            >
        </figcaption>
        <svg
            :viewBox="`0 0 ${width} ${height}`"
            class="h-40 w-full"
            role="img"
            :aria-label="`${label}: ${total} requests in the last 14 days, peak ${max} per day`"
            preserveAspectRatio="none"
        >
            <defs>
                <linearGradient id="ops-trend-bar" x1="0" y1="0" x2="0" y2="1">
                    <stop
                        offset="0"
                        style="stop-color: var(--primary); stop-opacity: 0.95"
                    />
                    <stop
                        offset="1"
                        style="stop-color: var(--primary); stop-opacity: 0.35"
                    />
                </linearGradient>
                <linearGradient
                    id="ops-trend-today"
                    x1="0"
                    y1="0"
                    x2="0"
                    y2="1"
                >
                    <stop
                        offset="0"
                        style="stop-color: var(--gold); stop-opacity: 1"
                    />
                    <stop
                        offset="1"
                        style="stop-color: var(--gold); stop-opacity: 0.45"
                    />
                </linearGradient>
            </defs>
            <line
                :x1="0"
                :x2="width"
                :y1="height - padBottom"
                :y2="height - padBottom"
                class="stroke-border"
                stroke-width="1"
            />
            <g v-for="bar in bars" :key="bar.date">
                <rect
                    :x="bar.x"
                    :y="bar.y"
                    :width="barWidth"
                    :height="bar.height"
                    rx="4"
                    :fill="
                        bar.isToday
                            ? 'url(#ops-trend-today)'
                            : 'url(#ops-trend-bar)'
                    "
                >
                    <title>{{ date(bar.date) }}: {{ bar.count }}</title>
                </rect>
                <text
                    v-if="bar.count > 0"
                    :x="bar.x + barWidth / 2"
                    :y="bar.y - 5"
                    text-anchor="middle"
                    font-size="10"
                    class="fill-muted-foreground"
                >
                    {{ bar.count }}
                </text>
                <text
                    v-if="bar.showLabel"
                    :x="bar.x + barWidth / 2"
                    :y="height - 6"
                    text-anchor="middle"
                    font-size="10"
                    class="fill-muted-foreground"
                >
                    {{ bar.day }}
                </text>
            </g>
        </svg>
        <table class="sr-only">
            <caption>
                {{
                    label
                }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Requests</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="point in points" :key="point.date">
                    <td>{{ date(point.date) }}</td>
                    <td>{{ point.count }}</td>
                </tr>
            </tbody>
        </table>
    </figure>
</template>
