<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlarmClock,
    CalendarDays,
    ChevronDown,
    FileStack,
    FileText,
    HelpCircle,
    Landmark,
    Library,
    Plus,
    ScrollText,
    SearchX,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import CreateContentDialog from '@/components/admin/editorial/CreateContentDialog.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import SavedViews from '@/components/admin/list/SavedViews.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useFormat } from '@/composables/useFormat';
import {
    edit,
    exportMethod as contentExport,
    index,
} from '@/routes/admin/content';
import type {
    ContentListRow,
    ContentType,
    Option,
    PaginatedOf,
} from '@/types/admin-editorial';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Content', href: '/admin/content' }] },
});

type Filters = {
    type: string | null;
    status: string | null;
    locale: string | null;
    review: string | null;
    mine: string | null;
    search: string | null;
    sort: string;
};

const props = defineProps<{
    items: PaginatedOf<ContentListRow>;
    filters: Filters;
    types: Option[];
    scoped?: boolean;
    quickViews: {
        mine: number;
        in_review: number;
        returned: number;
        scheduled: number;
    };
    options: {
        cities: Option<number>[];
        categories: Option<number>[];
        helpCategories: Option[];
        policySlugs: Option[];
    };
}>();

const { relative, date } = useFormat();
const url = index.url();
const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
    isDirty,
} = useQueryFilters<Filters>(
    url,
    Object.fromEntries(
        Object.entries(props.filters).map(([key, value]) => [key, value ?? '']),
    ) as Filters,
);

const icons: Record<ContentType, Component> = {
    temple: Landmark,
    festival: CalendarDays,
    article: Library,
    help: HelpCircle,
    policy: ScrollText,
    page: FileText,
};

const createType = ref<ContentType | null>(null);
const createOpen = ref(false);
const startCreate = (type: ContentType) => {
    createType.value = type;
    createOpen.value = true;
};

const statuses: Option[] = [
    { value: 'draft', label: 'Draft' },
    { value: 'in_review', label: 'Has version in review' },
    { value: 'returned', label: 'Has returned version' },
    { value: 'scheduled', label: 'Has scheduled version' },
    { value: 'published', label: 'Published' },
    { value: 'archived', label: 'Archived' },
    { value: 'superseded', label: 'Superseded' },
];

const localeOptions: Option[] = [
    { value: 'te', label: 'Telugu approved' },
    { value: 'te_missing', label: 'Telugu missing' },
];

const reviewOptions: Option[] = [
    { value: 'due', label: 'Freshness check due' },
];

type Preset = {
    key: string;
    label: string;
    query: Partial<Record<keyof Filters, string>>;
    count?: keyof typeof props.quickViews;
};

const presets: Preset[] = [
    { key: 'all', label: 'All', query: {} },
    { key: 'mine', label: 'My drafts', query: { mine: '1' }, count: 'mine' },
    {
        key: 'returned',
        label: 'Returned',
        query: { status: 'returned' },
        count: 'returned',
    },
    {
        key: 'in_review',
        label: 'In review',
        query: { status: 'in_review' },
        count: 'in_review',
    },
    {
        key: 'scheduled',
        label: 'Scheduled',
        query: { status: 'scheduled' },
        count: 'scheduled',
    },
    { key: 'stale', label: 'Freshness due', query: { review: 'due' } },
    { key: 'te', label: 'Telugu missing', query: { locale: 'te_missing' } },
];

const filterKeys = [
    'type',
    'status',
    'locale',
    'review',
    'mine',
    'search',
] as const;

const quickViewOptions = computed(() =>
    presets.map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: index.url({ query: preset.query }),
        active: filterKeys.every(
            (key) => (props.filters[key] || '') === (preset.query[key] ?? ''),
        ),
        count: preset.count ? props.quickViews[preset.count] : undefined,
    })),
);

const activeChips = computed(() =>
    chips({
        search: { label: 'Search' },
        type: { label: 'Type', options: props.types },
        status: { label: 'Status', options: statuses },
        locale: { label: 'Telugu', options: localeOptions },
        review: { label: 'Freshness', options: reviewOptions },
        mine: { label: 'Author', format: () => 'My drafts' },
    }),
);

const columns = [
    { key: 'title', label: 'Title', sortable: 'title' },
    { key: 'status', label: 'Status', sortable: 'status' },
    {
        key: 'telugu',
        label: 'Telugu',
        class: 'hidden xl:table-cell',
    },
    {
        key: 'freshness',
        label: 'Freshness',
        class: 'hidden xl:table-cell',
    },
    {
        key: 'updated_at',
        label: 'Updated',
        sortable: 'updated',
        class: 'whitespace-nowrap',
    },
];

const rowHref = (row: ContentListRow) =>
    edit.url({ type: row.type, id: row.id });
</script>

<template>
    <Head title="Content" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Content"
            :description="
                scoped
                    ? `Draft ${types.map((t) => t.label.toLowerCase()).join(', ')} content; a reviewer approves it before it goes live.`
                    : 'Temples, festivals, library, help, pages and policies — drafts go live only after a different reviewer approves them.'
            "
        >
            <template #actions>
                <ExportDialog
                    :url="contentExport.url()"
                    label="Export CSV"
                    :filters="props.filters"
                    description="Downloads the current filtered list: type, title, slug, status, live and pending versions, Telugu approval and freshness dates. The export and its purpose are recorded in the audit log."
                    purpose-hint="For example: quarterly freshness review."
                />
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            ><Plus class="size-4" /> New content
                            <ChevronDown class="size-4 opacity-70"
                        /></Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <DropdownMenuItem
                            v-for="type in types"
                            :key="type.value"
                            @select="startCreate(type.value as ContentType)"
                        >
                            <component
                                :is="icons[type.value as ContentType]"
                                class="size-4"
                            />
                            {{ type.label }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViewOptions" label="Quick views" />

        <ListToolbar
            v-model:search="filters.search"
            search-placeholder="Search title or slug"
            search-label="Search content by title or slug"
            :total="items.total"
            :noun="['record', 'records']"
            :chips="activeChips"
            label="Content filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-if="types.length > 1"
                v-model="filters.type"
                aria-label="Type"
                :options="types"
                placeholder="All types"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.status"
                aria-label="Status"
                :options="statuses"
                placeholder="Any status"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.locale"
                aria-label="Telugu coverage"
                :options="localeOptions"
                placeholder="Any language"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.review"
                aria-label="Freshness"
                :options="reviewOptions"
                placeholder="Any freshness"
                @change="apply()"
            />
            <template #actions>
                <SavedViews list="content" url="/admin/content" />
            </template>
        </ListToolbar>

        <EmptyState
            v-if="!items.data.length && !processing"
            :icon="isDirty ? SearchX : FileStack"
            :title="
                isDirty ? 'No content matches these filters' : 'No content yet'
            "
            :description="
                isDirty
                    ? 'Try another quick view, or clear the filters.'
                    : 'Create the first draft with New content.'
            "
        >
            <Button v-if="isDirty" variant="outline" size="sm" @click="clear()"
                >Clear filters</Button
            >
        </EmptyState>

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="items.data"
                row-key="key"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Content"
                @sort="sortBy"
            >
                <template #cell-title="{ row }">
                    <Link
                        :href="rowHref(row)"
                        class="group flex min-w-0 items-start gap-3 text-left"
                    >
                        <span
                            class="mt-0.5 hidden size-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-info ring-1 ring-primary/20 sm:grid"
                        >
                            <component
                                :is="icons[row.type]"
                                class="size-4"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="min-w-0">
                            <span
                                class="block font-medium group-hover:text-gold group-hover:underline"
                                >{{ row.title }}</span
                            >
                            <span
                                class="block truncate text-xs text-muted-foreground"
                            >
                                {{ row.type_label
                                }}<span v-if="row.version">
                                    · v{{ row.version }}</span
                                >
                                <span class="hidden xl:inline"
                                    >· /{{ row.slug }}</span
                                >
                                <span v-if="row.occurrences">
                                    · {{ row.occurrences.published }}/{{
                                        row.occurrences.total
                                    }}
                                    dates live</span
                                >
                            </span>
                        </span>
                    </Link>
                </template>
                <template #cell-status="{ row }">
                    <div
                        class="flex flex-wrap justify-end gap-1 md:justify-start"
                    >
                        <StatusPill :status="row.status" />
                        <StatusPill
                            v-for="(p, i) in row.pending"
                            :key="i"
                            :status="p.status"
                            :label="`${p.label} · ${p.locale.toUpperCase()}`"
                        />
                    </div>
                </template>
                <template #cell-telugu="{ row }">
                    <span
                        class="text-xs"
                        :class="
                            row.telugu
                                ? 'text-success'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ row.telugu ? 'Approved' : 'Missing' }}
                    </span>
                </template>
                <template #cell-freshness="{ row }">
                    <span
                        v-if="row.review_due"
                        class="inline-flex items-center gap-1 text-xs font-medium text-warning"
                    >
                        <AlarmClock class="size-3.5" aria-hidden="true" />
                        Check due
                    </span>
                    <span
                        v-else-if="row.checked_at"
                        class="text-xs text-muted-foreground"
                        >Checked {{ date(row.checked_at) }}</span
                    >
                    <span v-else class="text-xs text-muted-foreground">—</span>
                </template>
                <template #cell-updated_at="{ row }">
                    <span
                        class="text-xs text-muted-foreground"
                        :title="row.updated_at ?? ''"
                        >{{ relative(row.updated_at) }}</span
                    >
                </template>
            </DataTable>

            <ListPagination :paginator="items" />
        </template>

        <CreateContentDialog
            v-model:open="createOpen"
            :type="createType"
            :options="options"
        />
    </div>
</template>
