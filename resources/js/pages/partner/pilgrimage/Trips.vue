<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BellRing,
    ChevronRight,
    Flower2,
    MapPin,
    SearchX,
    Send,
    Ticket,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import FilterField from '@/components/partner/FilterField.vue';
import ListSkeleton from '@/components/partner/ListSkeleton.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerPagination from '@/components/partner/PartnerPagination.vue';
import PartnerSearch from '@/components/partner/PartnerSearch.vue';
import PartnerTabs from '@/components/partner/PartnerTabs.vue';
import PartnerToolbar from '@/components/partner/PartnerToolbar.vue';
import { usePartnerFilters } from '@/components/partner/usePartnerFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { Pagination } from '@/types/partner';
import type { OperatorTripRow } from '@/types/pilgrimage';

type Tab = 'open' | 'confirmed' | 'closed';

const props = defineProps<{
    tab: Tab;
    filters: { q: string; departure: string; sort: string };
    trips: OperatorTripRow[];
    pagination: Pagination;
    counts: Record<Tab, number>;
    departures: { value: number; starts_on: string; package: string }[];
}>();

const { t } = useTrans();
const { date, relative } = useFormat();
const { filters, apply, clear, activeCount, hrefWith, loading } =
    usePartnerFilters(
        '/partner/trips',
        { tab: props.tab === 'open' ? '' : props.tab, ...props.filters },
        ['tab', 'sort'],
    );

const tabs = computed(() =>
    (
        [
            { key: 'open', label: t('Open requests'), urgent: true },
            { key: 'confirmed', label: t('Confirmed') },
            { key: 'closed', label: t('Closed') },
        ] as { key: Tab; label: string; urgent?: boolean }[]
    ).map((tab) => ({
        ...tab,
        count: props.counts[tab.key],
        active: props.tab === tab.key,
        href: hrefWith({ tab: tab.key === 'open' ? '' : tab.key }),
    })),
);

const departureOptions = computed(() =>
    props.departures.map((departure) => ({
        value: departure.value,
        label: `${date(departure.starts_on)} · ${departure.package}`,
    })),
);

const sortOptions = computed(() => [
    { value: 'soonest', label: t('Departure: soonest first') },
    { value: 'latest', label: t('Departure: latest first') },
    { value: 'newest', label: t('Newest requests first') },
]);
</script>

<template>
    <Head :title="t('Trip requests')" />

    <div class="flex flex-col gap-5">
        <PartnerPageHeader
            :title="t('Trip requests')"
            :description="
                t(
                    'Send an exact offer. Traveller names are shared once the devotee pays and the trip is confirmed.',
                )
            "
        />

        <PartnerTabs :label="t('Trip tabs')" :tabs="tabs" />

        <PartnerToolbar
            :label="t('Filter trips')"
            :active="activeCount"
            @clear="clear"
        >
            <template #search>
                <PartnerSearch
                    id="trip-search"
                    v-model="filters.q"
                    :label="t('Search by reference or package')"
                />
            </template>
            <FilterField
                v-if="departureOptions.length"
                id="trip-departure"
                :label="t('Departure')"
                wide
            >
                <NativeSelect
                    id="trip-departure"
                    v-model="filters.departure"
                    :options="departureOptions"
                    :placeholder="t('All departures')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="trip-sort" :label="t('Sort')" wide>
                <NativeSelect
                    id="trip-sort"
                    v-model="filters.sort"
                    :options="sortOptions"
                    :placeholder="t('Default order')"
                    @change="apply()"
                />
            </FilterField>
        </PartnerToolbar>

        <ListSkeleton v-if="loading" />

        <template v-else>
            <EmptyState
                v-if="!trips.length"
                :icon="activeCount ? SearchX : Ticket"
                :title="activeCount ? t('No trips match') : t('No trips here')"
                :description="
                    activeCount
                        ? t('Try another search or clear the filters.')
                        : t('Trip requests for your live packages appear here.')
                "
            >
                <Button v-if="activeCount" variant="outline" @click="clear">{{
                    t('Clear filters')
                }}</Button>
            </EmptyState>

            <ul
                v-else
                class="divide-y divide-border/70 overflow-hidden rounded-2xl border border-border bg-card"
            >
                <li v-for="trip in trips" :key="trip.id">
                    <Link
                        :href="`/partner/trips/${trip.id}`"
                        class="group flex items-center gap-3 px-4 py-3.5 transition hover:bg-muted/30 focus-visible:bg-muted/30 focus-visible:outline-none sm:gap-4 sm:px-5"
                    >
                        <div
                            class="grid w-12 shrink-0 place-items-center rounded-xl border border-border bg-background/60 py-1.5 text-center leading-none"
                            aria-hidden="true"
                        >
                            <template v-if="trip.departure">
                                <span
                                    class="text-[10px] font-semibold tracking-wide text-gold uppercase"
                                    >{{
                                        date(trip.departure, {
                                            month: 'short',
                                        })
                                    }}</span
                                >
                                <span
                                    class="mt-1 text-lg font-bold tabular-nums"
                                    >{{
                                        date(trip.departure, { day: 'numeric' })
                                    }}</span
                                >
                            </template>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="truncate font-medium">
                                    {{ trip.package }}
                                </p>
                                <span
                                    v-if="trip.has_pooja"
                                    class="inline-flex items-center gap-1 rounded-full bg-gold/15 px-2 py-0.5 text-[11px] font-medium text-gold"
                                >
                                    <Flower2
                                        class="size-3"
                                        aria-hidden="true"
                                    />
                                    {{ t('With pooja') }}
                                </span>
                            </div>
                            <p
                                class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground"
                            >
                                <span class="inline-flex items-center gap-1"
                                    ><Users
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{
                                        t(
                                            'Adults: :adults · Children: :children',
                                            {
                                                adults: trip.adults,
                                                children: trip.children,
                                            },
                                        )
                                    }}</span
                                >
                                <span
                                    v-if="trip.boarding_city"
                                    class="inline-flex items-center gap-1"
                                    ><MapPin
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{ trip.boarding_city }}</span
                                >
                                <span class="font-mono text-[11px]">{{
                                    trip.reference
                                }}</span>
                                <span>{{ relative(trip.submitted_at) }}</span>
                            </p>
                            <p
                                v-if="trip.needs.length"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{ trip.needs.join(' · ') }}
                            </p>
                            <div class="mt-2 flex flex-wrap gap-1.5 sm:hidden">
                                <StatusBadge
                                    :tone="trip.tone"
                                    :label="trip.status_label"
                                />
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <StatusBadge
                                class="hidden sm:inline-flex"
                                :tone="trip.tone"
                                :label="trip.status_label"
                            />
                            <span
                                v-if="trip.needs_offer"
                                class="hidden items-center gap-1 rounded-full bg-primary/15 px-2.5 py-1 text-xs font-medium text-info md:inline-flex"
                                ><Send class="size-3" aria-hidden="true" />{{
                                    t('Send offer')
                                }}</span
                            >
                            <span
                                v-else-if="trip.confirmed && !trip.acknowledged"
                                class="hidden items-center gap-1 rounded-full bg-gold/15 px-2.5 py-1 text-xs font-medium text-gold md:inline-flex"
                                ><BellRing
                                    class="size-3"
                                    aria-hidden="true"
                                />{{ t('Acknowledge') }}</span
                            >
                            <ChevronRight
                                class="size-4 text-muted-foreground transition group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </div>
                    </Link>
                </li>
            </ul>

            <PartnerPagination :pagination="pagination" />
        </template>
    </div>
</template>
