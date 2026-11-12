<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Flower2, SearchX, Ticket } from '@lucide/vue';
import { computed } from 'vue';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Pilgrimage/TripController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';
import type { AdminTripRow } from '@/types/pilgrimage';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Trips', href: '/admin/trips' }] },
});

type Filters = {
    group: string;
    operator: string;
    package: string;
    month: string;
    assignee: string;
    sort: string;
    q: string;
};

const props = defineProps<{
    trips: Paginated<AdminTripRow>;
    filters: Filters;
    options: { groups: Option[]; operators: Option[]; packages: Option[] };
    counts: {
        new: number;
        offered: number;
        confirmed: number;
        closed: number;
        mine?: number;
        unassigned?: number;
    };
    canManageBookings: boolean;
}>();

const { date } = useFormat();
const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
} = useQueryFilters<Filters>(index.url(), { ...props.filters });

const assignees: Option[] = [
    { value: 'me', label: 'Assigned to me' },
    { value: 'unassigned', label: 'Unassigned' },
];

const matches = (query: Partial<Filters>) =>
    (Object.keys(props.filters) as (keyof Filters)[])
        .filter((key) => key !== 'sort')
        .every((key) => (props.filters[key] || '') === (query[key] ?? ''));

const quickViews = computed(() =>
    [
        { key: 'all', label: 'All', query: {} as Partial<Filters> },
        {
            key: 'new',
            label: 'Needs an offer',
            query: { group: 'new' },
            count: props.counts.new,
        },
        {
            key: 'mine',
            label: 'Mine',
            query: { assignee: 'me' },
            count: props.counts.mine,
        },
        {
            key: 'unassigned',
            label: 'Unassigned',
            query: { assignee: 'unassigned' },
            count: props.counts.unassigned,
        },
        {
            key: 'offered',
            label: 'Offer with devotee',
            query: { group: 'offered' },
            count: props.counts.offered,
        },
        {
            key: 'confirmed',
            label: 'Confirmed',
            query: { group: 'confirmed' },
            count: props.counts.confirmed,
        },
        { key: 'closed', label: 'Closed', query: { group: 'closed' } },
    ].map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: index.url({ query: preset.query }),
        active: matches(preset.query),
        count: 'count' in preset ? preset.count : undefined,
    })),
);

const monthLabel = (value: string) =>
    new Intl.DateTimeFormat('en-IN', {
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${value}-01T00:00:00`));

const activeChips = computed(() =>
    chips({
        q: { label: 'Reference' },
        group: { label: 'Queue', options: props.options.groups },
        operator: { label: 'Operator', options: props.options.operators },
        package: { label: 'Package', options: props.options.packages },
        month: { label: 'Departs', format: monthLabel },
        assignee: { label: 'Assignee', options: assignees },
    }),
);

const hasFilters = computed(() =>
    Object.entries(props.filters).some(
        ([key, value]) => key !== 'sort' && value !== '',
    ),
);

const columns = [
    { key: 'reference', label: 'Trip', sortable: 'reference' },
    {
        key: 'departure',
        label: 'Departure',
        sortable: 'departure',
        class: 'whitespace-nowrap',
    },
    {
        key: 'party',
        label: 'Party',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'operator', label: 'Operator' },
    { key: 'status', label: 'Status' },
    {
        key: 'pooja',
        label: 'Linked pooja',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    {
        key: 'submitted',
        label: 'Requested',
        sortable: 'submitted',
        class: 'hidden xl:table-cell whitespace-nowrap',
        hideOnMobile: true,
    },
];

const rowHref = (row: AdminTripRow) => show.url(row.id);
</script>

<template>
    <Head title="Trips" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Trips"
            description="Pilgrimage bookings and their linked poojas. Review, assign and send offers here; payments, refunds and cancellations stay on the booking page."
        />

        <FilterChips :options="quickViews" label="Quick views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Reference, e.g. TA-…"
            search-label="Search trips by booking reference"
            :total="trips.total"
            :noun="['trip', 'trips']"
            :chips="activeChips"
            :advanced-open="!!(filters.package || filters.month)"
            label="Trip filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.group"
                aria-label="Queue"
                :options="options.groups"
                placeholder="All trips"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.operator"
                aria-label="Operator"
                :options="options.operators"
                placeholder="All operators"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.assignee"
                aria-label="Assignee"
                :options="assignees"
                placeholder="Any assignee"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Package
                    <NativeSelect
                        v-model="filters.package"
                        :options="options.packages"
                        placeholder="All packages"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Departure month
                    <Input
                        v-model="filters.month"
                        type="month"
                        @change="apply()"
                    />
                </label>
            </template>
        </ListToolbar>

        <EmptyState
            v-if="!trips.data.length && !processing"
            :icon="hasFilters ? SearchX : Ticket"
            :title="
                hasFilters
                    ? 'No trips match these filters'
                    : 'No trip requests yet'
            "
            :description="
                hasFilters
                    ? 'Try another quick view or clear the filters.'
                    : 'Devotees request departures from the public pilgrimage pages.'
            "
        >
            <Button
                v-if="hasFilters"
                variant="outline"
                size="sm"
                @click="clear()"
                >Clear filters</Button
            >
        </EmptyState>

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="trips.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Trips"
                @sort="sortBy"
            >
                <template #cell-reference="{ row }">
                    <Link
                        :href="show.url(row.id)"
                        class="font-mono text-sm font-semibold hover:text-gold hover:underline"
                        >{{ row.reference }}</Link
                    >
                    <span class="block text-xs text-muted-foreground">{{
                        row.package
                    }}</span>
                </template>
                <template #cell-departure="{ row }">
                    {{ date(row.departure) }}
                    <span class="block text-xs text-muted-foreground">{{
                        row.boarding_city
                    }}</span>
                </template>
                <template #cell-party="{ row }">
                    {{ row.adults }} + {{ row.children }}
                    <span class="block text-xs text-muted-foreground">{{
                        row.customer
                    }}</span>
                </template>
                <template #cell-operator="{ row }">
                    {{ row.operator }}
                    <span
                        class="block text-xs"
                        :class="
                            row.staff ? 'text-muted-foreground' : 'text-warning'
                        "
                        >{{
                            row.staff ? `Staff: ${row.staff}` : 'Unassigned'
                        }}</span
                    >
                </template>
                <template #cell-status="{ row }">
                    <StatusBadge :tone="row.tone" :label="row.status_label" />
                    <span
                        v-if="row.confirmed && !row.acknowledged"
                        class="mt-1 block text-xs text-gold"
                        >Awaiting operator acknowledgement</span
                    >
                </template>
                <template #cell-pooja="{ row }">
                    <span
                        v-if="row.pooja"
                        class="inline-flex items-center gap-1 text-sm"
                    >
                        <Flower2
                            class="size-3.5 text-gold"
                            aria-hidden="true"
                        />
                        <Link
                            v-if="canManageBookings"
                            :href="`/admin/bookings/${row.pooja.id}`"
                            class="hover:underline"
                            >{{ row.pooja.reference }}</Link
                        >
                        <span v-else>{{ row.pooja.reference }}</span>
                    </span>
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #cell-submitted="{ row }"
                    ><TimeStamp :value="row.submitted_at"
                /></template>
            </DataTable>

            <ListPagination :paginator="trips" />
        </template>
    </div>
</template>
