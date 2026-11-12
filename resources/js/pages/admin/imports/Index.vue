<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Download, FileSpreadsheet, SearchX, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { index, show, store, template } from '@/routes/admin/imports';
import type { ImportSummary, PaginatedOf } from '@/types/admin-editorial';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Imports', href: '/admin/imports' }] },
});

type Filters = {
    type: string | null;
    status: string | null;
    issues: string | null;
    q: string | null;
    sort: string;
};

const props = defineProps<{
    imports: PaginatedOf<ImportSummary>;
    filters: Filters;
    counts: { open: number; in_review: number };
    types: {
        value: string;
        label: string;
        columns: string[];
        required: string[];
    }[];
}>();

const { dateTime } = useFormat();
const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
    hrefWith,
} = useQueryFilters<Filters>(
    index.url(),
    Object.fromEntries(
        Object.entries(props.filters).map(([key, value]) => [key, value ?? '']),
    ) as Filters,
);

const statusOptions = [
    { value: 'open', label: 'Open (not yet published)' },
    { value: 'mapping', label: 'Needs mapping' },
    { value: 'staged', label: 'Staged' },
    { value: 'in_review', label: 'In review' },
    { value: 'published', label: 'Published' },
    { value: 'rejected', label: 'Rejected' },
    { value: 'discarded', label: 'Discarded' },
];

const issueOptions = [{ value: 'errors', label: 'Has invalid rows' }];

const presets = computed(() =>
    [
        { key: 'all', label: 'All imports', query: {} },
        {
            key: 'open',
            label: 'Needs action',
            query: { status: 'open' },
            count: props.counts.open,
        },
        {
            key: 'in_review',
            label: 'Needs review',
            query: { status: 'in_review' },
            count: props.counts.in_review,
        },
        { key: 'errors', label: 'With errors', query: { issues: 'errors' } },
        {
            key: 'published',
            label: 'Published',
            query: { status: 'published' },
        },
    ].map((preset) => {
        const query = preset.query as Partial<Filters>;

        return {
            key: preset.key,
            label: preset.label,
            count: preset.count,
            href: hrefWith({
                type: null,
                q: null,
                status: query.status ?? null,
                issues: query.issues ?? null,
            }),
            active:
                !props.filters.type &&
                !props.filters.q &&
                (props.filters.status ?? null) === (query.status ?? null) &&
                (props.filters.issues ?? null) === (query.issues ?? null),
        };
    }),
);

const activeChips = computed(() =>
    chips({
        q: { label: 'File' },
        type: { label: 'Type', options: props.types },
        status: { label: 'Status', options: statusOptions },
        issues: { label: 'Rows', options: issueOptions },
    }),
);

const hasFilters = computed(
    () =>
        !!(
            props.filters.type ||
            props.filters.status ||
            props.filters.issues ||
            props.filters.q
        ),
);

const templateItems = computed(() =>
    props.types.map((type) => ({
        label: `${type.label} template`,
        icon: Download,
        href: template.url(type.value),
        external: true,
    })),
);

const uploadOpen = ref(false);
const form = useForm({ type: 'panchangam', file: null as File | null });
const errors = computed(() => form.errors as Record<string, string>);
const selectedType = computed(() =>
    props.types.find((t) => t.value === form.type),
);

const startUpload = () => {
    form.reset();
    form.clearErrors();
    uploadOpen.value = true;
};

const submit = () => form.post(store.url(), { forceFormData: true });

const columns = [
    { key: 'original_name', label: 'File', sortable: 'name' },
    { key: 'status', label: 'Status' },
    { key: 'rows', label: 'Rows' },
    {
        key: 'people',
        label: 'Uploaded / reviewed',
        class: 'hidden xl:table-cell',
    },
    {
        key: 'created_at',
        label: 'Uploaded',
        sortable: 'uploaded',
        class: 'whitespace-nowrap',
    },
];

const rowHref = (row: ImportSummary) => show.url(row.id);
</script>

<template>
    <Head title="Imports" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Data imports"
            description="Stage Panchangam days and festival dates from CSV; every row is validated and a different reviewer publishes the valid rows."
        >
            <template #actions>
                <Button @click="startUpload"
                    ><Upload class="size-4" /> New import</Button
                >
                <ActionMenu :items="templateItems" label="Download templates" />
            </template>
        </AdminPageHeader>

        <FilterChips :options="presets" label="Quick views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="File name"
            search-label="Search imports by file name"
            :total="imports.total"
            :noun="['import', 'imports']"
            :chips="activeChips"
            label="Import filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.type"
                aria-label="Type"
                :options="types"
                placeholder="All types"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.status"
                aria-label="Status"
                :options="statusOptions"
                placeholder="Any status"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.issues"
                aria-label="Row validity"
                :options="issueOptions"
                placeholder="Any rows"
                @change="apply()"
            />
        </ListToolbar>

        <EmptyState
            v-if="!imports.data.length && !processing"
            :icon="hasFilters ? SearchX : FileSpreadsheet"
            :title="
                hasFilters ? 'No imports match these filters' : 'No imports yet'
            "
            :description="
                hasFilters
                    ? 'Clear the filters to see all imports.'
                    : 'Download a template, fill it from the approved source and stage it with New import.'
            "
        >
            <Button
                v-if="hasFilters"
                variant="outline"
                size="sm"
                @click="clear()"
                >Clear filters</Button
            >
            <Button v-else size="sm" @click="startUpload"
                ><Upload class="size-4" /> New import</Button
            >
        </EmptyState>

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="imports.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Imports"
                @sort="sortBy"
            >
                <template #cell-original_name="{ row }">
                    <Link :href="rowHref(row)" class="group block min-w-0">
                        <span
                            class="block font-medium break-all group-hover:text-gold group-hover:underline"
                            >#{{ row.id }} · {{ row.original_name }}</span
                        >
                        <span class="text-xs text-muted-foreground">{{
                            row.type_label
                        }}</span>
                    </Link>
                </template>
                <template #cell-status="{ row }"
                    ><StatusPill :status="row.status"
                /></template>
                <template #cell-rows="{ row }">
                    <span class="text-xs whitespace-nowrap"
                        ><span class="text-success"
                            >{{ row.valid_count }} valid</span
                        ><template v-if="row.invalid_count">
                            ·
                            <span class="text-vermilion"
                                >{{ row.invalid_count }} invalid</span
                            ></template
                        ></span
                    >
                </template>
                <template #cell-people="{ row }"
                    ><span class="text-xs"
                        >{{ row.creator ?? '—' }} /
                        {{ row.reviewer ?? '—' }}</span
                    ></template
                >
                <template #cell-created_at="{ row }"
                    ><span class="text-xs text-muted-foreground">{{
                        dateTime(row.created_at)
                    }}</span></template
                >
            </DataTable>

            <ListPagination :paginator="imports" />
        </template>

        <ActionDialog
            v-model:open="uploadOpen"
            title="New import"
            description="Upload a UTF-8 CSV of up to 2,000 rows. Columns that differ from the template can be mapped after upload."
            submit-label="Validate and preview"
            :processing="form.processing"
            :disabled="!form.file"
            wide
            @submit="submit"
        >
            <FormField
                id="import-type"
                label="Data type"
                :error="errors.type"
                required
            >
                <template #default="{ id }"
                    ><NativeSelect
                        :id="id"
                        v-model="form.type"
                        :options="types"
                /></template>
            </FormField>
            <FormField
                id="import-file"
                label="CSV file"
                :error="errors.file ?? errors.domain"
                required
            >
                <template #default="{ id, describedBy, invalid }">
                    <input
                        :id="id"
                        type="file"
                        accept=".csv,text/csv"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid || undefined"
                        class="block w-full rounded-md border border-dashed border-border p-3 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-primary-foreground"
                        @change="
                            form.file =
                                ($event.target as HTMLInputElement)
                                    .files?.[0] ?? null
                        "
                    />
                </template>
            </FormField>
            <div
                v-if="selectedType"
                class="rounded-xl border border-border/70 bg-muted/20 p-3 text-xs"
            >
                <p class="mb-1.5 text-muted-foreground">
                    Template columns (<span
                        class="font-semibold text-foreground"
                        >outlined</span
                    >
                    = required)
                </p>
                <ul class="flex flex-wrap gap-1">
                    <li
                        v-for="column in selectedType.columns"
                        :key="column"
                        class="rounded-md bg-muted px-1.5 py-0.5 font-mono"
                        :class="
                            selectedType.required.includes(column)
                                ? 'font-bold text-foreground ring-1 ring-gold/40'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ column }}
                    </li>
                </ul>
                <p class="mt-2 text-muted-foreground">
                    Dates use YYYY-MM-DD, times YYYY-MM-DD HH:MM. Every row
                    needs its source and rights; invalid rows never publish.
                </p>
            </div>
        </ActionDialog>
    </div>
</template>
