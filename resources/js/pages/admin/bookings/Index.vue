<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, Inbox, SearchX } from '@lucide/vue';
import { computed } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import SavedViews from '@/components/admin/list/SavedViews.vue';
import type {
    QueueFilters,
    QuickViewCounts,
} from '@/components/admin/ops/bookings/types';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import {
    exportMethod as bookingsExport,
    index as bookingsIndex,
    show as bookingShow,
} from '@/routes/admin/bookings';
import type { BookingRow, Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Bookings', href: '/admin/bookings' }] },
});

const props = defineProps<{
    bookings: Paginated<BookingRow>;
    filters: QueueFilters;
    queueEmpty: boolean;
    canExport: boolean;
    quickViews: QuickViewCounts;
    options: {
        domains: Option[];
        cities: Option[];
        groups: Option[];
        statuses: Option[];
        assignees: Option[];
        sorts: Option[];
    };
}>();

const url = bookingsIndex.url();
const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
} = useQueryFilters<QueueFilters>(url, props.filters);
const { appointment, date } = useFormat();

const presets: {
    key: string;
    label: string;
    query: Partial<QueueFilters>;
    count?: keyof QuickViewCounts;
}[] = [
    { key: 'all', label: 'All', query: {} },
    {
        key: 'mine',
        label: 'My queue',
        query: { assignee: 'me' },
        count: 'mine',
    },
    {
        key: 'unassigned',
        label: 'Unassigned new',
        query: { assignee: 'unassigned', group: 'new' },
        count: 'unassigned',
    },
    { key: 'overdue', label: 'Overdue', query: { due: 'overdue' } },
    { key: 'today', label: 'Due today', query: { due: 'today' } },
    {
        key: 'due48',
        label: 'Due in 48h',
        query: { due: '48h' },
        count: 'due48',
    },
    {
        key: 'exceptions',
        label: 'Exceptions',
        query: { group: 'exceptions' },
        count: 'exceptions',
    },
    {
        key: 'payment',
        label: 'Awaiting payment',
        query: { status: 'awaiting_payment' },
        count: 'payment',
    },
];

const matches = (query: Partial<QueueFilters>) =>
    (Object.keys(props.filters) as (keyof QueueFilters)[])
        .filter((key) => key !== 'sort')
        .every((key) => (props.filters[key] || '') === (query[key] ?? ''));

const quickViewOptions = computed(() =>
    presets.map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: bookingsIndex.url({ query: preset.query }),
        active: matches(preset.query),
        count: preset.count ? props.quickViews[preset.count] : undefined,
    })),
);

const dueOptions: Option[] = [
    { value: 'overdue', label: 'Overdue' },
    { value: 'today', label: 'Due today' },
    { value: '48h', label: 'Due within 48 hours' },
];

const activeChips = computed(() =>
    chips({
        q: { label: 'Search' },
        group: { label: 'Group', options: props.options.groups },
        status: { label: 'Status', options: props.options.statuses },
        domain: { label: 'Domain', options: props.options.domains },
        city: { label: 'City', options: props.options.cities },
        due: { label: 'Due', options: dueOptions },
        assignee: { label: 'Assignee', options: props.options.assignees },
        date_from: { label: 'From', format: date },
        date_to: { label: 'To', format: date },
    }),
);

const exportFilters = computed(() => ({ ...props.filters }));

const columns = [
    { key: 'reference', label: 'Reference', sortable: 'reference' },
    {
        key: 'service',
        label: 'Service',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'customer', label: 'Devotee' },
    {
        key: 'where',
        label: 'City / mode',
        class: 'hidden 2xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'status', label: 'Status' },
    {
        key: 'provider',
        label: 'Provider',
        class: 'hidden min-[1400px]:table-cell',
        hideOnMobile: true,
    },
    { key: 'operator', label: 'Assignee', class: 'hidden xl:table-cell' },
    { key: 'due', label: 'Next due', sortable: 'due' },
    {
        key: 'updated',
        label: 'Updated',
        sortable: 'updated',
        class: 'hidden 2xl:table-cell',
        hideOnMobile: true,
    },
];

const rowHref = (row: BookingRow) => bookingShow.url(row.id);

const windowLabel = (row: BookingRow) =>
    row.preferred_date
        ? `${date(row.preferred_date)}${row.preferred_window ? ` · ${row.preferred_window}` : ''}`
        : '';
</script>

<template>
    <Head title="Bookings" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Bookings"
            description="Pooja, astrology and Vastu requests from submission to completion. New requests are reviewed within 24 staffed hours."
        >
            <template v-if="canExport" #actions>
                <ExportDialog
                    :url="bookingsExport.url()"
                    label="Export CSV"
                    :filters="exportFilters"
                    description="Downloads the current filtered queue: references, services, statuses, cities, providers, assignees and dates. No devotee names, contact details or intake answers. The export and its purpose are recorded in the audit log."
                    purpose-hint="For example: weekly fulfilment report."
                />
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViewOptions" label="Quick views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Reference or exact email"
            search-label="Search by booking reference or devotee email"
            :total="bookings.total"
            :noun="['booking', 'bookings']"
            :chips="activeChips"
            :advanced-open="
                !!(filters.date_from || filters.date_to || filters.city)
            "
            label="Booking filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.group"
                aria-label="Status group"
                :options="options.groups"
                placeholder="All groups"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.status"
                aria-label="Exact status"
                :options="options.statuses"
                placeholder="Any status"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.domain"
                aria-label="Domain"
                :options="options.domains"
                placeholder="All domains"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.assignee"
                aria-label="Assignee"
                :options="options.assignees"
                placeholder="Any assignee"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Due
                    <NativeSelect
                        v-model="filters.due"
                        :options="dueOptions"
                        placeholder="Any time"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    City
                    <NativeSelect
                        v-model="filters.city"
                        :options="options.cities"
                        placeholder="All cities"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Date from (IST)
                    <Input
                        v-model="filters.date_from"
                        type="date"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Date to (IST)
                    <Input
                        v-model="filters.date_to"
                        type="date"
                        :min="filters.date_from || undefined"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Sort
                    <NativeSelect
                        v-model="filters.sort"
                        :options="options.sorts"
                        placeholder="Default for the view"
                        @change="apply()"
                    />
                </label>
            </template>
            <template #actions>
                <SavedViews list="bookings" url="/admin/bookings" />
            </template>
        </ListToolbar>

        <EmptyState
            v-if="queueEmpty"
            :icon="Inbox"
            title="The booking queue is empty"
            description="New requests appear here as soon as devotees submit them."
        />

        <EmptyState
            v-else-if="!bookings.data.length && !processing"
            :icon="SearchX"
            title="No bookings match these filters"
            description="Try another quick view or clear the filters."
        >
            <Button variant="outline" size="sm" @click="clear()"
                >Clear filters</Button
            >
        </EmptyState>

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="bookings.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Bookings"
                @sort="sortBy"
            >
                <template #cell-reference="{ row }">
                    <Link
                        :href="bookingShow.url(row.id)"
                        class="font-mono text-sm font-semibold text-foreground underline-offset-4 hover:text-gold hover:underline focus-visible:underline"
                    >
                        {{ row.reference }}
                    </Link>
                    <p class="max-w-56 text-xs text-muted-foreground xl:hidden">
                        {{ row.service }} · {{ row.domain_label }}
                    </p>
                </template>
                <template #cell-service="{ row }">
                    <p class="font-medium">{{ row.service }}</p>
                    <p class="hidden text-xs text-muted-foreground md:block">
                        {{ row.domain_label }}
                    </p>
                </template>
                <template #cell-customer="{ row }">
                    <p>{{ row.customer }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ row.customer_email }}
                    </p>
                </template>
                <template #cell-where="{ row }">
                    <p>{{ row.city ?? 'Online' }}</p>
                    <p class="text-xs text-muted-foreground capitalize">
                        {{ row.mode?.replace('_', ' ') }}
                    </p>
                </template>
                <template #cell-status="{ row }">
                    <StatusBadge :tone="row.tone" :label="row.status_label" />
                    <p
                        class="mt-1 hidden text-xs md:block xl:hidden"
                        :class="
                            row.operator
                                ? 'text-muted-foreground'
                                : 'text-warning'
                        "
                    >
                        {{ row.operator ?? 'Unassigned' }}
                    </p>
                </template>
                <template #cell-provider="{ row }">
                    <span v-if="row.provider">
                        {{ row.provider }}
                        <span
                            v-if="!row.provider_assigned"
                            class="block text-xs text-muted-foreground"
                            >requested</span
                        >
                    </span>
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #cell-operator="{ row }">
                    <span v-if="row.operator">{{ row.operator }}</span>
                    <span v-else class="text-xs font-medium text-warning"
                        >Unassigned</span
                    >
                </template>
                <template #cell-due="{ row }">
                    <div
                        v-if="row.due_at"
                        class="flex items-start gap-1.5"
                        :class="row.is_overdue ? 'text-vermilion' : ''"
                    >
                        <AlertTriangle
                            v-if="row.is_overdue"
                            class="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            <span v-if="row.is_overdue" class="sr-only"
                                >Overdue:
                            </span>
                            {{ appointment(row.due_at, row.timezone) }}
                        </span>
                    </div>
                    <span
                        v-else-if="row.preferred_date"
                        class="text-xs text-muted-foreground"
                        >Prefers {{ windowLabel(row) }}</span
                    >
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #cell-updated="{ row }">
                    <TimeStamp :value="row.updated_at" />
                </template>
            </DataTable>

            <ListPagination :paginator="bookings" />
        </template>
    </div>
</template>
