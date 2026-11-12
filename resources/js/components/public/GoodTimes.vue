<script setup lang="ts">
import { CircleCheck, CircleSlash, Clock } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';

type Window = {
    kind: string;
    name: string;
    starts: string;
    ends: string;
    note?: string | null;
};

/**
 * "Good times" summary at the top of a Panchangam day: the published auspicious windows and
 * the windows traditionally avoided. On today's date it also says what applies right now,
 * using the city's own clock. Times come only from the reviewed record.
 */
const props = defineProps<{
    windows: Window[];
    date: string;
    today: string;
    timezone: string;
}>();

const { t } = useTrans();
const { clock } = useFormat();

const now = ref<string | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;

const tick = () => {
    now.value = new Intl.DateTimeFormat('en-GB', {
        timeZone: props.timezone,
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).format(new Date());
};

onMounted(() => {
    tick();
    timer = setInterval(tick, 60_000);
});
onBeforeUnmount(() => clearInterval(timer));

const good = computed(() =>
    props.windows.filter((w) => w.kind === 'auspicious'),
);
const avoid = computed(() =>
    props.windows.filter((w) => w.kind === 'inauspicious'),
);
const isToday = computed(() => props.date === props.today);
const hm = (value: string) => value.slice(0, 5);

const status = computed(() => {
    if (!isToday.value || !now.value) {
        return null;
    }

    const current = now.value;
    const active = props.windows.find(
        (w) => hm(w.starts) <= current && current < hm(w.ends),
    );

    if (active) {
        return {
            tone: active.kind === 'auspicious' ? 'good' : 'avoid',
            text:
                active.kind === 'auspicious'
                    ? t('Now: :name until :time', {
                          name: t(active.name),
                          time: clock(active.ends),
                      })
                    : t(
                          'Now: :name until :time — traditionally avoided for new beginnings',
                          {
                              name: t(active.name),
                              time: clock(active.ends),
                          },
                      ),
        };
    }

    const nextGood = good.value
        .filter((w) => hm(w.starts) > current)
        .sort((a, b) => a.starts.localeCompare(b.starts))[0];

    return nextGood
        ? {
              tone: 'neutral',
              text: t('Next good time: :name at :time', {
                  name: t(nextGood.name),
                  time: clock(nextGood.starts),
              }),
          }
        : {
              tone: 'neutral',
              text: t('No more published auspicious windows today.'),
          };
});
</script>

<template>
    <section
        aria-labelledby="good-times-heading"
        class="rounded-2xl border border-border bg-card p-5"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="good-times-heading" class="text-lg font-bold">
                {{ isToday ? t('Good times today') : t('Good times this day') }}
            </h2>
            <p
                v-if="status"
                class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-medium ring-1"
                :class="{
                    'bg-success/10 text-success ring-success/30':
                        status.tone === 'good',
                    'bg-vermilion/10 text-vermilion ring-vermilion/30':
                        status.tone === 'avoid',
                    'bg-muted text-foreground ring-border':
                        status.tone === 'neutral',
                }"
                role="status"
            >
                <Clock class="size-4" aria-hidden="true" />
                {{ status.text }}
            </p>
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <h3
                    class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-success uppercase"
                >
                    <CircleCheck class="size-4" aria-hidden="true" />
                    {{ t('Good for beginnings') }}
                </h3>
                <ul class="mt-2 flex flex-wrap gap-2">
                    <li
                        v-for="window in good"
                        :key="window.name"
                        class="rounded-xl border border-success/30 bg-success/6 px-3 py-1.5 text-sm"
                    >
                        <span class="font-medium">{{ t(window.name) }}</span>
                        <span
                            class="ml-1.5 text-xs text-muted-foreground tabular-nums"
                            >{{ clock(window.starts) }}–{{
                                clock(window.ends)
                            }}</span
                        >
                    </li>
                    <li
                        v-if="!good.length"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('None published for this date') }}
                    </li>
                </ul>
            </div>
            <div>
                <h3
                    class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-vermilion uppercase"
                >
                    <CircleSlash class="size-4" aria-hidden="true" />
                    {{ t('Traditionally avoided') }}
                </h3>
                <ul class="mt-2 flex flex-wrap gap-2">
                    <li
                        v-for="window in avoid"
                        :key="window.name"
                        class="rounded-xl border border-vermilion/30 bg-vermilion/6 px-3 py-1.5 text-sm"
                    >
                        <span class="font-medium">{{ t(window.name) }}</span>
                        <span
                            class="ml-1.5 text-xs text-muted-foreground tabular-nums"
                            >{{ clock(window.starts) }}–{{
                                clock(window.ends)
                            }}</span
                        >
                    </li>
                    <li
                        v-if="!avoid.length"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('None published for this date') }}
                    </li>
                </ul>
            </div>
        </div>
        <p class="mt-4 text-xs text-muted-foreground">
            {{
                t(
                    'For a specific ceremony, families usually confirm the muhurtham with their own priest or astrologer.',
                )
            }}
        </p>
    </section>
</template>
