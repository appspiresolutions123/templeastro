<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    ClipboardCheck,
    MapPinOff,
    MessageSquareQuote,
    ShieldCheck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ProviderCard from '@/components/cards/ProviderCard.vue';
import ActiveFilters from '@/components/public/ActiveFilters.vue';
import ListingToolbar from '@/components/public/ListingToolbar.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import SkeletonCards from '@/components/site/SkeletonCards.vue';
import ListingCard from '@/components/services/ListingCard.vue';
import PoojaFilterPanel from '@/components/services/PoojaFilterPanel.vue';
import {
    ALL_CITIES,
    poojaOptionLabels,
    usePoojaFilters,
} from '@/components/services/poojaFilters';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';
import {
    category as poojaCategory,
    index as poojasIndex,
} from '@/routes/poojas';
import type {
    CategorySummary,
    CitySummary,
    ProviderCard as ProviderCardType,
} from '@/types/domain';
import type {
    CategoryWithCount,
    PoojaFacets,
    PoojaFilters,
    ServiceListing,
} from '@/types/services';

const props = defineProps<{
    category: CategorySummary;
    services: ServiceListing[];
    filters: PoojaFilters;
    facets: PoojaFacets;
    defaultCity: string | null;
    matchesElsewhere: number | null;
    categoryCount: number;
    priests: ProviderCardType[];
    categories: CategoryWithCount[];
    coverageCity: CitySummary | null;
}>();

const { t } = useTrans();

const controls = usePoojaFilters({
    initial: () => props.filters,
    defaultCity: () => props.defaultCity,
    url: () => poojaCategory.url({ categorySlug: props.category.slug }),
    lockedCategory: props.category.slug,
});
const { loading, set, clearAll } = controls;
const filtersOpen = ref(false);
const chips = computed(() => controls.chips(props.facets, t));
const sortOptions = computed(() => [...poojaOptionLabels(t).sort]);
const resultLabel = computed(() =>
    props.services.length === 1
        ? t('1 pooja found')
        : t(':count poojas found', { count: props.services.length }),
);

const others = computed(() =>
    props.categories.filter(
        (c) => c.slug !== props.category.slug && c.services_count > 0,
    ),
);

const steps = computed(() => [
    {
        icon: ClipboardCheck,
        title: t('Share your details'),
        body: t(
            'Family names, optional gotra, venue and a preferred time window.',
        ),
    },
    {
        icon: MessageSquareQuote,
        title: t('Get an exact offer'),
        body: t(
            'Operations confirms a verified priest, the time and every fee.',
        ),
    },
    {
        icon: ShieldCheck,
        title: t('Accept and pay securely'),
        body: t(
            'Pay only after you accept. The booking is confirmed once payment is verified.',
        ),
    },
]);
</script>

<template>
    <Head :title="category.name">
        <meta
            name="description"
            :content="
                category.description ??
                t('Poojas performed by verified priests.')
            "
        />
    </Head>

    <PageHeader
        compact
        :eyebrow="t('Pooja category')"
        :title="category.name"
        :subtitle="category.description ?? ''"
        :breadcrumbs="[
            { label: t('Home'), href: `/${$page.props.locale}` },
            { label: t('Poojas'), href: poojasIndex.url() },
            { label: category.name },
        ]"
    >
        <template #meta>
            <nav
                v-if="others.length"
                :aria-label="t('Other categories')"
                class="-mx-1 mt-5 scrollbar-none flex gap-2 overflow-x-auto px-1 pb-1"
            >
                <Link
                    v-for="other in others"
                    :key="other.id"
                    :href="poojaCategory.url({ categorySlug: other.slug })"
                    class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border border-border bg-card/70 px-3.5 text-sm font-medium text-muted-foreground transition hover:border-gold/50 hover:text-foreground"
                >
                    {{ other.name }}
                    <ArrowRight class="size-3.5" aria-hidden="true" />
                </Link>
            </nav>
        </template>
    </PageHeader>

    <div class="container-page flex flex-col gap-14 py-8 sm:py-10">
        <EmptyState
            v-if="!categoryCount"
            :title="t('No offers in this category right now')"
            :description="t('Browse all poojas or check back soon.')"
        >
            <Button as-child variant="outline"
                ><Link :href="poojasIndex.url()">{{
                    t('Browse all poojas')
                }}</Link></Button
            >
        </EmptyState>

        <div v-else class="grid gap-8 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <PoojaFilterPanel
                v-model:open="filtersOpen"
                :controls="controls"
                :facets="facets"
                :coverage-city="coverageCity"
                :total="services.length"
                id-prefix="pooja-category"
            />
            <section
                class="flex min-w-0 flex-col gap-5"
                :aria-label="t('Offers in this category')"
            >
                <ListingToolbar
                    id-prefix="pooja-category"
                    :search="controls.state.q"
                    :search-label="t('Search poojas')"
                    :search-placeholder="
                        t('Search in :category', { category: category.name })
                    "
                    :result-label="resultLabel"
                    :sort="controls.state.sort"
                    :sort-options="sortOptions"
                    :filter-count="controls.activeCount.value"
                    :loading="loading"
                    with-filter-toggle
                    @search="set('q', $event)"
                    @sort="set('sort', $event)"
                    @open-filters="filtersOpen = true"
                />
                <ActiveFilters
                    :chips="chips"
                    @remove="controls.remove"
                    @clear="clearAll"
                />
                <SkeletonCards
                    v-if="loading"
                    :count="3"
                    :label="t('Loading poojas')"
                />
                <div
                    v-else-if="services.length"
                    class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3"
                >
                    <ListingCard
                        v-for="service in services"
                        :key="service.id"
                        :service="service"
                    />
                </div>
                <EmptyState
                    v-else-if="matchesElsewhere && coverageCity"
                    :title="
                        t('Not available in :city with these filters', {
                            city: coverageCity.name,
                        })
                    "
                    :description="
                        t(
                            'Home poojas are offered only in our service zones. Try online poojas or another city.',
                        )
                    "
                    :icon="MapPinOff"
                >
                    <Button
                        variant="outline"
                        @click="set('city', ALL_CITIES)"
                        >{{ t('Show all cities') }}</Button
                    >
                    <Button variant="ghost" @click="clearAll">{{
                        t('Clear all filters')
                    }}</Button>
                </EmptyState>
                <EmptyState
                    v-else
                    :title="t('No poojas match these filters')"
                    :description="
                        t('Try another search, duration or price range.')
                    "
                >
                    <Button variant="outline" @click="clearAll">{{
                        t('Clear all filters')
                    }}</Button>
                </EmptyState>
            </section>
        </div>

        <section class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('How it works')"
                :title="t('From request to confirmed pooja')"
            />
            <ol class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <li
                    v-for="(step, index) in steps"
                    :key="step.title"
                    class="flex gap-4 rounded-2xl border border-border bg-card p-5"
                >
                    <span
                        class="grid size-11 shrink-0 grid-cols-1 place-items-center rounded-xl bg-primary/12 ring-1 ring-primary/25"
                    >
                        <component
                            :is="step.icon"
                            class="size-5 text-gold"
                            aria-hidden="true"
                        />
                    </span>
                    <div>
                        <p
                            class="text-xs font-semibold tracking-wide text-gold"
                        >
                            {{ t('Step :n', { n: index + 1 }) }}
                        </p>
                        <p class="font-semibold">{{ step.title }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ step.body }}
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        <section v-if="priests.length" class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Verified priests')"
                :title="t('Priests who perform these rituals')"
            />
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <ProviderCard
                    v-for="priest in priests"
                    :key="priest.id"
                    :provider="priest"
                />
            </div>
        </section>
    </div>
</template>
