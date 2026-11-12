<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, Plus, SearchX, UserPlus, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    create,
    exportMethod,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Operations/ProviderController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import SavedViews from '@/components/admin/list/SavedViews.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import AddPartnerDialog from '@/components/admin/ops/providers/AddPartnerDialog.vue';
import type { ProviderRow } from '@/components/admin/ops/providers/types';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Providers', href: '/admin/providers' }] },
});

type Filters = {
    type: string;
    verification: string;
    city: string;
    published: string;
    language: string;
    portal: string;
    sort: string;
    q: string;
};

const props = defineProps<{
    providers: Paginated<ProviderRow>;
    filters: Filters;
    options: {
        types: Option[];
        verification: Option[];
        cities: Option<number>[];
        languages: Option[];
    };
    counts: {
        total: number;
        draft: number;
        in_review: number;
        expiring: number;
        suspended: number;
    };
    canApprove: boolean;
    canManagePartners: boolean;
}>();

const addPartnerOpen = ref(false);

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
const { date } = useFormat();

const presets: {
    key: string;
    label: string;
    query: Partial<Filters>;
    count?: keyof typeof props.counts;
}[] = [
    { key: 'all', label: 'All', query: {}, count: 'total' },
    {
        key: 'review',
        label: 'Needs verification',
        query: { verification: 'in_review' },
        count: 'in_review',
    },
    {
        key: 'expiring',
        label: 'Evidence expiring',
        query: { verification: 'expiring' },
        count: 'expiring',
    },
    {
        key: 'draft',
        label: 'Drafts',
        query: { verification: 'draft' },
        count: 'draft',
    },
    {
        key: 'suspended',
        label: 'Suspended',
        query: { verification: 'suspended' },
        count: 'suspended',
    },
];

const matches = (query: Partial<Filters>) =>
    (Object.keys(props.filters) as (keyof Filters)[])
        .filter((key) => key !== 'sort')
        .every((key) => (props.filters[key] || '') === (query[key] ?? ''));

const quickViews = computed(() =>
    presets.map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: index.url({ query: preset.query }),
        active: matches(preset.query),
        count: preset.count ? props.counts[preset.count] : undefined,
    })),
);

const publishedOptions: Option[] = [
    { value: 'yes', label: 'Published' },
    { value: 'no', label: 'Unpublished' },
];
const portalOptions: Option[] = [
    { value: 'yes', label: 'Has portal login' },
    { value: 'no', label: 'No portal login' },
];

const activeChips = computed(() =>
    chips({
        q: { label: 'Name' },
        type: { label: 'Type', options: props.options.types },
        verification: {
            label: 'Verification',
            options: props.options.verification,
        },
        city: { label: 'City', options: props.options.cities },
        published: { label: 'Profile', options: publishedOptions },
        portal: { label: 'Portal', options: portalOptions },
        language: { label: 'Language' },
    }),
);

const hasFilters = computed(() =>
    Object.entries(props.filters).some(
        ([key, value]) => key !== 'sort' && value !== '',
    ),
);

const columns = [
    { key: 'name', label: 'Provider', sortable: 'name' },
    { key: 'verification', label: 'Verification', sortable: 'verification' },
    {
        key: 'city',
        label: 'Base city',
        class: 'hidden lg:table-cell',
        hideOnMobile: true,
    },
    {
        key: 'services_count',
        label: 'Services',
        sortable: 'services',
        class: 'hidden xl:table-cell text-right',
    },
    {
        key: 'published',
        label: 'Profile',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'evidence', label: 'Evidence expiry', sortable: 'expires' },
];

const rowHref = (row: ProviderRow) => show.url(row.id);
</script>

<template>
    <Head title="Providers" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Providers"
            description="Priests, astrologers, Vastu experts and tour operators — from draft through verification, approval and publication."
        >
            <template #actions>
                <ExportDialog
                    :url="exportMethod.url()"
                    label="Export CSV"
                    :filters="filters"
                    description="Downloads the filtered directory: names, types, cities, verification status and expiry, publication and service counts. No contact details, private notes or evidence. The export and its purpose are recorded in the audit log."
                    purpose-hint="For example: quarterly verification review."
                />
                <Button
                    v-if="canManagePartners"
                    variant="outline"
                    @click="addPartnerOpen = true"
                    ><UserPlus aria-hidden="true" /> Add partner</Button
                >
                <Button as-child>
                    <Link :href="create.url()"
                        ><Plus aria-hidden="true" /> New provider</Link
                    >
                </Button>
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViews" label="Quick views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Search by name"
            search-label="Search providers by name"
            :total="providers.total"
            :noun="['provider', 'providers']"
            :chips="activeChips"
            :advanced-open="
                !!(filters.published || filters.portal || filters.language)
            "
            label="Provider filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.type"
                aria-label="Type"
                :options="options.types"
                placeholder="All types"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.verification"
                aria-label="Verification"
                :options="options.verification"
                placeholder="Any verification"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.city"
                aria-label="City"
                :options="options.cities"
                placeholder="Any city"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Profile
                    <NativeSelect
                        v-model="filters.published"
                        :options="publishedOptions"
                        placeholder="Any"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Portal login
                    <NativeSelect
                        v-model="filters.portal"
                        :options="portalOptions"
                        placeholder="Any"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Language
                    <NativeSelect
                        v-model="filters.language"
                        :options="options.languages"
                        placeholder="Any language"
                        @change="apply()"
                    />
                </label>
            </template>
            <template #actions>
                <SavedViews list="providers" url="/admin/providers" />
            </template>
        </ListToolbar>

        <EmptyState
            v-if="!providers.data.length && !processing"
            :icon="hasFilters ? SearchX : Users"
            :title="
                hasFilters
                    ? 'No providers match these filters'
                    : 'No providers yet'
            "
            :description="
                hasFilters
                    ? 'Try another quick view or clear the filters.'
                    : 'Create a provider draft to start onboarding.'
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
                ><Link :href="create.url()">New provider</Link></Button
            >
        </EmptyState>

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="providers.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Providers"
                @sort="sortBy"
            >
                <template #cell-name="{ row }">
                    <Link
                        :href="show.url(row.id)"
                        class="font-medium hover:text-gold hover:underline"
                        >{{ row.name }}</Link
                    >
                    <span class="block text-xs text-muted-foreground"
                        >{{ row.type_label
                        }}<template v-if="row.has_portal_login">
                            ·
                            {{
                                row.portal_enabled
                                    ? 'Portal login'
                                    : 'Portal login (off)'
                            }}</template
                        ><span v-if="row.city" class="lg:hidden">
                            · {{ row.city }}</span
                        ><span v-if="row.is_published" class="xl:hidden">
                            · Published</span
                        ></span
                    >
                </template>
                <template #cell-verification="{ row }">
                    <StatusBadge
                        :tone="row.verification_tone"
                        :label="row.verification_label"
                    />
                </template>
                <template #cell-city="{ row }">{{ row.city ?? '—' }}</template>
                <template #cell-services_count="{ row }">
                    <span class="tabular-nums">{{ row.services_count }}</span>
                </template>
                <template #cell-published="{ row }">
                    <span
                        :class="
                            row.is_published
                                ? 'text-success'
                                : 'text-muted-foreground'
                        "
                        >{{
                            row.is_published ? 'Published' : 'Unpublished'
                        }}</span
                    >
                </template>
                <template #cell-evidence="{ row }">
                    <span
                        v-if="!row.verification_expires_at"
                        class="text-muted-foreground"
                        >—</span
                    >
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 whitespace-nowrap"
                        :class="
                            row.evidence_flag
                                ? 'font-medium text-vermilion'
                                : ''
                        "
                    >
                        <AlertTriangle
                            v-if="row.evidence_flag"
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        {{ date(row.verification_expires_at) }}
                        <span v-if="row.evidence_flag" class="sr-only">
                            ({{ row.evidence_flag }})</span
                        >
                    </span>
                </template>
            </DataTable>

            <ListPagination :paginator="providers" />
        </template>

        <AddPartnerDialog
            v-if="canManagePartners"
            v-model:open="addPartnerOpen"
            :cities="options.cities"
        />
    </div>
</template>
