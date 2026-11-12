<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { FilePen, SearchX } from '@lucide/vue';
import { computed } from 'vue';
import {
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Operations/PartnerChangeController';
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

type ChangeRow = {
    id: number;
    subject_type: 'service' | 'price' | 'profile' | 'package';
    type_label: string;
    action: string;
    subject: string;
    provider: { id: number; name: string };
    submitter: string | null;
    status: string;
    status_label: string;
    status_tone: string;
    reviewer: string | null;
    reviewed_at: string | null;
    created_at: string | null;
};

type Filters = {
    status: string;
    provider: string;
    type: string;
    from: string;
    to: string;
    sort: string;
    q: string;
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Partner changes', href: '/admin/partner-changes' },
        ],
    },
});

const props = defineProps<{
    changes: Paginated<ChangeRow>;
    filters: Filters;
    options: { statuses: Option[]; types: Option[]; providers: Option[] };
    counts: {
        pending: number;
        service: number;
        price: number;
        profile: number;
        package?: number;
        oldest_pending_at?: string | null;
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
const { date, relative } = useFormat();

const presets = computed(() => {
    const list: {
        key: string;
        label: string;
        query: Partial<Filters>;
        count?: number;
    }[] = [
        {
            key: 'pending',
            label: 'Pending',
            query: { status: 'pending' },
            count: props.counts.pending,
        },
        {
            key: 'oldest',
            label: 'Oldest pending first',
            query: { status: 'pending', sort: 'submitted' },
        },
        {
            key: 'service',
            label: 'Services',
            query: { status: 'pending', type: 'service' },
            count: props.counts.service,
        },
        {
            key: 'price',
            label: 'Prices',
            query: { status: 'pending', type: 'price' },
            count: props.counts.price,
        },
        {
            key: 'profile',
            label: 'Profiles',
            query: { status: 'pending', type: 'profile' },
            count: props.counts.profile,
        },
    ];

    if (props.counts.package) {
        list.push({
            key: 'package',
            label: 'Packages',
            query: { status: 'pending', type: 'package' },
            count: props.counts.package,
        });
    }

    list.push({ key: 'all', label: 'All decisions', query: {} });

    return list;
});

const matches = (query: Partial<Filters>) =>
    (Object.keys(props.filters) as (keyof Filters)[]).every(
        (key) => (props.filters[key] || '') === (query[key] ?? ''),
    );

const quickViews = computed(() =>
    presets.value.map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: index.url({ query: preset.query }),
        active: matches(preset.query),
        count: preset.count,
    })),
);

const activeChips = computed(() =>
    chips({
        q: { label: 'Search' },
        status: { label: 'Status', options: props.options.statuses },
        type: { label: 'Type', options: props.options.types },
        provider: { label: 'Partner', options: props.options.providers },
        from: { label: 'From', format: date },
        to: { label: 'To', format: date },
    }),
);

const hasFilters = computed(() =>
    Object.entries(props.filters).some(
        ([key, value]) => key !== 'sort' && value !== '',
    ),
);

const columns = [
    { key: 'subject', label: 'Change' },
    { key: 'provider', label: 'Partner' },
    { key: 'status', label: 'Status' },
    {
        key: 'created_at',
        label: 'Submitted',
        sortable: 'submitted',
        class: 'whitespace-nowrap',
    },
    {
        key: 'reviewed',
        label: 'Decision',
        sortable: 'reviewed',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
];

const rowHref = (row: ChangeRow) => show.url(row.id);
</script>

<template>
    <Head title="Partner changes" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Partner changes"
            description="Service, price, profile and package proposals from the partner portal. Nothing goes live until approved, and nobody approves their own proposal."
        >
            <template v-if="counts.pending && counts.oldest_pending_at" #meta>
                <p class="mt-2 text-xs text-muted-foreground">
                    Oldest pending proposal submitted
                    {{ relative(counts.oldest_pending_at) }}.
                </p>
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViews" label="Quick views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Partner or summary"
            search-label="Search partner changes by partner name or summary"
            :total="changes.total"
            :noun="['change', 'changes']"
            :chips="activeChips"
            :advanced-open="!!(filters.from || filters.to)"
            label="Partner change filters"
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
                v-model="filters.type"
                aria-label="Type"
                :options="options.types"
                placeholder="All types"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.provider"
                aria-label="Partner"
                :options="options.providers"
                placeholder="All partners"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Submitted from
                    <Input
                        v-model="filters.from"
                        type="date"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Submitted to
                    <Input
                        v-model="filters.to"
                        type="date"
                        :min="filters.from || undefined"
                        @change="apply()"
                    />
                </label>
            </template>
        </ListToolbar>

        <EmptyState
            v-if="!changes.data.length && !processing"
            :icon="hasFilters ? SearchX : FilePen"
            :title="
                hasFilters
                    ? 'No partner changes match these filters'
                    : 'No partner changes yet'
            "
            :description="
                hasFilters
                    ? 'Try another quick view or clear the filters.'
                    : 'Proposals from the partner portal appear here for approval.'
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
                :rows="changes.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Partner changes"
                @sort="sortBy"
            >
                <template #cell-subject="{ row }">
                    <Link
                        :href="show.url(row.id)"
                        class="font-medium hover:text-gold hover:underline"
                        >{{ row.subject }}</Link
                    >
                    <span class="block text-xs text-muted-foreground"
                        >{{ row.type_label }} ·
                        {{ row.action === 'create' ? 'new' : 'update' }}</span
                    >
                </template>
                <template #cell-provider="{ row }">
                    <span>{{ row.provider.name }}</span>
                    <span
                        v-if="row.submitter"
                        class="block text-xs text-muted-foreground"
                        >by {{ row.submitter }}</span
                    >
                </template>
                <template #cell-status="{ row }">
                    <StatusBadge
                        :tone="row.status_tone"
                        :label="row.status_label"
                    />
                </template>
                <template #cell-created_at="{ row }">
                    <TimeStamp :value="row.created_at" />
                </template>
                <template #cell-reviewed="{ row }">
                    <span v-if="row.reviewer" class="text-sm"
                        >{{ row.reviewer }}
                        <TimeStamp
                            :value="row.reviewed_at"
                            :relative="false"
                            class="block text-xs text-muted-foreground"
                    /></span>
                    <span v-else class="text-muted-foreground">—</span>
                </template>
            </DataTable>

            <ListPagination :paginator="changes" />
        </template>
    </div>
</template>
