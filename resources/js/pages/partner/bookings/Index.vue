<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { SearchX, Ticket } from '@lucide/vue';
import { computed } from 'vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import BookingItem from '@/components/partner/BookingItem.vue';
import BookingViewSwitch from '@/components/partner/BookingViewSwitch.vue';
import FilterField from '@/components/partner/FilterField.vue';
import ListSkeleton from '@/components/partner/ListSkeleton.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerPagination from '@/components/partner/PartnerPagination.vue';
import PartnerSearch from '@/components/partner/PartnerSearch.vue';
import PartnerTabs from '@/components/partner/PartnerTabs.vue';
import PartnerToolbar from '@/components/partner/PartnerToolbar.vue';
import { usePartnerFilters } from '@/components/partner/usePartnerFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';
import type {
    Pagination,
    PartnerBookingRow,
    PartnerOption,
} from '@/types/partner';

type Tab = 'upcoming' | 'action' | 'past' | 'cancelled';

const props = defineProps<{
    tab: Tab;
    filters: {
        q: string;
        from: string;
        to: string;
        service: string;
        mode: string;
        sort: string;
    };
    counts: Record<Tab, number>;
    options: {
        services: PartnerOption<number>[];
        modes: PartnerOption[];
    };
    bookings: PartnerBookingRow[];
    pagination: Pagination;
}>();

const { t } = useTrans();
const { filters, apply, clear, activeCount, hrefWith, loading } =
    usePartnerFilters(
        '/partner/bookings',
        { tab: props.tab === 'upcoming' ? '' : props.tab, ...props.filters },
        ['tab', 'sort'],
    );

const tabs = computed(() =>
    (
        [
            { key: 'upcoming', label: t('Upcoming') },
            { key: 'action', label: t('To acknowledge'), urgent: true },
            { key: 'past', label: t('Past') },
            { key: 'cancelled', label: t('Cancelled') },
        ] as { key: Tab; label: string; urgent?: boolean }[]
    ).map((tab) => ({
        ...tab,
        count: props.counts[tab.key],
        active: props.tab === tab.key,
        href: hrefWith({ tab: tab.key === 'upcoming' ? '' : tab.key }),
    })),
);

const sortOptions = computed(() => [
    { value: 'soonest', label: t('Earliest first') },
    { value: 'latest', label: t('Latest first') },
]);

const emptyTitle = computed(
    () =>
        ({
            upcoming: t('No upcoming bookings'),
            action: t('Nothing to acknowledge'),
            past: t('No past bookings'),
            cancelled: t('No cancelled bookings'),
        })[props.tab],
);
</script>

<template>
    <Head :title="t('Bookings')" />

    <div class="flex flex-col gap-5">
        <PartnerPageHeader
            :title="t('Bookings')"
            :description="
                t(
                    'Assigned by the Temple Astro team. Devotee details appear once a booking is confirmed.',
                )
            "
        >
            <template #actions>
                <BookingViewSwitch active="list" />
            </template>
        </PartnerPageHeader>

        <PartnerTabs :label="t('Booking lists')" :tabs="tabs" />

        <PartnerToolbar
            :label="t('Filter bookings')"
            :active="activeCount"
            @clear="clear"
        >
            <template #search>
                <PartnerSearch
                    id="booking-search"
                    v-model="filters.q"
                    :label="t('Search by reference or service')"
                />
            </template>
            <FilterField
                v-if="options.services.length > 1"
                id="booking-service"
                :label="t('Service')"
                wide
            >
                <NativeSelect
                    id="booking-service"
                    v-model="filters.service"
                    :options="options.services"
                    :placeholder="t('All services')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField
                v-if="options.modes.length > 1"
                id="booking-mode"
                :label="t('Mode')"
            >
                <NativeSelect
                    id="booking-mode"
                    v-model="filters.mode"
                    :options="options.modes"
                    :placeholder="t('All modes')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="booking-from" :label="t('From date')">
                <Input
                    id="booking-from"
                    v-model="filters.from"
                    type="date"
                    :max="filters.to || undefined"
                    class="h-9 scheme-dark"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="booking-to" :label="t('Until date')">
                <Input
                    id="booking-to"
                    v-model="filters.to"
                    type="date"
                    :min="filters.from || undefined"
                    class="h-9 scheme-dark"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="booking-sort" :label="t('Sort')">
                <NativeSelect
                    id="booking-sort"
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
                v-if="!bookings.length"
                :icon="activeCount ? SearchX : Ticket"
                :title="activeCount ? t('No bookings match') : emptyTitle"
                :description="
                    activeCount
                        ? t('Try another search or clear the filters.')
                        : tab === 'upcoming'
                          ? t(
                                'Keep your availability open so the team can assign bookings to you.',
                            )
                          : ''
                "
            >
                <Button v-if="activeCount" variant="outline" @click="clear">{{
                    t('Clear filters')
                }}</Button>
            </EmptyState>

            <section
                v-else
                class="overflow-hidden rounded-2xl border border-border bg-card"
                :aria-label="t('Bookings')"
            >
                <p
                    class="border-b border-border/70 px-5 py-2.5 text-xs text-muted-foreground"
                >
                    {{
                        (pagination.total ?? bookings.length) === 1
                            ? t('1 booking')
                            : t(':count bookings', {
                                  count: pagination.total ?? bookings.length,
                              })
                    }}
                </p>
                <ul class="divide-y divide-border/70">
                    <li v-for="booking in bookings" :key="booking.id">
                        <BookingItem :booking="booking" />
                    </li>
                </ul>
            </section>

            <PartnerPagination :pagination="pagination" />
        </template>
    </div>
</template>
