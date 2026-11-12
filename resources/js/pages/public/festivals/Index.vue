<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Link, router } from '@inertiajs/vue3';
import {
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    History,
    LayoutGrid,
    List,
} from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import FestivalCard from '@/components/cards/FestivalCard.vue';
import ActiveFilters from '@/components/public/ActiveFilters.vue';
import ListingToolbar from '@/components/public/ListingToolbar.vue';
import SeoHead from '@/components/public/SeoHead';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    index as festivalsIndex,
    show as festivalShow,
    year as festivalsYear,
} from '@/routes/festivals';
import type { FestivalOccurrenceCard } from '@/types/domain';
import type { SeoMeta } from '@/types/public';

type Filters = {
    q: string;
    region: string | null;
    deity: string | null;
    tradition: string | null;
    view: 'list' | 'grid';
    month: number | null;
};

const props = defineProps<{
    seo: SeoMeta;
    year: number;
    currentYear: number;
    isRoot: boolean;
    years: number[];
    occurrences: FestivalOccurrenceCard[];
    filters: Filters;
    regions: string[];
    traditions: string[];
    deities: string[];
    coverage: { from: number | null; to: number | null; supported: boolean };
    today: string;
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const form = reactive<Filters>({ ...props.filters });
watch(
    () => props.filters,
    (filters) => Object.assign(form, filters),
);
const loading = ref(false);
const selectClass =
    'h-11 w-full rounded-xl border border-border bg-background/60 px-3 text-sm text-foreground transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none [&>option]:bg-card';

const monthName = (month: number) =>
    date(`${props.year}-${String(month).padStart(2, '0')}-01`, {
        month: 'long',
    });

const months = computed(() => {
    const groups = new Map<number, FestivalOccurrenceCard[]>();

    for (const occurrence of props.occurrences) {
        const month = Number(occurrence.starts_on.slice(5, 7));
        groups.set(month, [...(groups.get(month) ?? []), occurrence]);
    }

    return Array.from({ length: 12 }, (_, i) => i + 1)
        .filter((month) => groups.has(month))
        .filter((month) => !form.month || form.month === month)
        .map((month) => ({
            month,
            label: monthName(month),
            items: groups.get(month) ?? [],
        }));
});

/** First month in this list (current year) that still has an upcoming date. */
const upcomingMonth = computed(() => {
    if (props.year !== props.currentYear || form.month) {
        return null;
    }

    const next = props.occurrences.find(
        (o) => (o.ends_on ?? o.starts_on) >= props.today,
    );
    const month = next ? Number(next.starts_on.slice(5, 7)) : null;

    return month && month !== months.value[0]?.month ? month : null;
});

const visibleCount = computed(() =>
    months.value.reduce((total, group) => total + group.items.length, 0),
);

const chips = computed(() => {
    const list: { key: string; label: string }[] = [];

    if (form.q) {
        list.push({ key: 'q', label: `“${form.q}”` });
    }

    if (form.region) {
        list.push({ key: 'region', label: t(form.region) });
    }

    if (form.tradition) {
        list.push({ key: 'tradition', label: t(form.tradition) });
    }

    if (form.deity) {
        list.push({ key: 'deity', label: t(form.deity) });
    }

    if (form.month) {
        list.push({ key: 'month', label: monthName(form.month) });
    }

    return list;
});

function remove(key: string) {
    apply({ [key]: key === 'q' ? '' : null } as Partial<Filters>);
}

function clearAll() {
    apply({ q: '', region: null, tradition: null, deity: null, month: null });
}

const monthsWithData = computed(
    () =>
        new Set(props.occurrences.map((o) => Number(o.starts_on.slice(5, 7)))),
);

const gridMonth = computed(() => {
    const month =
        form.month ??
        (props.year === props.currentYear
            ? Number(props.today.slice(5, 7))
            : 1);
    const first = new Date(Date.UTC(props.year, month - 1, 1));
    const daysInMonth = new Date(Date.UTC(props.year, month, 0)).getUTCDate();
    const offset = (first.getUTCDay() + 6) % 7;
    const cells: {
        day: number | null;
        iso: string | null;
        items: FestivalOccurrenceCard[];
    }[] = [];

    for (let i = 0; i < offset; i++) {
        cells.push({ day: null, iso: null, items: [] });
    }

    for (let day = 1; day <= daysInMonth; day++) {
        const iso = `${props.year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        cells.push({
            day,
            iso,
            items: props.occurrences.filter(
                (o) => o.starts_on <= iso && (o.ends_on ?? o.starts_on) >= iso,
            ),
        });
    }

    return { month, label: monthName(month), cells };
});

const weekdays = computed(() =>
    Array.from({ length: 7 }, (_, i) =>
        date(`2024-01-0${i + 1}`, { weekday: 'short' }),
    ),
);

function apply(patch: Partial<Filters> = {}) {
    Object.assign(form, patch);
    const query = Object.fromEntries(
        Object.entries({
            ...form,
            view: form.view === 'list' ? null : form.view,
        }).filter(([, value]) => value !== null && value !== ''),
    );
    const url =
        props.isRoot && props.year === props.currentYear
            ? festivalsIndex.url({ locale: locale.value })
            : festivalsYear.url({ locale: locale.value, year: props.year });

    router.get(url, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

function stepMonth(delta: number) {
    const next = gridMonth.value.month + delta;

    if (next >= 1 && next <= 12) {
        apply({ month: next });
    }
}
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        compact
        :image="stock.diyaTray"
        :eyebrow="t('Festivals')"
        :title="
            isRoot
                ? t('Festival calendar :year', { year })
                : t('Festivals in :year', { year })
        "
        :subtitle="
            t(
                'Reviewed dates by region and tradition. Where traditions differ, every legitimate date is shown and labelled.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Festivals'), href: festivalsIndex.url({ locale }) },
            ...(isRoot ? [] : [{ label: String(year) }]),
        ]"
    >
        <template #actions>
            <nav :aria-label="t('Year')" class="flex flex-wrap gap-1.5">
                <Link
                    v-for="item in years"
                    :key="item"
                    :href="festivalsYear.url({ locale, year: item })"
                    class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold transition"
                    :class="
                        item === year
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border bg-card hover:border-primary/50'
                    "
                    :aria-current="item === year ? 'page' : undefined"
                    >{{ item }}</Link
                >
            </nav>
        </template>
    </PageHeader>

    <div class="container-page grid gap-6 py-8">
        <InfoCallout
            v-if="year < currentYear"
            tone="info"
            :title="t('Historical record')"
        >
            <span class="inline-flex gap-1.5"
                ><History class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                {{
                    t(
                        'These are the reviewed dates published for :year. They are kept unchanged as a record.',
                        { year },
                    )
                }}
                <Link :href="festivalsIndex.url({ locale })">{{
                    t('See :year festivals', { year: currentYear })
                }}</Link>
            </span>
        </InfoCallout>
        <InfoCallout
            v-else-if="!coverage.supported"
            tone="warning"
            :title="t('Outside our reviewed coverage')"
        >
            {{
                coverage.from
                    ? t(
                          'Reviewed festival dates are published for :from to :to. We do not copy dates forward from previous years.',
                          {
                              from: coverage.from,
                              to: coverage.to ?? coverage.from,
                          },
                      )
                    : t('No festival dates are published yet.')
            }}
        </InfoCallout>

        <!-- Filters -->
        <section
            :aria-label="t('Filters')"
            class="flex flex-col gap-4 rounded-2xl border border-border bg-card/70 p-4 sm:p-5"
        >
            <div
                class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
            >
                <ListingToolbar
                    id-prefix="festival"
                    class="flex-1"
                    :search="form.q"
                    :search-label="t('Search festivals')"
                    :search-placeholder="
                        t('Search e.g. Ugadi, Diwali, Shivaratri')
                    "
                    :result-label="
                        visibleCount === 1
                            ? t('1 date')
                            : t(':count dates', { count: visibleCount })
                    "
                    :loading="loading"
                    @search="apply({ q: $event })"
                />
                <div
                    class="flex w-fit shrink-0 gap-1 rounded-full border border-border p-1"
                    role="group"
                    :aria-label="t('View')"
                >
                    <button
                        type="button"
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 text-sm font-medium transition"
                        :class="
                            form.view === 'list'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="form.view === 'list'"
                        @click="apply({ view: 'list' })"
                    >
                        <List class="size-4" aria-hidden="true" />
                        {{ t('List') }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 text-sm font-medium transition"
                        :class="
                            form.view === 'grid'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="form.view === 'grid'"
                        @click="apply({ view: 'grid' })"
                    >
                        <LayoutGrid class="size-4" aria-hidden="true" />
                        {{ t('Calendar') }}
                    </button>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="grid gap-1.5">
                    <label
                        for="festival-month"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('Month') }}</label
                    >
                    <select
                        id="festival-month"
                        v-model="form.month"
                        :class="selectClass"
                        @change="apply()"
                    >
                        <option :value="null">{{ t('All months') }}</option>
                        <option v-for="month in 12" :key="month" :value="month">
                            {{ monthName(month)
                            }}{{
                                monthsWithData.has(month)
                                    ? ''
                                    : ` (${t('none')})`
                            }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="festival-deity"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('Deity') }}</label
                    >
                    <select
                        id="festival-deity"
                        v-model="form.deity"
                        :class="selectClass"
                        @change="apply()"
                    >
                        <option :value="null">{{ t('All deities') }}</option>
                        <option
                            v-for="deity in deities"
                            :key="deity"
                            :value="deity"
                        >
                            {{ t(deity) }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="festival-region"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('Region') }}</label
                    >
                    <select
                        id="festival-region"
                        v-model="form.region"
                        :class="selectClass"
                        @change="apply()"
                    >
                        <option :value="null">{{ t('All regions') }}</option>
                        <option
                            v-for="region in regions"
                            :key="region"
                            :value="region"
                        >
                            {{ t(region) }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="festival-tradition"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('Tradition / convention') }}</label
                    >
                    <select
                        id="festival-tradition"
                        v-model="form.tradition"
                        :class="selectClass"
                        @change="apply()"
                    >
                        <option :value="null">{{ t('All traditions') }}</option>
                        <option
                            v-for="tradition in traditions"
                            :key="tradition"
                            :value="tradition"
                        >
                            {{ t(tradition) }}
                        </option>
                    </select>
                </div>
            </div>
            <ActiveFilters :chips="chips" @remove="remove" @clear="clearAll" />
        </section>

        <!-- List view (primary, accessible) -->
        <template v-if="form.view === 'list'">
            <p
                v-if="upcomingMonth && months.length > 1"
                class="-mb-4 flex justify-end"
            >
                <a
                    :href="`#month-${upcomingMonth}`"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-gold/40 bg-gold/10 px-4 text-sm font-medium text-gold transition hover:bg-gold/15 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    >{{ t('Jump to upcoming festivals') }}
                    <ChevronRight class="size-4" aria-hidden="true"
                /></a>
            </p>
            <div v-if="months.length" class="grid gap-10">
                <section
                    v-for="group in months"
                    :key="group.month"
                    :aria-labelledby="`month-${group.month}`"
                    class="scroll-mt-32 lg:scroll-mt-40"
                >
                    <h2
                        :id="`month-${group.month}`"
                        class="flex items-center gap-3 text-xl font-bold"
                    >
                        {{ group.label }}
                        <span
                            class="h-px flex-1 bg-border"
                            aria-hidden="true"
                        />
                    </h2>
                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        <FestivalCard
                            v-for="occurrence in group.items"
                            :key="occurrence.id"
                            :occurrence="occurrence"
                            :today="today"
                            with-calendar
                        />
                    </div>
                </section>
            </div>
            <EmptyState
                v-else
                :icon="CalendarRange"
                :title="
                    regions.length || chips.length
                        ? t('No festivals match these filters')
                        : t('No reviewed festival dates for :year', { year })
                "
                :description="
                    regions.length || chips.length
                        ? t(
                              'Try another search, deity, region or tradition — coverage differs by region.',
                          )
                        : t(
                              'Dates are added only after review for each year and region.',
                          )
                "
            >
                <button
                    v-if="chips.length"
                    type="button"
                    class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                    @click="clearAll"
                >
                    {{ t('Clear filters') }}
                </button>
                <Link
                    v-if="year !== currentYear"
                    :href="festivalsIndex.url({ locale })"
                    class="rounded-full border border-border px-4 py-2 text-sm font-medium"
                    >{{ t('See :year festivals', { year: currentYear }) }}</Link
                >
            </EmptyState>
        </template>

        <!-- Calendar grid -->
        <section
            v-else
            class="rounded-2xl border border-border bg-card p-4 sm:p-6"
            :aria-label="t('Calendar view')"
        >
            <div class="flex items-center justify-between gap-3">
                <button
                    type="button"
                    class="grid size-10 place-items-center rounded-full border border-border disabled:opacity-40"
                    :disabled="gridMonth.month === 1"
                    :aria-label="t('Previous month')"
                    @click="stepMonth(-1)"
                >
                    <ChevronLeft class="size-4" />
                </button>
                <h2 class="text-lg font-bold" aria-live="polite">
                    {{ gridMonth.label }} {{ year }}
                </h2>
                <button
                    type="button"
                    class="grid size-10 place-items-center rounded-full border border-border disabled:opacity-40"
                    :disabled="gridMonth.month === 12"
                    :aria-label="t('Next month')"
                    @click="stepMonth(1)"
                >
                    <ChevronRight class="size-4" />
                </button>
            </div>
            <p class="mt-2 text-center text-xs text-muted-foreground">
                {{
                    t(
                        'The list view shows the same dates in an accessible format.',
                    )
                }}
            </p>
            <div
                class="mt-4 grid grid-cols-7 gap-1 text-center text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                aria-hidden="true"
            >
                <span v-for="weekday in weekdays" :key="weekday">{{
                    weekday
                }}</span>
            </div>
            <div class="mt-1 grid grid-cols-7 gap-1">
                <div
                    v-for="(cell, index) in gridMonth.cells"
                    :key="index"
                    class="min-h-16 rounded-lg p-1 text-left sm:min-h-24 sm:p-1.5"
                    :class="
                        cell.day
                            ? cell.iso === today
                                ? 'bg-primary/15 ring-1 ring-primary/40'
                                : 'bg-muted/40'
                            : ''
                    "
                >
                    <template v-if="cell.day">
                        <span
                            class="text-xs font-semibold"
                            :aria-label="cell.iso ? date(cell.iso) : undefined"
                            >{{ cell.day }}</span
                        >
                        <ul class="mt-1 grid gap-0.5">
                            <li v-for="item in cell.items" :key="item.id">
                                <Link
                                    v-if="item.festival"
                                    :href="
                                        festivalShow.url({
                                            locale,
                                            year: item.year,
                                            slug: item.festival.slug,
                                        })
                                    "
                                    class="block truncate rounded px-1 py-0.5 text-[10px] leading-tight font-medium sm:text-[11px]"
                                    :style="{
                                        background: `${item.festival.accent ?? '#FFC83D'}30`,
                                    }"
                                    :title="item.festival.name"
                                    >{{ item.festival.name }}</Link
                                >
                            </li>
                        </ul>
                    </template>
                </div>
            </div>
        </section>

        <p class="text-xs text-muted-foreground">
            {{
                t(
                    'Dates follow the conventions shown on each card. Confirm local observance with your family tradition or temple.',
                )
            }}
        </p>
    </div>
</template>
