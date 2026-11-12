<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Head } from '@inertiajs/vue3';
import { MapPinOff, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import ActiveFilters from '@/components/public/ActiveFilters.vue';
import RecentlyViewed from '@/components/public/RecentlyViewed.vue';
import ListingToolbar from '@/components/public/ListingToolbar.vue';
import DemoNotice from '@/components/site/DemoNotice.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import Pagination from '@/components/site/Pagination.vue';
import SkeletonCards from '@/components/site/SkeletonCards.vue';
import DomainTabs from '@/components/services/DomainTabs.vue';
import ListingCard from '@/components/services/ListingCard.vue';
import PoojaFilterPanel from '@/components/services/PoojaFilterPanel.vue';
import {
    ALL_CITIES,
    poojaOptionLabels,
    usePoojaFilters,
} from '@/components/services/poojaFilters';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';
import { index as poojasIndex } from '@/routes/poojas';
import { index as priestsIndex } from '@/routes/priests';
import type { CitySummary, Paginated } from '@/types/domain';
import type {
    PoojaFacets,
    PoojaFilters,
    ServiceListing,
} from '@/types/services';

const props = defineProps<{
    services: Paginated<ServiceListing>;
    filters: PoojaFilters;
    facets: PoojaFacets;
    coverageCity: CitySummary | null;
    defaultCity: string | null;
    matchesElsewhere: number | null;
    publishedCount: number;
}>();

const { t } = useTrans();
const filtersOpen = ref(false);

const controls = usePoojaFilters({
    initial: () => props.filters,
    defaultCity: () => props.defaultCity,
    url: () => poojasIndex.url(),
});
const { loading, set, clearAll } = controls;

const chips = computed(() => controls.chips(props.facets, t));
const sortOptions = computed(() => [...poojaOptionLabels(t).sort]);

const resultLabel = computed(() =>
    props.services.total === 1
        ? t('1 pooja found')
        : t(':count poojas found', { count: props.services.total }),
);

/** Coverage city is applied as a filter (not "all cities") and has no home poojas. */
const onlineOnlyCity = computed(
    () =>
        props.filters.city !== ALL_CITIES &&
        props.coverageCity !== null &&
        !props.coverageCity.is_service_zone,
);

const tabs = computed(() => [
    { label: t('Poojas'), href: poojasIndex.url(), active: true },
    { label: t('Priests'), href: priestsIndex.url(), active: false },
]);
</script>

<template>
    <Head :title="t('Poojas & homams')">
        <meta
            name="description"
            :content="
                t(
                    'Book verified priests for homams, vratams and samskaras at home or online, with transparent prices and clear policies.',
                )
            "
        />
    </Head>

    <PageHeader
        compact
        :image="stock.havan"
        :eyebrow="t('Pooja & priests')"
        :title="t('Poojas performed by verified priests')"
        :subtitle="
            t(
                'Choose a ritual, tell us about your family and preferred time, and our team confirms a verified priest and the exact price before you pay.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: `/${$page.props.locale}` },
            { label: t('Poojas') },
        ]"
    >
        <template #actions>
            <DomainTabs :tabs="tabs" :label="t('Pooja sections')" />
        </template>
    </PageHeader>

    <div class="container-page py-8 sm:py-10">
        <div class="grid gap-8 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <PoojaFilterPanel
                v-model:open="filtersOpen"
                :controls="controls"
                :facets="facets"
                :coverage-city="coverageCity"
                :total="services.total"
                show-category
                id-prefix="pooja"
            />

            <div class="flex min-w-0 flex-col gap-5">
                <ListingToolbar
                    id-prefix="pooja"
                    :search="controls.state.q"
                    :search-label="t('Search poojas')"
                    :search-placeholder="
                        t('Search e.g. homam, vratam, griha pravesam')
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
                <RecentlyViewed :kinds="['service', 'provider']" />

                <InfoCallout
                    v-if="onlineOnlyCity && coverageCity"
                    tone="gold"
                    :title="
                        t('Home poojas are not offered in :city yet', {
                            city: coverageCity.name,
                        })
                    "
                >
                    {{
                        t(
                            'Showing online poojas you can join from anywhere. Choose “All cities” to see every pooja.',
                        )
                    }}
                </InfoCallout>

                <SkeletonCards
                    v-if="loading"
                    :count="6"
                    :label="t('Loading poojas')"
                />

                <template v-else>
                    <div
                        v-if="services.data.length"
                        class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <ListingCard
                            v-for="service in services.data"
                            :key="service.id"
                            :service="service"
                        />
                    </div>

                    <EmptyState
                        v-else-if="publishedCount === 0"
                        :title="t('No poojas are open for requests yet')"
                        :description="
                            t(
                                'We are onboarding verified priests. Please check back soon or contact support for help.',
                            )
                        "
                        :icon="Users"
                    />

                    <EmptyState
                        v-else-if="matchesElsewhere && coverageCity"
                        :title="
                            t('Not available in :city with these filters', {
                                city: coverageCity.name,
                            })
                        "
                        :description="
                            matchesElsewhere === 1
                                ? t(
                                      '1 pooja matches these filters but is not offered in :city. Home poojas are offered only in our service zones.',
                                      { city: coverageCity.name },
                                  )
                                : t(
                                      ':count poojas match these filters but are not offered in :city. Home poojas are offered only in our service zones.',
                                      {
                                          count: matchesElsewhere,
                                          city: coverageCity.name,
                                      },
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
                            t(
                                'Try another search, category, duration or price range.',
                            )
                        "
                    >
                        <Button variant="outline" @click="clearAll">{{
                            t('Clear all filters')
                        }}</Button>
                    </EmptyState>

                    <Pagination
                        :links="services.links"
                        :from="services.from"
                        :to="services.to"
                        :total="services.total"
                    />
                </template>

                <DemoNotice
                    :message="
                        t(
                            'Priest profiles and prices are pilot sample data. Requests are reviewed by our operations team before any payment.',
                        )
                    "
                />
            </div>
        </div>
    </div>
</template>
