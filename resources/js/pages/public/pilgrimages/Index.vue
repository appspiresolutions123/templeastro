<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { BusFront, HeartHandshake, Landmark, ShieldCheck } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import DarshanNotice from '@/components/pilgrimage/DarshanNotice.vue';
import PackageCard from '@/components/pilgrimage/PackageCard.vue';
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
import { stock } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import { index as pilgrimagesIndex } from '@/routes/pilgrimages';
import type { Paginated } from '@/types/domain';
import type { PackageCard as PackageCardType } from '@/types/pilgrimage';
import type { Option, SeoMeta } from '@/types/public';

type Filters = {
    temple: string;
    city: string;
    month: string;
    duration: string;
    budget: string;
    operator: string;
    elderly: boolean;
    sort: string;
};

const props = defineProps<{
    seo: SeoMeta;
    packages: Paginated<PackageCardType>;
    filters: Filters;
    facets: {
        temples: Option[];
        cities: Option[];
        operators: Option[];
        months: Option[];
        durations: Option[];
        budgets: Option[];
    };
    totals: { packages: number; departures: number };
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

const sortOptions = computed(() => [
    { value: 'soonest', label: t('Soonest departure') },
    { value: 'price', label: t('Lowest price') },
    { value: 'duration', label: t('Shortest trip') },
]);

const selects = computed(() => [
    {
        key: 'temple' as const,
        label: t('Temple'),
        any: t('Any temple'),
        options: props.facets.temples,
    },
    {
        key: 'city' as const,
        label: t('Departure city'),
        any: t('Any city'),
        options: props.facets.cities,
    },
    {
        key: 'month' as const,
        label: t('Month'),
        any: t('Any month'),
        options: props.facets.months,
    },
    {
        key: 'duration' as const,
        label: t('Duration'),
        any: t('Any length'),
        options: props.facets.durations,
    },
    {
        key: 'budget' as const,
        label: t('Budget per adult'),
        any: t('Any budget'),
        options: props.facets.budgets,
    },
    {
        key: 'operator' as const,
        label: t('Tour operator'),
        any: t('Any operator'),
        options: props.facets.operators,
    },
]);

const chips = computed(() => {
    const out: { key: string; label: string }[] = [];

    for (const select of selects.value) {
        const value = props.filters[select.key];

        if (value) {
            out.push({
                key: select.key,
                label:
                    select.options.find((option) => option.value === value)
                        ?.label ?? String(value),
            });
        }
    }

    if (props.filters.elderly) {
        out.push({ key: 'elderly', label: t('Elderly-friendly') });
    }

    return out;
});

function apply() {
    const query = Object.fromEntries(
        Object.entries(form)
            .filter(
                ([key, value]) =>
                    value !== '' &&
                    value !== false &&
                    !(key === 'sort' && value === 'soonest'),
            )
            .map(([key, value]) => [key, value === true ? '1' : value]),
    );

    router.get(pilgrimagesIndex.url({ locale: locale.value }), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['packages', 'filters', 'seo'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

function remove(key: string) {
    if (key === 'elderly') {
        form.elderly = false;
    } else if (key !== 'sort') {
        form[key as Exclude<keyof Filters, 'elderly' | 'sort'>] = '';
    }

    apply();
}

function setSort(value: string) {
    form.sort = value;
    apply();
}

function clearAll() {
    Object.assign(form, {
        temple: '',
        city: '',
        month: '',
        duration: '',
        budget: '',
        operator: '',
        elderly: false,
    });
    apply();
}

const promises = computed(() => [
    {
        icon: ShieldCheck,
        title: t('Verified operators'),
        body: t(
            'Licence, tax and insurance checked by the Temple Astro team before any trip is listed.',
        ),
    },
    {
        icon: Landmark,
        title: t('Add a pooja at the temple'),
        body: t(
            'Request a pooja with a verified priest near the temple, linked to your trip.',
        ),
    },
    {
        icon: HeartHandshake,
        title: t('Paced for families'),
        body: t(
            'Look for elderly-friendly trips with rest stops, lower berths and wheelchair help.',
        ),
    },
]);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        compact
        :image="stock.templeTowers"
        :eyebrow="t('Pilgrimages')"
        :title="t('Temple trips with verified tour operators')"
        :subtitle="
            t(
                'Tirumala, Arunachalam, Srisailam, Kashi and more. Compare dates, seats and what is included, add a pooja at the temple, and pay only after you accept an exact offer.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Pilgrimages') },
        ]"
    />

    <div class="container-page py-8 sm:py-10">
        <div class="grid gap-8 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <FilterDrawer
                id="pilgrimage-filters"
                v-model:open="showFilters"
                :result-label="
                    t('Show :count packages', { count: packages.total })
                "
                :active-count="chips.length"
                @clear="clearAll"
            >
                <div
                    v-for="select in selects"
                    :key="select.key"
                    class="grid gap-1.5"
                >
                    <label
                        :for="`pilgrimage-${select.key}`"
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >{{ select.label }}</label
                    >
                    <select
                        :id="`pilgrimage-${select.key}`"
                        v-model="form[select.key]"
                        :class="selectClass"
                        @change="apply"
                    >
                        <option value="">{{ select.any }}</option>
                        <option
                            v-for="option in select.options"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                </div>
                <label
                    class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border border-border bg-background/40 px-3 text-sm transition hover:border-primary/50"
                >
                    <input
                        v-model="form.elderly"
                        type="checkbox"
                        class="size-4 accent-gold"
                        @change="apply"
                    />
                    {{ t('Elderly-friendly only') }}
                </label>
            </FilterDrawer>

            <div class="flex min-w-0 flex-col gap-5">
                <ListingToolbar
                    id-prefix="pilgrimage"
                    :result-label="
                        t(':count packages', { count: packages.total })
                    "
                    :sort="form.sort"
                    :sort-options="sortOptions"
                    :filter-count="chips.length"
                    :loading="loading"
                    with-filter-toggle
                    @sort="setSort"
                    @open-filters="showFilters = true"
                />
                <ActiveFilters
                    :chips="chips"
                    @remove="remove"
                    @clear="clearAll"
                />
                <RecentlyViewed :kinds="['pilgrimage', 'temple']" />

                <SkeletonCards
                    v-if="loading"
                    :count="6"
                    :label="t('Loading packages')"
                />
                <div
                    v-else-if="packages.data.length"
                    class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <PackageCard
                        v-for="pkg in packages.data"
                        :key="pkg.id"
                        :pkg="pkg"
                    />
                </div>
                <EmptyState
                    v-else
                    :icon="BusFront"
                    :title="t('No pilgrimage packages match these filters')"
                    :description="
                        t(
                            'Try another month or departure city, or remove a filter to see all trips.',
                        )
                    "
                >
                    <button
                        type="button"
                        class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                        @click="clearAll"
                    >
                        {{ t('Show all packages') }}
                    </button>
                </EmptyState>

                <Pagination
                    v-if="!loading"
                    :links="packages.links"
                    :from="packages.from"
                    :to="packages.to"
                    :total="packages.total"
                />

                <ul class="mt-4 grid gap-3 md:grid-cols-3">
                    <li
                        v-for="item in promises"
                        :key="item.title"
                        class="flex gap-3 rounded-2xl border border-border bg-card/60 p-4"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-gold/15 text-gold"
                        >
                            <component
                                :is="item.icon"
                                class="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <div>
                            <p class="font-semibold">{{ item.title }}</p>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                {{ item.body }}
                            </p>
                        </div>
                    </li>
                </ul>

                <DarshanNotice />
            </div>
        </div>
    </div>
</template>
