<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarOff,
    ChevronLeft,
    ChevronRight,
    CircleCheck,
    CircleSlash,
    Globe2,
    Info,
    Loader2,
    MapPin,
    Moon,
    MoonStar,
    Sunrise,
    Sunset,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import FestivalCard from '@/components/cards/FestivalCard.vue';
import PanchangamPlanner from '@/components/ecosystem/PanchangamPlanner.vue';
import GoodTimes from '@/components/public/GoodTimes.vue';
import PanchangamMonth from '@/components/public/PanchangamMonth.vue';
import RemindMeButton from '@/components/public/RemindMeButton.vue';
import SeoHead from '@/components/public/SeoHead';
import DemoNotice from '@/components/site/DemoNotice.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import ProvenanceNote from '@/components/site/ProvenanceNote.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    index as panchangamIndex,
    show as panchangamShow,
} from '@/routes/panchangam';
import type {
    CitySummary,
    FestivalOccurrenceCard,
    ServiceCard,
} from '@/types/domain';
import type { PanchangamSuggestion } from '@/types/ecosystem';
import type { ReminderStatus } from '@/types/engagement';
import type {
    DateRange,
    PanchangamDetail,
    PanchangamLimb,
    PanchangamMonth as PanchangamMonthData,
    PanchangamReason,
    SeoMeta,
} from '@/types/public';

type SupportedCity = CitySummary & { range: DateRange; today: string };

const props = defineProps<{
    seo: SeoMeta;
    panchangamCity: CitySummary | null;
    date: string;
    today: string;
    prevDate: string;
    nextDate: string;
    day: PanchangamDetail | null;
    reason: PanchangamReason;
    range: DateRange;
    supportedCities: SupportedCity[];
    allCities: CitySummary[];
    festivals: FestivalOccurrenceCard[];
    upcomingFestivals: FestivalOccurrenceCard[];
    reminder: ReminderStatus | null;
    auspiciousFor: PanchangamSuggestion[];
    muhurthamServices: ServiceCard[];
    month: PanchangamMonthData | null;
}>();

const { t, locale } = useTrans();
const { longDate, date: formatDate, clock } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const timezone = computed(
    () =>
        props.day?.timezone ?? props.panchangamCity?.timezone ?? 'Asia/Kolkata',
);
const loading = ref(false);
const pendingTarget = ref<string | null>(null);

const vara: Record<string, string> = {
    Sunday: 'Bhanuvara',
    Monday: 'Somavara',
    Tuesday: 'Mangalavara',
    Wednesday: 'Budhavara',
    Thursday: 'Guruvara',
    Friday: 'Shukravara',
    Saturday: 'Shanivara',
};

const canGoBack = computed(
    () => !props.range.from || props.date > props.range.from,
);
const canGoForward = computed(
    () => !props.range.to || props.date < props.range.to,
);

/**
 * Visits a city/date. Any in-flight visit is cancelled first so an older, slower response can
 * never replace the newer selection (F08, AC 17).
 */
function visit(citySlug: string, date: string) {
    const url = panchangamShow.url({
        locale: locale.value,
        city: citySlug,
        date,
    });

    if (pendingTarget.value === url) {
        return;
    }

    router.cancelAll();
    pendingTarget.value = url;
    loading.value = true;

    router.visit(url, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            if (pendingTarget.value === url) {
                loading.value = false;
                pendingTarget.value = null;
            }
        },
    });
}

onBeforeUnmount(() => {
    pendingTarget.value = null;
});

function onDateInput(event: Event) {
    const value = (event.target as HTMLInputElement).value;

    if (props.panchangamCity && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
        visit(props.panchangamCity.slug, value);
    }
}

function selectCity(city: CitySummary) {
    const supported = props.supportedCities.find(
        (item) => item.slug === city.slug,
    );
    visit(
        city.slug,
        supported && props.date === props.today ? supported.today : props.date,
    );
}

/** Civil date (YYYY-MM-DD) of an ISO instant in the record's timezone. */
const civilDate = (iso: string) =>
    new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone.value,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date(iso));

const endsLabel = (limb: PanchangamLimb) => {
    if (!limb.ends_at) {
        return t('Continues through the day');
    }

    const time = formatDate(
        limb.ends_at,
        { hour: 'numeric', minute: '2-digit' },
        timezone.value,
    );

    if (civilDate(limb.ends_at) === props.date) {
        return t('until :time', { time });
    }

    return t('until :time on :date', {
        time,
        date: formatDate(
            limb.ends_at,
            {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                year: 'numeric',
            },
            timezone.value,
        ),
    });
};

const crossesMidnight = (limb: PanchangamLimb) =>
    !!limb.ends_at && civilDate(limb.ends_at) !== props.date;

const limbs = computed(() =>
    props.day
        ? [
              {
                  key: 'tithi',
                  label: t('Tithi'),
                  value: `${t(props.day.tithi.paksha ?? '')} ${t(props.day.tithi.name)}`.trim(),
                  limb: props.day.tithi,
              },
              {
                  key: 'nakshatra',
                  label: t('Nakshatra'),
                  value: t(props.day.nakshatra.name),
                  limb: props.day.nakshatra,
              },
              {
                  key: 'yoga',
                  label: t('Yoga'),
                  value: t(props.day.yoga.name),
                  limb: props.day.yoga,
              },
              {
                  key: 'karana',
                  label: t('Karana'),
                  value: t(props.day.karana.name),
                  limb: props.day.karana,
              },
          ]
        : [],
);

const auspicious = computed(
    () => props.day?.windows.filter((w) => w.kind === 'auspicious') ?? [],
);
const inauspicious = computed(
    () => props.day?.windows.filter((w) => w.kind === 'inauspicious') ?? [],
);

const reasonCopy = computed(() => {
    switch (props.reason) {
        case 'unsupported_city':
            return {
                title: t('Panchangam is not published for :city', {
                    city: props.panchangamCity?.name ?? '',
                }),
                body: t(
                    'Panchangam timings depend on location. We publish daily records only for cities whose data has been sourced and reviewed. Choose a supported city below.',
                ),
            };
        case 'outside_range':
            return {
                title: t('This date is outside the published range'),
                body: props.range.from
                    ? t(
                          'Reviewed records for :city are published from :from to :to.',
                          {
                              city: props.panchangamCity?.name ?? '',
                              from: formatDate(props.range.from),
                              to: formatDate(props.range.to),
                          },
                      )
                    : t('No reviewed records are published for :city yet.', {
                          city: props.panchangamCity?.name ?? '',
                      }),
            };
        case 'no_record':
            return {
                title: t('No reviewed record for this date yet'),
                body: t(
                    'The record for this date is awaiting review. We never fill gaps with unreviewed calculations.',
                ),
            };
        default:
            return {
                title: t('Daily data unavailable'),
                body: t('Choose a supported city to continue.'),
            };
    }
});

const nearestDate = computed(() => {
    if (!props.range.from || !props.range.to) {
        return null;
    }

    return props.date < props.range.from ? props.range.from : props.range.to;
});
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="t('Panchangam')"
        :title="
            panchangamCity
                ? t('Panchangam · :city', { city: panchangamCity.name })
                : t('Panchangam')
        "
        :subtitle="longDate(date, timezone)"
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Panchangam'), href: panchangamIndex.url({ locale }) },
            { label: panchangamCity?.name ?? t('Unavailable') },
        ]"
        compact
    >
        <template #meta>
            <div class="mt-4 flex flex-wrap gap-2 text-xs">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 font-medium"
                    ><Globe2 class="size-3.5" aria-hidden="true" />
                    {{ timezone }}</span
                >
                <span
                    v-if="day"
                    class="rounded-full bg-muted px-2.5 py-1 font-medium"
                    >{{ t('Convention') }}:
                    {{
                        t(
                            day.convention === 'amanta'
                                ? 'Amanta (month ends on new moon)'
                                : day.convention,
                        )
                    }}</span
                >
                <span
                    v-if="range.from"
                    class="rounded-full bg-muted px-2.5 py-1 font-medium"
                    >{{ t('Published range') }}: {{ formatDate(range.from) }} –
                    {{ formatDate(range.to) }}</span
                >
            </div>
        </template>
    </PageHeader>

    <!-- Controls -->
    <section
        class="z-30 border-b border-border/60 glass md:sticky md:top-16 lg:top-28"
        :aria-label="t('Choose city and date')"
    >
        <div
            class="container-page grid gap-3 py-3 md:grid-cols-[1fr_auto] md:items-center"
        >
            <div
                class="-mx-4 scrollbar-none overflow-x-auto px-4"
                role="group"
                :aria-label="t('City')"
            >
                <ul class="flex min-w-max gap-1.5">
                    <li v-for="item in allCities" :key="item.slug">
                        <button
                            type="button"
                            class="inline-flex min-h-10 items-center gap-1.5 rounded-full border px-3 text-sm font-medium transition"
                            :class="
                                item.slug === panchangamCity?.slug
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card hover:border-primary/50'
                            "
                            :aria-pressed="item.slug === panchangamCity?.slug"
                            @click="selectCity(item)"
                        >
                            <MapPin class="size-3.5" aria-hidden="true" />
                            {{ item.name }}
                            <span
                                v-if="!item.is_panchangam_supported"
                                class="text-[10px] opacity-70"
                                >({{ t('not supported') }})</span
                            >
                        </button>
                    </li>
                </ul>
            </div>
            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    class="grid size-10 place-items-center rounded-full border border-border bg-card transition hover:border-primary/50 disabled:opacity-40"
                    :disabled="!panchangamCity || !canGoBack"
                    :aria-label="t('Previous day')"
                    @click="
                        panchangamCity && visit(panchangamCity.slug, prevDate)
                    "
                >
                    <ChevronLeft class="size-4" />
                </button>
                <label for="panchangam-date" class="sr-only">{{
                    t('Date')
                }}</label>
                <input
                    id="panchangam-date"
                    type="date"
                    :value="date"
                    :min="range.from ?? undefined"
                    :max="range.to ?? undefined"
                    class="h-10 rounded-full border border-border bg-card px-3 text-sm"
                    :disabled="!panchangamCity"
                    @change="onDateInput"
                />
                <button
                    type="button"
                    class="inline-flex h-10 items-center rounded-full border px-3 text-sm font-medium transition disabled:opacity-40"
                    :class="
                        date === today
                            ? 'border-gold/40 bg-gold/10 text-gold'
                            : 'border-border bg-card hover:border-primary/50'
                    "
                    :disabled="!panchangamCity || date === today"
                    @click="panchangamCity && visit(panchangamCity.slug, today)"
                >
                    {{ t('Today') }}
                </button>
                <button
                    type="button"
                    class="grid size-10 place-items-center rounded-full border border-border bg-card transition hover:border-primary/50 disabled:opacity-40"
                    :disabled="!panchangamCity || !canGoForward"
                    :aria-label="t('Next day')"
                    @click="
                        panchangamCity && visit(panchangamCity.slug, nextDate)
                    "
                >
                    <ChevronRight class="size-4" />
                </button>
            </div>
        </div>
    </section>

    <div class="container-page grid gap-8 py-8" :aria-busy="loading">
        <p
            v-if="loading"
            class="inline-flex items-center gap-2 text-sm text-muted-foreground"
            role="status"
        >
            <Loader2 class="size-4 animate-spin" aria-hidden="true" />
            {{ t('Loading the selected day…') }}
        </p>

        <div
            :class="
                loading
                    ? 'pointer-events-none opacity-50 transition'
                    : 'transition'
            "
        >
            <!-- Available -->
            <template v-if="day">
                <div class="grid gap-8">
                    <GoodTimes
                        v-if="day.windows.length"
                        :windows="day.windows"
                        :date="date"
                        :today="today"
                        :timezone="timezone"
                    />

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div
                            class="flex items-center gap-4 rounded-2xl border border-border bg-gradient-to-br from-gold/15 to-transparent p-5"
                        >
                            <Sunrise
                                class="size-8 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <p class="text-sm text-muted-foreground">
                                    {{ t('Sunrise') }}
                                </p>
                                <p class="text-2xl font-bold">
                                    {{ clock(day.sunrise) }}
                                </p>
                            </div>
                        </div>
                        <div
                            class="flex items-center gap-4 rounded-2xl border border-border bg-gradient-to-br from-vermilion/15 to-transparent p-5"
                        >
                            <Sunset
                                class="size-8 text-vermilion"
                                aria-hidden="true"
                            />
                            <div>
                                <p class="text-sm text-muted-foreground">
                                    {{ t('Sunset') }}
                                </p>
                                <p class="text-2xl font-bold">
                                    {{ clock(day.sunset) }}
                                </p>
                            </div>
                        </div>
                        <div
                            class="flex items-center gap-4 rounded-2xl border border-border bg-gradient-to-br from-primary/15 to-transparent p-5"
                        >
                            <MoonStar
                                class="size-8 text-info"
                                aria-hidden="true"
                            />
                            <div>
                                <p class="text-sm text-muted-foreground">
                                    {{ t('Moonrise') }}
                                </p>
                                <p class="text-2xl font-bold">
                                    {{
                                        day.moonrise ? clock(day.moonrise) : '—'
                                    }}
                                </p>
                                <p
                                    v-if="!day.moonrise"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ t('No moonrise on this civil date') }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <p class="-mt-5 text-xs text-muted-foreground">
                        {{
                            t(
                                'All times in :tz for :city. Times differ by location.',
                                {
                                    tz: timezone,
                                    city: panchangamCity?.name ?? '',
                                },
                            )
                        }}
                    </p>

                    <section aria-labelledby="limbs-heading">
                        <h2 id="limbs-heading" class="text-xl font-bold">
                            {{ t('The five limbs (pancha anga)') }}
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                t(
                                    'Values prevailing at local sunrise, with the time each one ends.',
                                )
                            }}
                        </p>
                        <div
                            class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
                        >
                            <div
                                class="rounded-2xl border border-border bg-card p-5"
                            >
                                <p
                                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                >
                                    {{ t('Vara (weekday)') }}
                                </p>
                                <p class="mt-2 text-lg font-semibold">
                                    {{ t(vara[day.weekday] ?? day.weekday) }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ t(day.weekday) }}
                                </p>
                            </div>
                            <div
                                v-for="item in limbs"
                                :key="item.key"
                                class="rounded-2xl border bg-card p-5"
                                :class="
                                    crossesMidnight(item.limb)
                                        ? 'border-gold/40'
                                        : 'border-border'
                                "
                            >
                                <p
                                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                >
                                    {{ item.label }}
                                </p>
                                <p class="mt-2 text-lg font-semibold">
                                    {{ item.value }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ endsLabel(item.limb) }}
                                </p>
                                <p
                                    v-if="item.limb.next"
                                    class="mt-2 text-xs text-muted-foreground"
                                >
                                    {{
                                        t('then :name', {
                                            name: t(item.limb.next),
                                        })
                                    }}
                                </p>
                                <p
                                    v-if="crossesMidnight(item.limb)"
                                    class="mt-2 inline-flex items-center gap-1 rounded-full bg-gold/12 px-2 py-0.5 text-[11px] font-semibold text-gold"
                                >
                                    <Moon class="size-3" aria-hidden="true" />
                                    {{ t('Ends after midnight') }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <dl
                        class="grid grid-cols-2 gap-3 rounded-2xl border border-border bg-card p-5 sm:grid-cols-5"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Samvatsara') }}
                            </dt>
                            <dd class="font-semibold">
                                {{ day.samvatsara ? t(day.samvatsara) : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Ayana') }}
                            </dt>
                            <dd class="font-semibold">
                                {{ day.ayana ? t(day.ayana) : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Ritu') }}
                            </dt>
                            <dd class="font-semibold">
                                {{ day.ritu ? t(day.ritu) : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Masa') }}
                            </dt>
                            <dd class="font-semibold">
                                {{ day.masa ? t(day.masa) : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Paksha') }}
                            </dt>
                            <dd class="font-semibold">
                                {{ day.paksha ? t(day.paksha) : '—' }}
                            </dd>
                        </div>
                    </dl>

                    <section aria-labelledby="windows-heading">
                        <h2 id="windows-heading" class="text-xl font-bold">
                            {{ t('Time windows') }}
                        </h2>
                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                            <div
                                class="rounded-2xl border border-success/35 bg-success/6 p-5"
                            >
                                <h3
                                    class="flex items-center gap-2 font-semibold text-success"
                                >
                                    <CircleCheck
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                    {{ t('Auspicious') }}
                                </h3>
                                <ul class="mt-3 divide-y divide-success/20">
                                    <li
                                        v-for="window in auspicious"
                                        :key="window.name"
                                        class="flex flex-wrap items-baseline justify-between gap-2 py-2.5"
                                    >
                                        <span class="font-medium">{{
                                            t(window.name)
                                        }}</span>
                                        <span class="font-mono text-sm"
                                            >{{ clock(window.starts) }} –
                                            {{ clock(window.ends) }}</span
                                        >
                                        <span
                                            v-if="window.note"
                                            class="w-full text-xs text-muted-foreground"
                                            >{{ t(window.note) }}</span
                                        >
                                    </li>
                                </ul>
                            </div>
                            <div
                                class="rounded-2xl border border-vermilion/35 bg-vermilion/6 p-5"
                            >
                                <h3
                                    class="flex items-center gap-2 font-semibold text-vermilion"
                                >
                                    <CircleSlash
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                    {{ t('Inauspicious') }}
                                </h3>
                                <ul class="mt-3 divide-y divide-vermilion/20">
                                    <li
                                        v-for="window in inauspicious"
                                        :key="window.name"
                                        class="flex flex-wrap items-baseline justify-between gap-2 py-2.5"
                                    >
                                        <span class="font-medium">{{
                                            t(window.name)
                                        }}</span>
                                        <span class="font-mono text-sm"
                                            >{{ clock(window.starts) }} –
                                            {{ clock(window.ends) }}</span
                                        >
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </section>

                    <section
                        v-if="festivals.length"
                        aria-labelledby="day-festivals-heading"
                    >
                        <h2
                            id="day-festivals-heading"
                            class="text-xl font-bold"
                        >
                            {{ t('Festivals on this date') }}
                        </h2>
                        <div class="mt-4 grid gap-3 md:grid-cols-2">
                            <FestivalCard
                                v-for="occurrence in festivals"
                                :key="occurrence.id"
                                :occurrence="occurrence"
                                compact
                            />
                        </div>
                    </section>

                    <PanchangamPlanner
                        :suggestions="auspiciousFor"
                        :muhurtham-services="muhurthamServices"
                    />

                    <RemindMeButton
                        v-if="panchangamCity"
                        kind="panchangam"
                        :city-slug="panchangamCity.slug"
                        :subject-name="panchangamCity.name"
                        :reminder="reminder"
                    />

                    <div class="grid gap-3">
                        <ProvenanceNote
                            :source="day.source"
                            :reviewed-at="day.reviewed_at"
                            :reviewer="day.reviewer"
                        >
                            <span
                                >{{ t('Version') }}:
                                <span class="text-foreground/80">{{
                                    day.version
                                }}</span></span
                            >
                            <span
                                >{{ t('Convention') }}:
                                <span class="text-foreground/80">{{
                                    day.convention
                                }}</span></span
                            >
                            <span
                                >{{ t('Timezone') }}:
                                <span class="text-foreground/80">{{
                                    day.timezone
                                }}</span></span
                            >
                        </ProvenanceNote>
                        <DemoNotice />
                        <InfoCallout
                            tone="info"
                            :title="t('Why location matters')"
                        >
                            {{
                                t(
                                    'Sunrise, sunset and the times when tithi and nakshatra change depend on where you are. Traditions also differ — for example, amanta and purnimanta calendars name months differently. Follow your family tradition or temple for observance decisions.',
                                )
                            }}
                        </InfoCallout>
                    </div>
                </div>
            </template>

            <!-- Unavailable (C S03) -->
            <template v-else>
                <div class="grid gap-6">
                    <div
                        class="rounded-3xl border border-dashed border-border bg-card/50 p-6 sm:p-10"
                    >
                        <span
                            class="grid size-14 place-items-center rounded-2xl bg-gradient-to-br from-primary/25 to-vermilion/15 ring-1 ring-primary/25"
                        >
                            <CalendarOff
                                class="size-6 text-gold"
                                aria-hidden="true"
                            />
                        </span>
                        <h2 class="mt-4 text-2xl font-bold">
                            {{ reasonCopy.title }}
                        </h2>
                        <p class="mt-2 max-w-2xl text-muted-foreground">
                            {{ reasonCopy.body }}
                        </p>
                        <p class="mt-3 text-sm text-muted-foreground">
                            {{ t('Your selection') }}:
                            <strong class="text-foreground">{{
                                panchangamCity?.name ?? '—'
                            }}</strong>
                            ·
                            <strong class="text-foreground">{{
                                longDate(date, timezone)
                            }}</strong>
                        </p>
                        <div class="mt-6 flex flex-wrap gap-2">
                            <button
                                v-if="
                                    reason === 'outside_range' &&
                                    panchangamCity &&
                                    nearestDate
                                "
                                type="button"
                                class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground"
                                @click="visit(panchangamCity.slug, nearestDate)"
                            >
                                <CalendarDays
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                {{
                                    t('Go to :date', {
                                        date: formatDate(nearestDate),
                                    })
                                }}
                            </button>
                            <button
                                v-if="
                                    reason !== 'unsupported_city' &&
                                    panchangamCity &&
                                    date !== today
                                "
                                type="button"
                                class="inline-flex min-h-11 items-center rounded-full border border-border px-5 text-sm font-semibold"
                                @click="visit(panchangamCity.slug, today)"
                            >
                                {{ t('Go to today') }}
                            </button>
                        </div>
                    </div>

                    <section
                        v-if="supportedCities.length"
                        aria-labelledby="supported-heading"
                    >
                        <h2 id="supported-heading" class="text-lg font-bold">
                            {{ t('Supported cities') }}
                        </h2>
                        <ul
                            class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <li
                                v-for="item in supportedCities"
                                :key="item.slug"
                            >
                                <Link
                                    :href="
                                        panchangamShow.url({
                                            locale,
                                            city: item.slug,
                                            date: item.today,
                                        })
                                    "
                                    class="flex card-hover items-center justify-between gap-3 rounded-2xl border border-border bg-card p-4"
                                    preserve-scroll
                                >
                                    <span>
                                        <span class="font-semibold">{{
                                            item.name
                                        }}</span>
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{
                                                item.range.from
                                                    ? `${formatDate(item.range.from)} – ${formatDate(item.range.to)}`
                                                    : t('No records yet')
                                            }}</span
                                        >
                                    </span>
                                    <ChevronRight
                                        class="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>

                    <section
                        v-if="festivals.length || upcomingFestivals.length"
                        aria-labelledby="related-festivals-heading"
                    >
                        <h2
                            id="related-festivals-heading"
                            class="text-lg font-bold"
                        >
                            {{
                                festivals.length
                                    ? t('Festivals on this date')
                                    : t('Upcoming festivals')
                            }}
                        </h2>
                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                            <FestivalCard
                                v-for="occurrence in festivals.length
                                    ? festivals
                                    : upcomingFestivals"
                                :key="occurrence.id"
                                :occurrence="occurrence"
                                compact
                            />
                        </div>
                    </section>

                    <InfoCallout
                        tone="info"
                        :title="t('About our Panchangam coverage')"
                    >
                        <span class="inline-flex gap-1.5"
                            ><Info
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />{{
                                t(
                                    'We publish reviewed daily records for a limited set of cities and dates. Records outside this coverage are shown as unavailable rather than calculated on the fly.',
                                )
                            }}</span
                        >
                    </InfoCallout>
                </div>
            </template>
        </div>

        <PanchangamMonth
            v-if="month && panchangamCity"
            :month="month"
            :city-slug="panchangamCity.slug"
            :selected="date"
            :today="today"
            :range="range"
            @go="
                (target) => panchangamCity && visit(panchangamCity.slug, target)
            "
        />
    </div>
</template>
