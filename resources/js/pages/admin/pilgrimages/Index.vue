<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BusFront, FilePen, Plus, SearchX, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import {
    create,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Pilgrimage/PackageController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';
import type { PackageRow } from '@/types/pilgrimage';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Packages', href: '/admin/pilgrimages' }],
    },
});

type Filters = {
    status: string;
    operator: string;
    temple: string;
    city: string;
    sort: string;
    q: string;
};

const props = defineProps<{
    packages: Paginated<PackageRow>;
    filters: Filters;
    options: {
        statuses: Option[];
        operators: Option[];
        temples: Option[];
        cities: Option[];
    };
    counts: {
        published: number;
        draft: number;
        paused?: number;
        pending_proposals: number;
        open_departures: number;
    };
}>();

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

const matches = (query: Partial<Filters>) =>
    (Object.keys(props.filters) as (keyof Filters)[])
        .filter((key) => key !== 'sort')
        .every((key) => (props.filters[key] || '') === (query[key] ?? ''));

const quickViews = computed(() =>
    [
        { key: 'all', label: 'All', query: {} },
        {
            key: 'published',
            label: 'Published',
            query: { status: 'published' },
            count: props.counts.published,
        },
        {
            key: 'draft',
            label: 'Drafts',
            query: { status: 'draft' },
            count: props.counts.draft,
        },
        {
            key: 'paused',
            label: 'Paused',
            query: { status: 'paused' },
            count: props.counts.paused,
        },
        { key: 'archived', label: 'Archived', query: { status: 'archived' } },
    ].map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: index.url({ query: preset.query }),
        active: matches(preset.query),
        count: 'count' in preset ? preset.count : undefined,
    })),
);

const activeChips = computed(() =>
    chips({
        q: { label: 'Title' },
        status: { label: 'Status', options: props.options.statuses },
        operator: { label: 'Operator', options: props.options.operators },
        temple: { label: 'Temple', options: props.options.temples },
        city: { label: 'Departure city', options: props.options.cities },
    }),
);

const hasFilters = computed(() =>
    Object.entries(props.filters).some(
        ([key, value]) => key !== 'sort' && value !== '',
    ),
);

const menu = [
    {
        label: 'Tour operators',
        icon: ShieldCheck,
        href: '/admin/pilgrimages/operators',
    },
    {
        label: `Operator proposals (${props.counts.pending_proposals})`,
        icon: FilePen,
        href: '/admin/partner-changes?status=pending&type=package',
    },
];

const columns = [
    { key: 'title', label: 'Package', sortable: 'title' },
    {
        key: 'operator',
        label: 'Operator',
        class: 'hidden lg:table-cell',
        hideOnMobile: true,
    },
    { key: 'status', label: 'Status', sortable: 'status' },
    { key: 'departures', label: 'Departures' },
    { key: 'price', label: 'From', class: 'whitespace-nowrap' },
    {
        key: 'updated',
        label: 'Updated',
        sortable: 'updated',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
];

const rowHref = (row: PackageRow) => show.url(row.id);

const tone = (row: PackageRow) =>
    row.visible
        ? 'success'
        : row.status === 'published'
          ? 'warning'
          : row.status === 'archived'
            ? 'muted'
            : 'info';
</script>

<template>
    <Head title="Pilgrimage packages" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Pilgrimage packages"
            description="Trips run by verified tour operators. Operator proposals are approved in Partner changes; admins can create and edit packages directly."
        >
            <template #meta>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{ counts.open_departures }} open
                    {{
                        counts.open_departures === 1
                            ? 'departure'
                            : 'departures'
                    }}
                    <template v-if="counts.pending_proposals">
                        ·
                        <Link
                            href="/admin/partner-changes?status=pending&type=package"
                            class="font-medium text-gold hover:underline"
                            >{{ counts.pending_proposals }} operator
                            {{
                                counts.pending_proposals === 1
                                    ? 'proposal'
                                    : 'proposals'
                            }}
                            to review</Link
                        >
                    </template>
                </p>
            </template>
            <template #actions>
                <ActionMenu :items="menu" />
                <Button as-child
                    ><Link :href="create.url()"
                        ><Plus aria-hidden="true" /> New package</Link
                    ></Button
                >
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViews" label="Quick views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Search titles"
            search-label="Search packages by title"
            :total="packages.total"
            :noun="['package', 'packages']"
            :chips="activeChips"
            :advanced-open="!!(filters.temple || filters.city)"
            label="Package filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.status"
                aria-label="Status"
                :options="options.statuses"
                placeholder="Any status"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.operator"
                aria-label="Operator"
                :options="options.operators"
                placeholder="All operators"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Temple
                    <NativeSelect
                        v-model="filters.temple"
                        :options="options.temples"
                        placeholder="Any temple"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Departure city
                    <NativeSelect
                        v-model="filters.city"
                        :options="options.cities"
                        placeholder="Any city"
                        @change="apply()"
                    />
                </label>
            </template>
        </ListToolbar>

        <EmptyState
            v-if="!packages.data.length && !processing"
            :icon="hasFilters ? SearchX : BusFront"
            :title="
                hasFilters
                    ? 'No packages match these filters'
                    : 'No pilgrimage packages yet'
            "
            :description="
                hasFilters
                    ? 'Try another quick view or clear the filters.'
                    : 'Create a package for a tour operator or approve one they propose.'
            "
        >
            <Button
                v-if="hasFilters"
                variant="outline"
                size="sm"
                @click="clear()"
                >Clear filters</Button
            >
            <Button v-else as-child size="sm"
                ><Link :href="create.url()">New package</Link></Button
            >
        </EmptyState>

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="packages.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Pilgrimage packages"
                @sort="sortBy"
            >
                <template #cell-title="{ row }">
                    <Link
                        :href="show.url(row.id)"
                        class="font-medium hover:text-gold hover:underline"
                        >{{ row.title }}</Link
                    >
                    <span class="block text-xs text-muted-foreground"
                        >{{ row.duration_label }} ·
                        {{
                            row.temples.map((temple) => temple.name).join(', ')
                        }}</span
                    >
                    <span class="block text-xs text-muted-foreground lg:hidden">
                        {{ row.operator_name }}</span
                    >
                </template>
                <template #cell-operator="{ row }">
                    {{ row.operator_name ?? '—' }}
                </template>
                <template #cell-status="{ row }">
                    <StatusBadge
                        :tone="tone(row)"
                        :label="
                            row.visible
                                ? 'Live'
                                : row.status === 'published'
                                  ? 'Operator not verified'
                                  : row.status_label
                        "
                    />
                </template>
                <template #cell-departures="{ row }">
                    <span class="tabular-nums"
                        >{{ row.open_departures }} open /
                        {{ row.departures_count }}</span
                    >
                    <span class="block text-xs text-muted-foreground"
                        >{{ row.seats_left }} seats left</span
                    >
                </template>
                <template #cell-price="{ row }">{{ row.price_from }}</template>
                <template #cell-updated="{ row }"
                    ><TimeStamp :value="row.updated_at"
                /></template>
            </DataTable>

            <ListPagination :paginator="packages" />
        </template>
    </div>
</template>
