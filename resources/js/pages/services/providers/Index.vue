<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Scale, Star, Users } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ProviderCard from '@/components/cards/ProviderCard.vue';
import ActiveFilters from '@/components/public/ActiveFilters.vue';
import FilterDrawer from '@/components/public/FilterDrawer.vue';
import FilterOptions from '@/components/public/FilterOptions.vue';
import ListingToolbar from '@/components/public/ListingToolbar.vue';
import RecentlyViewed from '@/components/public/RecentlyViewed.vue';
import ProviderCompare from '@/components/services/ProviderCompare.vue';
import DemoNotice from '@/components/site/DemoNotice.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import Pagination from '@/components/site/Pagination.vue';
import SkeletonCards from '@/components/site/SkeletonCards.vue';
import DomainTabs from '@/components/services/DomainTabs.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { serviceUrl } from '@/lib/links';
import {
    experts as astrologyExperts,
    landing as astrologyLanding,
} from '@/routes/astrology';
import { index as poojasIndex } from '@/routes/poojas';
import { index as priestsIndex } from '@/routes/priests';
import {
    experts as vastuExperts,
    landing as vastuLanding,
} from '@/routes/vastu';
import type { DeliveryMode, Paginated, ServiceDomain } from '@/types/domain';
import type {
    DirectoryEntry,
    DirectoryFacets,
    DirectoryFilters,
} from '@/types/services';

const props = defineProps<{
    domain: ServiceDomain;
    providers: Paginated<DirectoryEntry>;
    filters: DirectoryFilters;
    facets: DirectoryFacets;
    modes: DeliveryMode[];
}>();

const page = usePage();
const { t } = useTrans();
const { duration } = useFormat();

const state = reactive<DirectoryFilters>({ ...props.filters });
watch(
    () => props.filters,
    (filters) => Object.assign(state, filters),
);
const loading = ref(false);
const filtersOpen = ref(false);

/** Up to three providers picked for side-by-side comparison (kept while filtering). */
const MAX_COMPARE = 3;
const compared = ref<DirectoryEntry[]>([]);
const isCompared = (id: number) =>
    compared.value.some((entry) => entry.provider.id === id);
const toggleCompare = (entry: DirectoryEntry) => {
    if (isCompared(entry.provider.id)) {
        compared.value = compared.value.filter(
            (item) => item.provider.id !== entry.provider.id,
        );
    } else if (compared.value.length < MAX_COMPARE) {
        compared.value = [...compared.value, entry];
    }
};

/** Filter keys that narrow results (search and sort are handled separately). */
const filterKeys = [
    'language',
    'mode',
    'city',
    'service',
    'price',
    'rating',
    'tradition',
    'specialization',
] as const;

const listUrl = computed(() =>
    props.domain === 'pooja'
        ? priestsIndex.url()
        : props.domain === 'astrology'
          ? astrologyExperts.url()
          : vastuExperts.url(),
);

const copy = computed(
    () =>
        ({
            pooja: {
                eyebrow: t('Pooja & priests'),
                title: t('Find a verified priest'),
                subtitle: t(
                    'Priests whose identity, training references and service areas we have verified. Filter by language, city and the rituals they perform.',
                ),
                crumb: t('Priests'),
                root: { label: t('Poojas'), href: poojasIndex.url() },
                noun: t('priests'),
                packages: t('Poojas offered'),
            },
            astrology: {
                eyebrow: t('Astrology appointments'),
                title: t('Astrologers for scheduled sessions'),
                subtitle: t(
                    'Book a scheduled video or phone appointment at a fixed session price. No chat queues, no per-minute billing.',
                ),
                crumb: t('Experts'),
                root: { label: t('Astrology'), href: astrologyLanding.url() },
                noun: t('astrologers'),
                packages: t('Fixed session prices'),
            },
            vastu: {
                eyebrow: t('Vastu consultations'),
                title: t('Vastu experts'),
                subtitle: t(
                    'Verified experts for online plan reviews and on-site visits in supported cities.',
                ),
                crumb: t('Experts'),
                root: { label: t('Vastu'), href: vastuLanding.url() },
                noun: t('Vastu experts'),
                packages: t('Packages'),
            },
        })[props.domain],
);

const tabs = computed(() =>
    props.domain === 'pooja'
        ? [
              { label: t('Poojas'), href: poojasIndex.url(), active: false },
              { label: t('Priests'), href: priestsIndex.url(), active: true },
          ]
        : [
              {
                  label: t('Overview'),
                  href: copy.value.root.href,
                  active: false,
              },
              { label: t('Experts'), href: listUrl.value, active: true },
          ],
);

const activeCount = computed(
    () =>
        filterKeys.filter((key) => state[key] !== null).length +
        (state.q ? 1 : 0),
);
const hasFilters = computed(() => activeCount.value > 0);

const priceLabels: Record<string, string> = {
    'upto-1000': 'Up to ₹1,000',
    '1000-2000': '₹1,000 – ₹2,000',
    '2000-plus': 'Above ₹2,000',
};

const serviceLabel = computed(() =>
    props.domain === 'vastu' ? t('Package') : t('Pooja performed'),
);

const serviceOptions = computed(() => [
    {
        value: null,
        label: props.domain === 'vastu' ? t('Any package') : t('Any pooja'),
    },
    ...props.facets.services.map((s) => ({ value: s.slug, label: s.title })),
]);

const traditionOptions = computed(() => [
    { value: null, label: t('Any tradition') },
    ...props.facets.traditions.map((value) => ({ value, label: t(value) })),
]);

const priceOptions = computed(() => [
    { value: null, label: t('Any session price') },
    ...props.facets.prices.map((value) => ({
        value,
        label: t(priceLabels[value] ?? value),
    })),
]);

const ratingOptions = computed(() => [
    { value: null, label: t('Any rating') },
    ...props.facets.ratings.map((value) => ({
        value,
        label: t(':rating★ & up', { rating: value }),
    })),
]);

const sortOptions = computed(() => [
    { value: 'experience', label: t('Most experienced') },
    ...(props.facets.ratings.length
        ? [{ value: 'rating', label: t('Highest rated') }]
        : []),
    { value: 'name', label: t('Name A–Z') },
]);

const modeLabels: Record<string, string> = {
    home: 'At your home',
    online: 'Online video',
    on_site: 'On-site visit',
    phone: 'Phone call',
};

const chips = computed(() => {
    const list: { key: string; label: string }[] = [];

    if (state.q) {
        list.push({ key: 'q', label: `“${state.q}”` });
    }

    filterKeys.forEach((key) => {
        const value = state[key];

        if (!value) {
            return;
        }

        const label = {
            language: () => t(value),
            mode: () => t(modeLabels[value] ?? value),
            city: () =>
                props.facets.cities.find((c) => c.slug === value)?.name ??
                value,
            service: () =>
                props.facets.services.find((s) => s.slug === value)?.title ??
                value,
            price: () => t(priceLabels[value] ?? value),
            rating: () => t(':rating★ & up', { rating: value }),
            tradition: () => t(value),
            specialization: () => t(value),
        }[key]();

        list.push({ key, label });
    });

    return list;
});

const resultLabel = computed(() =>
    t(':count verified :noun', {
        count: props.providers.total,
        noun: copy.value.noun,
    }),
);

function apply() {
    const query: Record<string, string> = {};

    if (state.q) {
        query.q = state.q;
    }

    filterKeys.forEach((key) => {
        const value = state[key];

        if (value) {
            query[key] = String(value);
        }
    });

    if (state.sort && state.sort !== 'experience') {
        query.sort = state.sort;
    }

    router.get(listUrl.value, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

function set<K extends keyof DirectoryFilters>(
    key: K,
    value: DirectoryFilters[K],
) {
    state[key] = value;
    apply();
}

function remove(key: string) {
    if (key === 'q') {
        set('q', '');
    } else {
        set(key as (typeof filterKeys)[number], null);
    }
}

function clearAll() {
    filterKeys.forEach((key) => (state[key] = null));
    state.q = '';
    apply();
}
</script>

<template>
    <Head :title="copy.title">
        <meta name="description" :content="copy.subtitle" />
    </Head>

    <PageHeader
        compact
        :image="stock.lightingDiya"
        :eyebrow="copy.eyebrow"
        :title="copy.title"
        :subtitle="copy.subtitle"
        :breadcrumbs="[
            { label: t('Home'), href: `/${page.props.locale}` },
            copy.root,
            { label: copy.crumb },
        ]"
    >
        <template #actions>
            <DomainTabs :tabs="tabs" :label="t('Section navigation')" />
        </template>
    </PageHeader>

    <div class="container-page py-8 sm:py-10">
        <div class="grid gap-8 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <FilterDrawer
                id="provider-filters"
                v-model:open="filtersOpen"
                :result-label="resultLabel"
                :active-count="activeCount"
                @clear="clearAll"
            >
                <FilterOptions
                    :label="t('Mode')"
                    :options="[
                        { value: null, label: t('Any mode') },
                        ...modes.map((m) => ({
                            value: m,
                            label: t(modeLabels[m]),
                        })),
                    ]"
                    :model-value="state.mode"
                    @update:model-value="
                        set('mode', $event as DeliveryMode | null)
                    "
                />
                <FilterOptions
                    v-if="facets.languages.length"
                    :label="t('Language')"
                    :options="[
                        { value: null, label: t('Any language') },
                        ...facets.languages.map((l) => ({
                            value: l,
                            label: t(l),
                        })),
                    ]"
                    :model-value="state.language"
                    @update:model-value="set('language', $event)"
                />
                <FilterOptions
                    v-if="facets.ratings.length"
                    :label="t('Verified rating')"
                    :options="ratingOptions"
                    :model-value="state.rating"
                    @update:model-value="set('rating', $event)"
                />
                <FilterOptions
                    v-if="facets.prices.length"
                    :label="t('Session price')"
                    :options="priceOptions"
                    :model-value="state.price"
                    @update:model-value="set('price', $event)"
                />
                <FilterOptions
                    v-if="facets.cities.length"
                    :label="
                        domain === 'pooja'
                            ? t('Serves city')
                            : t('On-site in city')
                    "
                    :options="[
                        { value: null, label: t('Any city') },
                        ...facets.cities.map((c) => ({
                            value: c.slug,
                            label: c.name,
                        })),
                    ]"
                    :model-value="state.city"
                    @update:model-value="set('city', $event)"
                />
                <FilterOptions
                    v-if="facets.services.length"
                    :label="serviceLabel"
                    :options="serviceOptions"
                    :model-value="state.service"
                    @update:model-value="set('service', $event)"
                />
                <FilterOptions
                    v-if="facets.specializations.length"
                    :label="t('Specialisation')"
                    :options="[
                        { value: null, label: t('Any') },
                        ...facets.specializations.map((s) => ({
                            value: s,
                            label: t(s),
                        })),
                    ]"
                    :model-value="state.specialization"
                    @update:model-value="set('specialization', $event)"
                />
                <FilterOptions
                    v-if="facets.traditions.length"
                    :label="t('Tradition')"
                    :options="traditionOptions"
                    :model-value="state.tradition"
                    @update:model-value="set('tradition', $event)"
                />
            </FilterDrawer>

            <div class="flex min-w-0 flex-col gap-5">
                <ListingToolbar
                    id-prefix="provider"
                    :search="state.q"
                    :search-label="t('Search by name')"
                    :search-placeholder="t('Search by name')"
                    :result-label="resultLabel"
                    :sort="state.sort"
                    :sort-options="sortOptions"
                    :filter-count="activeCount"
                    :loading="loading"
                    with-filter-toggle
                    @search="set('q', $event)"
                    @sort="set('sort', $event)"
                    @open-filters="filtersOpen = true"
                />
                <ActiveFilters
                    :chips="chips"
                    @remove="remove"
                    @clear="clearAll"
                />
                <RecentlyViewed :kinds="['provider', 'service']" />

                <SkeletonCards
                    v-if="loading"
                    :count="4"
                    :label="t('Loading providers')"
                />

                <template v-else>
                    <div
                        v-if="providers.data.length"
                        class="grid grid-cols-1 gap-6 xl:grid-cols-2"
                    >
                        <article
                            v-for="entry in providers.data"
                            :key="entry.provider.id"
                            class="flex flex-col gap-3"
                        >
                            <ProviderCard
                                :provider="entry.provider"
                                :next-available="entry.next_available ?? null"
                                with-availability
                                class="flex-1"
                            />
                            <button
                                type="button"
                                class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border px-3 text-sm font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                                :class="
                                    isCompared(entry.provider.id)
                                        ? 'border-gold/60 bg-gold/10 text-gold'
                                        : 'border-border text-muted-foreground hover:border-primary/50 hover:text-foreground'
                                "
                                :aria-pressed="isCompared(entry.provider.id)"
                                :disabled="
                                    !isCompared(entry.provider.id) &&
                                    compared.length >= MAX_COMPARE
                                "
                                @click="toggleCompare(entry)"
                            >
                                <Scale class="size-4" aria-hidden="true" />
                                {{
                                    isCompared(entry.provider.id)
                                        ? t('Added to compare')
                                        : compared.length >= MAX_COMPARE
                                          ? t('Compare is full (3)')
                                          : t('Compare')
                                }}
                            </button>
                            <div
                                v-if="entry.packages.length || entry.rating"
                                class="rounded-2xl border border-border bg-card/60 p-4"
                            >
                                <p
                                    v-if="entry.rating"
                                    class="mb-3 inline-flex items-center gap-1.5 text-sm"
                                >
                                    <Star
                                        class="size-4 fill-gold text-gold"
                                        aria-hidden="true"
                                    />
                                    <span class="font-semibold">{{
                                        entry.rating.average.toFixed(1)
                                    }}</span>
                                    <span class="text-muted-foreground">{{
                                        t(':count verified reviews', {
                                            count: entry.rating.count,
                                        })
                                    }}</span>
                                </p>
                                <template v-if="entry.packages.length">
                                    <p
                                        class="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                    >
                                        {{ copy.packages }}
                                    </p>
                                    <ul
                                        class="flex flex-col divide-y divide-border/70"
                                    >
                                        <li
                                            v-for="pkg in entry.packages.slice(
                                                0,
                                                4,
                                            )"
                                            :key="pkg.id"
                                            class="flex items-center justify-between gap-3 py-2 text-sm"
                                        >
                                            <Link
                                                :href="
                                                    serviceUrl(
                                                        page.props.locale,
                                                        pkg,
                                                    )
                                                "
                                                class="min-w-0 truncate font-medium transition hover:text-gold"
                                                >{{ pkg.title }}</Link
                                            >
                                            <span
                                                class="shrink-0 text-muted-foreground"
                                            >
                                                {{
                                                    duration(
                                                        pkg.duration_minutes,
                                                    )
                                                }}
                                                ·
                                                <span
                                                    class="font-semibold"
                                                    :class="
                                                        pkg.pricing_type ===
                                                        'fixed'
                                                            ? 'text-foreground'
                                                            : 'text-gold'
                                                    "
                                                    >{{
                                                        pkg.pricing_type ===
                                                        'fixed'
                                                            ? pkg.price_label
                                                            : t(
                                                                  'Quote after review',
                                                              )
                                                    }}</span
                                                >
                                            </span>
                                        </li>
                                    </ul>
                                    <p
                                        v-if="entry.packages.length > 4"
                                        class="mt-2 text-xs text-muted-foreground"
                                    >
                                        {{
                                            t('+:count more on the profile', {
                                                count:
                                                    entry.packages.length - 4,
                                            })
                                        }}
                                    </p>
                                </template>
                            </div>
                        </article>
                    </div>

                    <EmptyState
                        v-else-if="!hasFilters"
                        :title="
                            t('No verified :noun are listed yet', {
                                noun: copy.noun,
                            })
                        "
                        :description="
                            t(
                                'We only list providers after verification. This is not an outage — please check back soon.',
                            )
                        "
                        :icon="Users"
                    />
                    <EmptyState
                        v-else
                        :title="
                            t('No :noun match these filters', {
                                noun: copy.noun,
                            })
                        "
                        :description="
                            t(
                                'Try another language, city, price or package, or clear the filters.',
                            )
                        "
                        :icon="BadgeCheck"
                    >
                        <Button variant="outline" @click="clearAll">{{
                            t('Clear all filters')
                        }}</Button>
                    </EmptyState>

                    <Pagination
                        :links="providers.links"
                        :from="providers.from"
                        :to="providers.to"
                        :total="providers.total"
                    />
                </template>

                <div v-if="compared.length" class="h-16" aria-hidden="true" />
                <DemoNotice
                    :message="
                        t(
                            'Provider profiles are fictional pilot samples. Verification details show what was checked and when.',
                        )
                    "
                />
            </div>
        </div>
    </div>
    <ProviderCompare
        :entries="compared"
        :packages-label="copy.packages"
        @remove="
            (id) =>
                (compared = compared.filter((item) => item.provider.id !== id))
        "
        @clear="compared = []"
    />
</template>
