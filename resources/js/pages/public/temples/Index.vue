<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Link, router } from '@inertiajs/vue3';
import { Accessibility, Info, MapPinOff } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import TempleCard from '@/components/cards/TempleCard.vue';
import ActiveFilters from '@/components/public/ActiveFilters.vue';
import RecentlyViewed from '@/components/public/RecentlyViewed.vue';
import FilterDrawer from '@/components/public/FilterDrawer.vue';
import ListingToolbar from '@/components/public/ListingToolbar.vue';
import SeoHead from '@/components/public/SeoHead';
import EmptyState from '@/components/site/EmptyState.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import Pagination from '@/components/site/Pagination.vue';
import SkeletonCards from '@/components/site/SkeletonCards.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    index as templesIndex,
    location as templesLocation,
} from '@/routes/temples';
import type {
    CitySummary,
    Paginated,
    TempleCard as TempleCardType,
} from '@/types/domain';
import type { CityWithCount, Option, SeoMeta } from '@/types/public';

type Filters = {
    q: string;
    state: string | null;
    city: string | null;
    deity: string | null;
    tradition: string | null;
    accessible: boolean;
    sort: string;
};

const props = defineProps<{
    seo: SeoMeta;
    temples: Paginated<TempleCardType>;
    filters: Filters;
    facets: {
        states: Option[];
        cities: CityWithCount[];
        deities: string[];
        traditions: string[];
        with_accessibility: number;
    };
    coverage: {
        total: number;
        selected_city_has_records: boolean | null;
        selected_city: CitySummary | null;
    };
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const form = reactive<Filters>({ ...props.filters });
watch(
    () => props.filters,
    (filters) => Object.assign(form, filters),
);
const showFilters = ref(false);
const loading = ref(false);
const selectClass =
    'h-11 w-full rounded-xl border border-border bg-background/60 px-3 text-sm text-foreground transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none [&>option]:bg-card';

const visibleCities = computed(() =>
    props.facets.cities.filter(
        (city) => !form.state || city.state_slug === form.state,
    ),
);

const activeChips = computed(() => {
    const chips: { key: string; label: string }[] = [];

    if (props.filters.q)
        chips.push({ key: 'q', label: `“${props.filters.q}”` });
    if (props.filters.state)
        chips.push({
            key: 'state',
            label:
                props.facets.states.find((s) => s.value === props.filters.state)
                    ?.label ?? props.filters.state,
        });
    if (props.filters.city)
        chips.push({
            key: 'city',
            label:
                props.facets.cities.find((c) => c.slug === props.filters.city)
                    ?.name ?? props.filters.city,
        });
    if (props.filters.deity)
        chips.push({ key: 'deity', label: t(props.filters.deity) });
    if (props.filters.tradition)
        chips.push({ key: 'tradition', label: t(props.filters.tradition) });
    if (props.filters.accessible)
        chips.push({ key: 'accessible', label: t('Has accessibility notes') });

    return chips;
});

const nearbyWithRecords = computed(() =>
    props.facets.cities
        .filter(
            (city) => city.temple_count > 0 && city.slug !== props.filters.city,
        )
        .slice(0, 6),
);

const activeCount = computed(() => activeChips.value.length);

const sortOptions = computed(() => [
    { value: 'name', label: t('Name A–Z') },
    { value: 'recently-checked', label: t('Recently checked') },
]);

function apply() {
    const query: Record<string, string> = {};

    (['q', 'state', 'city', 'deity', 'tradition'] as const).forEach((key) => {
        if (form[key]) {
            query[key] = String(form[key]);
        }
    });

    if (form.accessible) {
        query.accessible = '1';
    }

    if (form.sort !== 'name') {
        query.sort = form.sort;
    }

    router.get(templesIndex.url({ locale: locale.value }), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['temples', 'filters', 'coverage', 'seo'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

function setField<K extends keyof Filters>(key: K, value: Filters[K]) {
    form[key] = value;
    apply();
}

function remove(key: string) {
    if (key === 'q') {
        form.q = '';
    } else if (key === 'accessible') {
        form.accessible = false;
    } else {
        form[key as 'state' | 'city' | 'deity' | 'tradition'] = null;
    }

    apply();
}

function clearAll() {
    Object.assign(form, {
        q: '',
        state: null,
        city: null,
        deity: null,
        tradition: null,
        accessible: false,
    });
    apply();
}

watch(
    () => form.state,
    () => {
        if (
            form.city &&
            !visibleCities.value.some((city) => city.slug === form.city)
        ) {
            form.city = null;
        }
    },
);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        compact
        :image="stock.gopuram2"
        :eyebrow="t('Temple directory')"
        :title="t('Find a temple')"
        :subtitle="
            t(
                'Reviewed, informational listings with visitor notes, sources and last-checked dates. Temple Astro does not sell darshan, seva or donations.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Temples') },
        ]"
    />

    <div class="container-page py-8 sm:py-10">
        <div class="grid gap-8 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <FilterDrawer
                id="temple-filters"
                v-model:open="showFilters"
                :result-label="
                    t('Show :count temples', { count: temples.total })
                "
                :active-count="activeCount"
                @clear="clearAll"
            >
                <div class="grid gap-1.5">
                    <label
                        for="temple-state"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('State') }}</label
                    >
                    <select
                        id="temple-state"
                        v-model="form.state"
                        :class="selectClass"
                        @change="apply"
                    >
                        <option :value="null">{{ t('All states') }}</option>
                        <option
                            v-for="state in facets.states"
                            :key="state.value"
                            :value="state.value"
                        >
                            {{ state.label }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="temple-city"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('City') }}</label
                    >
                    <select
                        id="temple-city"
                        v-model="form.city"
                        :class="selectClass"
                        @change="apply"
                    >
                        <option :value="null">{{ t('All cities') }}</option>
                        <option
                            v-for="city in visibleCities"
                            :key="city.slug"
                            :value="city.slug"
                        >
                            {{ city.name }} ({{ city.temple_count }})
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="temple-deity"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('Deity') }}</label
                    >
                    <select
                        id="temple-deity"
                        v-model="form.deity"
                        :class="selectClass"
                        @change="apply"
                    >
                        <option :value="null">{{ t('All deities') }}</option>
                        <option
                            v-for="deity in facets.deities"
                            :key="deity"
                            :value="deity"
                        >
                            {{ t(deity) }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-1.5">
                    <label
                        for="temple-tradition"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ t('Tradition') }}</label
                    >
                    <select
                        id="temple-tradition"
                        v-model="form.tradition"
                        :class="selectClass"
                        @change="apply"
                    >
                        <option :value="null">
                            {{ t('All traditions') }}
                        </option>
                        <option
                            v-for="tradition in facets.traditions"
                            :key="tradition"
                            :value="tradition"
                        >
                            {{ t(tradition) }}
                        </option>
                    </select>
                </div>
                <label
                    v-if="facets.with_accessibility"
                    for="temple-accessible"
                    class="flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-background/40 p-3 transition hover:border-primary/50"
                >
                    <input
                        id="temple-accessible"
                        type="checkbox"
                        class="mt-0.5 size-4 accent-[var(--primary)]"
                        :checked="form.accessible"
                        @change="
                            setField(
                                'accessible',
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    <span class="text-sm">
                        <span class="flex items-center gap-1.5 font-medium">
                            <Accessibility
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            {{ t('Has accessibility notes') }}
                        </span>
                        <span class="text-xs text-muted-foreground">{{
                            t('Ramps, steps, seating and assistance details.')
                        }}</span>
                    </span>
                </label>
            </FilterDrawer>

            <!-- Results -->
            <div class="flex min-w-0 flex-col gap-5">
                <ListingToolbar
                    id-prefix="temple"
                    :search="form.q"
                    :search-label="t('Name or alias')"
                    :search-placeholder="t('Search e.g. Simhachalam, Balaji')"
                    :result-label="
                        temples.total === 1
                            ? t('1 temple')
                            : t(':count temples', { count: temples.total })
                    "
                    :sort="form.sort"
                    :sort-options="sortOptions"
                    :filter-count="activeCount"
                    :loading="loading"
                    with-filter-toggle
                    @search="setField('q', $event)"
                    @sort="setField('sort', $event)"
                    @open-filters="showFilters = true"
                />
                <ActiveFilters
                    :chips="activeChips"
                    @remove="remove"
                    @clear="clearAll"
                />
                <RecentlyViewed :kinds="['temple', 'pilgrimage']" />

                <SkeletonCards
                    v-if="loading"
                    :count="6"
                    :label="t('Loading temples')"
                />

                <div
                    v-else-if="temples.data.length"
                    class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <TempleCard
                        v-for="temple in temples.data"
                        :key="temple.id"
                        :temple="temple"
                    />
                </div>

                <template
                    v-else-if="
                        coverage.selected_city_has_records === false &&
                        coverage.selected_city
                    "
                >
                    <EmptyState
                        :icon="MapPinOff"
                        :title="
                            t('No reviewed temple listings for :city yet', {
                                city: coverage.selected_city.name,
                            })
                        "
                        :description="
                            t(
                                'This is a gap in our coverage, not a sign that there are no temples. Try a nearby city or tell us about a temple to add.',
                            )
                        "
                    >
                        <Link
                            v-for="city in nearbyWithRecords"
                            :key="city.slug"
                            :href="
                                templesLocation.url({
                                    locale,
                                    state: city.state_slug,
                                    city: city.slug,
                                })
                            "
                            class="rounded-full border border-border px-4 py-2 text-sm font-medium transition hover:border-gold/50"
                            >{{ city.name }} ({{ city.temple_count }})</Link
                        >
                        <Link
                            :href="lp('/contact?topic=content_correction')"
                            class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                            >{{ t('Suggest a temple') }}</Link
                        >
                    </EmptyState>
                </template>

                <EmptyState
                    v-else
                    :title="t('No temples match these filters')"
                    :description="
                        t(
                            'Try a different spelling or remove a filter. Aliases such as “Balaji” or “Simhadri Appanna” also work.',
                        )
                    "
                >
                    <button
                        type="button"
                        class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                        @click="clearAll"
                    >
                        {{ t('Clear all filters') }}
                    </button>
                </EmptyState>

                <Pagination
                    v-if="!loading"
                    :links="temples.links"
                    :from="temples.from"
                    :to="temples.to"
                    :total="temples.total"
                />

                <p
                    class="flex items-start gap-2 rounded-xl border border-border/70 bg-card/40 px-4 py-3 text-xs text-muted-foreground"
                >
                    <Info
                        class="mt-0.5 size-4 shrink-0 text-info"
                        aria-hidden="true"
                    />
                    {{
                        t(
                            'A listing or external link does not mean Temple Astro is affiliated with or endorsed by a temple. Always confirm timings and rules with the temple before visiting.',
                        )
                    }}
                </p>
            </div>
        </div>
    </div>
</template>
