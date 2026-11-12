<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ClipboardCheck, SearchX } from '@lucide/vue';
import { computed } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import { ageLabel } from '@/components/admin/editorial/filters';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { index, show } from '@/routes/admin/reviews';
import type { Option, PaginatedOf, ReviewRow } from '@/types/admin-editorial';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Review queue', href: '/admin/reviews' }],
    },
});

type Filters = {
    queue: string;
    type: string | null;
    locale: string | null;
    author: string | null;
    sort: string;
};

const props = defineProps<{
    versions: PaginatedOf<ReviewRow>;
    filters: Filters;
    counts: Record<string, number>;
    types: Option[];
}>();

const { dateTime } = useFormat();
const { filters, apply, remove, chips, sortBy, processing, hrefWith } =
    useQueryFilters<Filters>(
        index.url(),
        Object.fromEntries(
            Object.entries(props.filters).map(([key, value]) => [
                key,
                value ?? '',
            ]),
        ) as Filters,
    );

const queueTabs = computed(() =>
    [
        { key: 'in_review', label: 'Waiting for review' },
        { key: 'scheduled', label: 'Scheduled' },
        { key: 'returned', label: 'Returned to authors' },
    ].map((queue) => ({
        ...queue,
        href: hrefWith({ queue: queue.key === 'in_review' ? null : queue.key }),
        active: props.filters.queue === queue.key,
        count: props.counts[queue.key] ?? 0,
    })),
);

const localeOptions: Option[] = [
    { value: 'en', label: 'English' },
    { value: 'te', label: 'Telugu' },
];

const authorOptions: Option[] = [
    { value: 'others', label: 'Others’ versions' },
    { value: 'mine', label: 'My versions' },
];

const activeChips = computed(() =>
    chips({
        type: { label: 'Type', options: props.types },
        locale: { label: 'Locale', options: localeOptions },
        author: { label: 'Author', options: authorOptions },
    }),
);

const hasFilters = computed(
    () =>
        !!(props.filters.type || props.filters.locale || props.filters.author),
);

const columns = computed(() => [
    { key: 'title', label: 'Content' },
    { key: 'locale', label: 'Locale' },
    { key: 'author', label: 'Author' },
    {
        key: 'submitted_at',
        label: props.filters.queue === 'scheduled' ? 'Publishes' : 'Submitted',
        sortable: 'submitted',
        class: 'whitespace-nowrap',
    },
    { key: 'age', label: 'Age' },
]);

const rowHref = (row: ReviewRow) => show.url(row.id);

/** Clearing filters keeps the selected queue. */
const clearFilters = () => apply({ type: '', locale: '', author: '' });
</script>

<template>
    <Head title="Review queue" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Review queue"
            description="Check provenance, rights, accessibility and cultural accuracy, oldest first. You cannot approve your own versions."
        />

        <FilterChips :options="queueTabs" label="Queue" />

        <ListToolbar
            :searchable="false"
            :total="versions.total"
            :noun="['version', 'versions']"
            :chips="activeChips"
            label="Review queue filters"
            @remove="remove"
            @clear="clearFilters"
        >
            <NativeSelect
                v-model="filters.type"
                aria-label="Type"
                :options="types"
                placeholder="All types"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.locale"
                aria-label="Locale"
                :options="localeOptions"
                placeholder="All locales"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.author"
                aria-label="Author"
                :options="authorOptions"
                placeholder="Any author"
                @change="apply()"
            />
        </ListToolbar>

        <EmptyState
            v-if="!versions.data.length && !processing"
            :icon="hasFilters ? SearchX : ClipboardCheck"
            :title="
                hasFilters
                    ? 'No versions match these filters'
                    : filters.queue === 'in_review'
                      ? 'Nothing waiting for review'
                      : 'Nothing here'
            "
            :description="
                hasFilters
                    ? 'Clear the filters to see the whole queue.'
                    : 'Submitted versions appear here with their age.'
            "
        >
            <Button
                v-if="hasFilters"
                variant="outline"
                size="sm"
                @click="clearFilters"
                >Clear filters</Button
            >
        </EmptyState>

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="versions.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Versions"
                @sort="sortBy"
            >
                <template #cell-title="{ row }">
                    <Link :href="rowHref(row)" class="group block min-w-0">
                        <span
                            class="block font-medium group-hover:text-gold group-hover:underline"
                            >{{ row.title ?? 'Untitled' }}</span
                        >
                        <span class="text-xs text-muted-foreground"
                            >{{ row.type_label }} · v{{ row.version
                            }}<span v-if="row.change_summary">
                                · {{ row.change_summary }}</span
                            ></span
                        >
                    </Link>
                </template>
                <template #cell-locale="{ row }"
                    ><span
                        class="rounded bg-muted px-1.5 py-0.5 text-xs font-semibold"
                        >{{ row.locale.toUpperCase() }}</span
                    ></template
                >
                <template #cell-author="{ row }">
                    <span>{{ row.author ?? '—' }}</span>
                    <span v-if="row.is_own" class="ml-1 text-xs text-warning"
                        >(you)</span
                    >
                </template>
                <template #cell-submitted_at="{ row }">
                    <span class="text-xs">{{
                        dateTime(row.scheduled_for ?? row.submitted_at)
                    }}</span>
                </template>
                <template #cell-age="{ row }">
                    <span
                        class="text-xs font-medium"
                        :class="
                            (row.age_hours ?? 0) > 48
                                ? 'text-warning'
                                : 'text-muted-foreground'
                        "
                        >{{ ageLabel(row.age_hours) }}</span
                    >
                </template>
            </DataTable>

            <ListPagination :paginator="versions" />
        </template>
    </div>
</template>
