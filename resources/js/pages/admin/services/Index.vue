<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Download, Plus, SearchX, Sparkles, Star } from '@lucide/vue';
import { computed } from 'vue';
import {
    create,
    exportMethod,
    index,
    show,
} from '@/actions/App/Http/Controllers/Admin/Operations/ServiceController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import type { ServiceRow } from '@/components/admin/ops/services/types';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Services', href: '/admin/services' }] },
});

type ServiceFilters = {
    domain: string;
    status: string;
    category: string;
    city: string;
    providers: string;
    featured: string;
    sort: string;
    q: string;
};

const props = defineProps<{
    services: Paginated<ServiceRow>;
    filters: ServiceFilters;
    catalogEmpty: boolean;
    counts: Record<string, number>;
    domains: Option[];
    categories: Option[];
    cities: Option[];
}>();

const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    hrefWith,
    processing,
} = useQueryFilters<ServiceFilters>(index.url(), { ...props.filters });
const { date } = useFormat();

const statusOptions: Option[] = [
    { value: 'published', label: 'Published' },
    { value: 'paused', label: 'Paused' },
    { value: 'draft', label: 'Draft' },
];

const providerOptions: Option[] = [
    { value: 'none', label: 'No providers linked' },
    { value: 'linked', label: 'Has providers' },
];

const statusTone: Record<string, string> = {
    published: 'success',
    paused: 'warning',
    draft: 'muted',
};

const total = computed(() =>
    ['published', 'paused', 'draft'].reduce(
        (sum, key) => sum + (props.counts[key] ?? 0),
        0,
    ),
);

const quickViews = computed(() => [
    {
        key: 'all',
        label: 'All',
        href: hrefWith({ status: null, providers: null }),
        active: !props.filters.status && !props.filters.providers,
        count: total.value,
    },
    ...statusOptions.map((option) => ({
        key: String(option.value),
        label: option.label,
        href: hrefWith({ status: option.value, providers: null }),
        active:
            props.filters.status === option.value && !props.filters.providers,
        count: props.counts[option.value] ?? 0,
    })),
    {
        key: 'no-providers',
        label: 'Needs providers',
        href: hrefWith({ status: null, providers: 'none' }),
        active: props.filters.providers === 'none' && !props.filters.status,
        count: props.counts.no_providers ?? 0,
    },
]);

const activeChips = computed(() =>
    chips({
        q: { label: 'Search' },
        domain: { label: 'Domain', options: props.domains },
        category: { label: 'Category', options: props.categories },
        city: { label: 'City', options: props.cities },
        status: { label: 'Status', options: statusOptions },
        providers: { label: 'Providers', options: providerOptions },
        featured: { label: 'Featured', format: () => 'Yes' },
    }),
);

const exportHref = computed(() => {
    const query = Object.fromEntries(
        Object.entries(props.filters).filter(([, value]) => value !== ''),
    );

    return exportMethod.url({ query });
});

const menuItems = computed(() => [
    {
        label: 'Export CSV (filtered)',
        icon: Download,
        href: exportHref.value,
        external: true,
    },
]);

const columns = [
    { key: 'title', label: 'Service', sortable: 'title' },
    { key: 'status', label: 'Status' },
    { key: 'price_label', label: 'Price', sortable: 'price' },
    {
        key: 'current_version',
        label: 'Version',
        sortable: 'version',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'providers_count', label: 'Providers', sortable: 'providers' },
    {
        key: 'updated_at',
        label: 'Updated',
        sortable: 'updated',
        hideOnMobile: true,
    },
];

const rowHref = (row: ServiceRow) => show.url(row.id);
</script>

<template>
    <Head title="Services" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Service catalog"
            description="Pooja, astrology and Vastu packages with versioned pricing. Pausing stops new requests; existing bookings stay intact."
        >
            <template #actions>
                <Button as-child>
                    <Link :href="create.url()"
                        ><Plus aria-hidden="true" /> New service</Link
                    >
                </Button>
                <ActionMenu :items="menuItems" />
            </template>
        </AdminPageHeader>

        <EmptyState
            v-if="catalogEmpty"
            title="No services yet"
            description="Create the first service package to start taking requests."
            :icon="Sparkles"
        >
            <Button as-child>
                <Link :href="create.url()"
                    ><Plus aria-hidden="true" /> New service</Link
                >
            </Button>
        </EmptyState>

        <template v-else>
            <FilterChips :options="quickViews" label="Quick views" />

            <ListToolbar
                v-model:search="filters.q"
                search-placeholder="Title or slug"
                search-label="Search services by title or slug"
                :total="services.total"
                :noun="['service', 'services']"
                :chips="activeChips"
                :advanced-open="!!(filters.city || filters.featured)"
                label="Service filters"
                @search="applyDebounced()"
                @remove="remove"
                @clear="clear()"
            >
                <NativeSelect
                    v-model="filters.domain"
                    aria-label="Domain"
                    :options="domains"
                    placeholder="All domains"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.category"
                    aria-label="Category"
                    :options="categories"
                    placeholder="Any category"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.status"
                    aria-label="Status"
                    :options="statusOptions"
                    placeholder="Any status"
                    @change="apply()"
                />
                <template #advanced>
                    <label class="grid gap-1 text-xs text-muted-foreground">
                        City
                        <NativeSelect
                            v-model="filters.city"
                            :options="cities"
                            placeholder="Any city"
                            @change="apply()"
                        />
                    </label>
                    <label class="grid gap-1 text-xs text-muted-foreground">
                        Providers
                        <NativeSelect
                            v-model="filters.providers"
                            :options="providerOptions"
                            placeholder="Any"
                            @change="apply()"
                        />
                    </label>
                    <label
                        class="flex h-9 items-center gap-2 self-end text-sm text-foreground"
                    >
                        <input
                            type="checkbox"
                            class="size-4 rounded accent-primary"
                            :checked="filters.featured === 'yes'"
                            @change="
                                apply({
                                    featured: (
                                        $event.target as HTMLInputElement
                                    ).checked
                                        ? 'yes'
                                        : '',
                                })
                            "
                        />
                        Featured only
                    </label>
                </template>
            </ListToolbar>

            <EmptyState
                v-if="!services.data.length && !processing"
                title="No services match these filters"
                description="Try another quick view or clear the filters."
                :icon="SearchX"
            >
                <Button variant="outline" size="sm" @click="clear()"
                    >Clear filters</Button
                >
            </EmptyState>

            <template v-else>
                <DataTable
                    :columns="columns"
                    :rows="services.data"
                    row-key="id"
                    :sort="filters.sort"
                    :loading="processing"
                    :row-href="rowHref"
                    caption="Services"
                    @sort="sortBy"
                >
                    <template #cell-title="{ row }">
                        <Link
                            :href="show.url(row.id)"
                            class="font-medium hover:text-gold hover:underline"
                            >{{ row.title }}</Link
                        >
                        <Star
                            v-if="row.is_featured"
                            class="ml-1 inline size-3.5 text-gold"
                            aria-label="Featured"
                        />
                        <span class="block text-xs text-muted-foreground"
                            >{{ row.domain_label
                            }}{{
                                row.category ? ` · ${row.category}` : ''
                            }}</span
                        >
                    </template>
                    <template #cell-status="{ row }">
                        <StatusBadge
                            :tone="statusTone[row.status] ?? 'muted'"
                            :label="
                                row.status[0].toUpperCase() +
                                row.status.slice(1)
                            "
                        />
                    </template>
                    <template #cell-price_label="{ row }">
                        <span
                            :class="
                                row.pricing_type === 'quote'
                                    ? 'text-muted-foreground'
                                    : 'font-medium tabular-nums'
                            "
                            >{{ row.price_label }}</span
                        >
                    </template>
                    <template #cell-current_version="{ row }"
                        ><span class="tabular-nums"
                            >v{{ row.current_version }}</span
                        ></template
                    >
                    <template #cell-providers_count="{ row }">
                        <span
                            :class="
                                row.providers_count === 0
                                    ? 'font-medium text-warning'
                                    : 'tabular-nums'
                            "
                            >{{
                                row.providers_count === 0
                                    ? 'None linked'
                                    : row.providers_count
                            }}</span
                        >
                    </template>
                    <template #cell-updated_at="{ row }">{{
                        date(row.updated_at)
                    }}</template>
                </DataTable>

                <ListPagination :paginator="services" />
            </template>
        </template>
    </div>
</template>
