<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, MapPin, Moon, Sun, Sunrise, Sunset } from '@lucide/vue';
import { computed, ref } from 'vue';
import CityLanguageDialog from '@/components/site/CityLanguageDialog.vue';
import DemoNotice from '@/components/site/DemoNotice.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import {
    index as panchangamIndex,
    show as panchangamShow,
} from '@/routes/panchangam';
import type { HomePanchangam } from '@/types/public';

const props = defineProps<{ panchangam: HomePanchangam }>();

const { t, locale } = useTrans();
const { longDate, clock, time, date } = useFormat();
const chooserOpen = ref(false);

const day = computed(() => props.panchangam.day);

/** "until 9:14 PM", or with the weekday and date when the end falls after midnight. */
const endsAt = (iso: string) => {
    const zone = props.panchangam.day?.timezone ?? 'Asia/Kolkata';
    const civil = new Intl.DateTimeFormat('en-CA', {
        timeZone: zone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date(iso));

    return civil === props.panchangam.date
        ? t('until :time', { time: time(iso, zone) })
        : t('until :time on :date', {
              time: time(iso, zone),
              date: date(
                  iso,
                  { weekday: 'short', day: 'numeric', month: 'short' },
                  zone,
              ),
          });
};

const rahu = computed(
    () => day.value?.windows.find((w) => w.name === 'Rahu kalam') ?? null,
);
const panchangamHref = computed(() =>
    props.panchangam.city
        ? panchangamShow.url({
              locale: locale.value,
              city: props.panchangam.city.slug,
              date: props.panchangam.date,
          })
        : panchangamIndex.url({ locale: locale.value }),
);

const unavailableReason = computed(() => {
    switch (props.panchangam.reason) {
        case 'unsupported_city':
            return t(
                'Panchangam is not yet published for :city. Choose a supported city to see today’s details.',
                { city: props.panchangam.city?.name ?? '' },
            );
        case 'no_record':
            return t(
                'Today’s reviewed record for :city is not available yet. We never fill gaps with guesses.',
                { city: props.panchangam.city?.name ?? '' },
            );
        default:
            return t('Choose a city to see today’s Panchangam.');
    }
});
</script>

<template>
    <div>
        <aside class="relative" :aria-label="t('Today\'s Panchangam')">
            <div
                class="absolute -inset-4 -z-10 rounded-[2rem] bg-gradient-to-br from-gold/20 via-vermilion/10 to-primary/20 blur-2xl"
                aria-hidden="true"
            />
            <div class="ring-gradient rounded-3xl p-6 glass sm:p-7">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p
                            class="text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                        >
                            {{ t('Today') }}
                        </p>
                        <p class="mt-1 text-lg font-semibold">
                            {{
                                longDate(
                                    panchangam.date,
                                    panchangam.city?.timezone,
                                )
                            }}
                        </p>
                        <p
                            class="mt-0.5 inline-flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <MapPin class="size-3.5" aria-hidden="true" />
                            {{ panchangam.city?.name ?? t('No city selected') }}
                            <span v-if="panchangam.city"
                                >· {{ panchangam.city.timezone }}</span
                            >
                        </p>
                    </div>
                    <span
                        class="grid size-12 place-items-center rounded-2xl bg-gradient-to-br from-gold to-vermilion text-white shadow-lg"
                        aria-hidden="true"
                    >
                        <Sun class="size-6" />
                    </span>
                </div>

                <template v-if="day">
                    <dl class="mt-6 grid grid-cols-2 gap-3">
                        <div class="rounded-2xl bg-muted/60 p-3.5">
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Tithi') }}
                            </dt>
                            <dd class="mt-0.5 font-semibold">
                                {{ t(day.tithi.paksha ?? '') }}
                                {{ t(day.tithi.name) }}
                            </dd>
                            <dd
                                v-if="day.tithi.ends_at"
                                class="text-xs text-muted-foreground"
                            >
                                {{ endsAt(day.tithi.ends_at) }}
                            </dd>
                        </div>
                        <div class="rounded-2xl bg-muted/60 p-3.5">
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Nakshatra') }}
                            </dt>
                            <dd class="mt-0.5 font-semibold">
                                {{ t(day.nakshatra.name) }}
                            </dd>
                            <dd
                                v-if="day.nakshatra.ends_at"
                                class="text-xs text-muted-foreground"
                            >
                                {{ endsAt(day.nakshatra.ends_at) }}
                            </dd>
                        </div>
                        <div
                            class="flex items-center gap-2.5 rounded-2xl bg-muted/60 p-3.5"
                        >
                            <Sunrise
                                class="size-5 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Sunrise') }}
                                </dt>
                                <dd class="font-semibold">
                                    {{ clock(day.sunrise) }}
                                </dd>
                            </div>
                        </div>
                        <div
                            class="flex items-center gap-2.5 rounded-2xl bg-muted/60 p-3.5"
                        >
                            <Sunset
                                class="size-5 text-vermilion"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Sunset') }}
                                </dt>
                                <dd class="font-semibold">
                                    {{ clock(day.sunset) }}
                                </dd>
                            </div>
                        </div>
                    </dl>
                    <p
                        v-if="rahu"
                        class="mt-3 flex items-center gap-2 rounded-2xl border border-vermilion/30 bg-vermilion/8 px-3.5 py-2.5 text-sm"
                    >
                        <Moon
                            class="size-4 text-vermilion"
                            aria-hidden="true"
                        />
                        <span class="text-muted-foreground"
                            >{{ t('Rahu kalam') }}:</span
                        >
                        <span class="font-semibold"
                            >{{ clock(rahu.starts) }} –
                            {{ clock(rahu.ends) }}</span
                        >
                    </p>
                    <p class="mt-4 text-xs text-muted-foreground">
                        {{ t('Source') }}: {{ day.source
                        }}<template v-if="day.reviewed_at">
                            · {{ t('Last reviewed') }}
                            {{ date(day.reviewed_at) }}</template
                        >
                    </p>
                </template>
                <div
                    v-else
                    class="mt-6 rounded-2xl border border-dashed border-border p-5 text-sm"
                >
                    <p class="font-semibold">
                        {{ t('Daily data unavailable') }}
                    </p>
                    <p class="mt-1 text-muted-foreground">
                        {{ unavailableReason }}
                    </p>
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-2">
                    <Link
                        :href="panchangamHref"
                        class="inline-flex min-h-10 items-center gap-1.5 rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                    >
                        {{ t('Full day details') }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                    <button
                        type="button"
                        class="inline-flex min-h-10 items-center gap-1.5 rounded-full px-3 text-sm font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        @click="chooserOpen = true"
                    >
                        <MapPin class="size-4" aria-hidden="true" />
                        {{ t('Change city') }}
                    </button>
                </div>
                <DemoNotice
                    v-if="day"
                    class="mt-4"
                    :message="
                        t(
                            'Demo Panchangam computed for the pilot. Do not use for religious observance until a licensed, reviewed source is connected.',
                        )
                    "
                />
            </div>
        </aside>
        <CityLanguageDialog v-model:open="chooserOpen" />
    </div>
</template>
