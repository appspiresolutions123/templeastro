<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarSearch,
    FilterX,
    SearchX,
    SlidersHorizontal,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import BookingListItem from '@/components/account/BookingListItem.vue';
import FilterTabs from '@/components/account/FilterTabs.vue';
import { applyFilters } from '@/components/account/filters';
import type { FilterTab, QueryValue } from '@/components/account/filters';
import NativeSelect from '@/components/account/NativeSelect.vue';
import SearchField from '@/components/account/SearchField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Pagination from '@/components/site/Pagination.vue';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { bookings as bookingsRoute, dashboard } from '@/routes/account';
import type { AccountBookingItem, Option } from '@/types/account';
import type { Paginated } from '@/types/domain';

type Tab = 'upcoming' | 'action' | 'past' | 'all';
type Sort = 'soonest' | 'latest' | 'recent';
type Filters = {
    tab: Tab;
    domain: string | null;
    q: string | null;
    from: string | null;
    to: string | null;
    sort: Sort;
    default_sort: Sort;
};

const props = defineProps<{
    bookings: Paginated<AccountBookingItem>;
    filters: Filters;
    counts: Record<Tab, number>;
    hasAnyBooking: boolean;
    domains: Option[];
}>();

const { t, locale } = useTrans();

const tabs = computed<FilterTab<Tab>[]>(() => [
    { value: 'upcoming', label: t('Upcoming'), count: props.counts.upcoming },
    {
        value: 'action',
        label: t('Action required'),
        count: props.counts.action,
        attention: true,
    },
    { value: 'past', label: t('Past'), count: props.counts.past },
    { value: 'all', label: t('All'), count: props.counts.all },
]);

const sorts = computed<{ value: Sort; label: string }[]>(() => [
    { value: 'soonest', label: t('Date: soonest first') },
    { value: 'latest', label: t('Date: latest first') },
    { value: 'recent', label: t('Recently updated') },
]);

/** Push a filter change to the URL; changing any filter returns to page 1. */
const visit = (changes: Partial<Record<keyof Filters, QueryValue>>) => {
    const next = { ...props.filters, ...changes };

    applyFilters(bookingsRoute.url(), {
        tab: next.tab === 'upcoming' ? null : next.tab,
        domain: next.domain,
        q: next.q,
        from: next.from,
        to: next.to,
        sort:
            next.sort === props.filters.default_sort && !('sort' in changes)
                ? null
                : next.sort,
    });
};

const selectTab = (tab: Tab) => visit({ tab, sort: null });

const refinements = computed(
    () =>
        [
            props.filters.domain,
            props.filters.q,
            props.filters.from,
            props.filters.to,
        ].filter(Boolean).length +
        (props.filters.sort !== props.filters.default_sort ? 1 : 0),
);

const showFilters = ref(refinements.value > 0);

const clearAll = () =>
    applyFilters(bookingsRoute.url(), {
        tab: props.filters.tab === 'upcoming' ? null : props.filters.tab,
    });

const domainModel = computed({
    get: () => props.filters.domain ?? '',
    set: (value: string) => visit({ domain: value || null }),
});
const sortModel = computed({
    get: () => props.filters.sort,
    set: (value: Sort) => visit({ sort: value }),
});
const onDate = (key: 'from' | 'to', event: Event) =>
    visit({ [key]: (event.target as HTMLInputElement).value || null });

const emptyCopy = computed(() => {
    if (refinements.value > 0) {
        return {
            title: t('No bookings match these filters'),
            body: t('Try a different search, service type or dates.'),
        };
    }

    return (
        {
            upcoming: {
                title: t('Nothing upcoming'),
                body: t(
                    'Requests you submit and confirmed services appear here.',
                ),
            },
            action: {
                title: t('You are all caught up'),
                body: t(
                    'When an offer is ready or we need a detail from you, it shows here.',
                ),
            },
            past: {
                title: t('No past bookings yet'),
                body: t(
                    'Completed, cancelled and expired bookings are kept here with their receipts.',
                ),
            },
            all: {
                title: t('No bookings yet'),
                body: t('Requests you submit appear here.'),
            },
        } as Record<Tab, { title: string; body: string }>
    )[props.filters.tab];
});
</script>

<template>
    <Head :title="t('My bookings')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('My bookings')"
        :description="t('All times are shown in IST.')"
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('My bookings') },
        ]"
    />

    <template v-if="hasAnyBooking">
        <div class="mb-5 space-y-3">
            <FilterTabs
                :items="tabs"
                :model-value="filters.tab"
                :label="t('Booking groups')"
                @select="selectTab"
            />

            <div class="flex gap-2">
                <SearchField
                    id="booking-search"
                    class="flex-1"
                    :model-value="filters.q"
                    :label="t('Search bookings')"
                    :placeholder="t('Search by service or reference')"
                    @search="(value) => visit({ q: value || null })"
                />
                <Button
                    variant="outline"
                    class="h-11 shrink-0 rounded-xl md:hidden"
                    :aria-expanded="showFilters"
                    aria-controls="booking-filters"
                    @click="showFilters = !showFilters"
                >
                    <SlidersHorizontal class="size-4" aria-hidden="true" />
                    <span class="sr-only sm:not-sr-only">{{
                        t('Filters')
                    }}</span>
                    <span
                        v-if="refinements"
                        class="grid min-w-5 place-items-center rounded-full bg-primary px-1 text-[11px] leading-5 font-bold text-primary-foreground"
                        >{{ refinements }}</span
                    >
                </Button>
            </div>

            <div
                id="booking-filters"
                class="gap-3 rounded-2xl border border-border bg-card/50 p-3 sm:grid-cols-2 md:grid md:grid-cols-4 md:items-end"
                :class="showFilters ? 'grid' : 'hidden'"
            >
                <div>
                    <label
                        for="booking-domain"
                        class="mb-1 block text-xs font-medium text-muted-foreground"
                        >{{ t('Service type') }}</label
                    >
                    <NativeSelect id="booking-domain" v-model="domainModel">
                        <option value="">{{ t('All services') }}</option>
                        <option
                            v-for="domain in domains"
                            :key="domain.value"
                            :value="domain.value"
                        >
                            {{ domain.label }}
                        </option>
                    </NativeSelect>
                </div>
                <div>
                    <label
                        for="booking-from"
                        class="mb-1 block text-xs font-medium text-muted-foreground"
                        >{{ t('From date') }}</label
                    >
                    <input
                        id="booking-from"
                        type="date"
                        :value="filters.from ?? ''"
                        :max="filters.to ?? undefined"
                        class="h-11 w-full rounded-xl border border-input bg-background px-3 text-base [color-scheme:dark] shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                        @change="onDate('from', $event)"
                    />
                </div>
                <div>
                    <label
                        for="booking-to"
                        class="mb-1 block text-xs font-medium text-muted-foreground"
                        >{{ t('To date') }}</label
                    >
                    <input
                        id="booking-to"
                        type="date"
                        :value="filters.to ?? ''"
                        :min="filters.from ?? undefined"
                        class="h-11 w-full rounded-xl border border-input bg-background px-3 text-base [color-scheme:dark] shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                        @change="onDate('to', $event)"
                    />
                </div>
                <div>
                    <label
                        for="booking-sort"
                        class="mb-1 block text-xs font-medium text-muted-foreground"
                        >{{ t('Sort by') }}</label
                    >
                    <NativeSelect id="booking-sort" v-model="sortModel">
                        <option
                            v-for="option in sorts"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </NativeSelect>
                </div>
            </div>

            <div
                class="flex min-h-9 flex-wrap items-center justify-between gap-2"
            >
                <p class="text-sm text-muted-foreground" aria-live="polite">
                    {{
                        bookings.total === 1
                            ? t('1 booking')
                            : t(':count bookings', { count: bookings.total })
                    }}
                </p>
                <button
                    v-if="refinements"
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-primary transition hover:bg-primary/10"
                    @click="clearAll"
                >
                    <FilterX class="size-4" aria-hidden="true" />
                    {{ t('Clear filters') }}
                </button>
            </div>
        </div>

        <div v-if="bookings.data.length" class="space-y-3">
            <BookingListItem
                v-for="booking in bookings.data"
                :key="booking.id"
                :booking="booking"
                :highlight="booking.needs_action"
            />
            <div class="pt-4">
                <Pagination
                    :links="bookings.links"
                    :from="bookings.from"
                    :to="bookings.to"
                    :total="bookings.total"
                />
            </div>
        </div>
        <EmptyState
            v-else
            :icon="refinements ? SearchX : CalendarSearch"
            :title="emptyCopy.title"
            :description="emptyCopy.body"
        >
            <Button
                v-if="refinements"
                variant="outline"
                class="h-11 rounded-xl"
                @click="clearAll"
                >{{ t('Clear filters') }}</Button
            >
            <Button
                v-else-if="filters.tab !== 'all'"
                variant="outline"
                class="h-11 rounded-xl"
                @click="selectTab('all')"
                >{{ t('Show all bookings') }}</Button
            >
        </EmptyState>
    </template>

    <EmptyState
        v-else
        :icon="CalendarSearch"
        :title="t('No bookings yet')"
        :description="
            t(
                'Browse services, choose a preferred time and our team will send you an exact offer. You pay only after you accept it.',
            )
        "
    >
        <Button as-child class="h-11 rounded-xl">
            <Link :href="localePath(locale, '/poojas')">{{
                t('Browse poojas')
            }}</Link>
        </Button>
        <Button as-child variant="outline" class="h-11 rounded-xl">
            <Link :href="localePath(locale, '/astrology')">{{
                t('Astrology')
            }}</Link>
        </Button>
        <Button as-child variant="outline" class="h-11 rounded-xl">
            <Link :href="localePath(locale, '/vastu')">{{ t('Vastu') }}</Link>
        </Button>
    </EmptyState>
</template>
