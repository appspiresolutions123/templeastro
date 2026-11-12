<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download, History, SearchX } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import StructuredValue from '@/components/admin/editorial/StructuredValue.vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import { xsrfToken } from '@/components/admin/editorial/filters';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useFormat } from '@/composables/useFormat';
import { exportMethod, index } from '@/routes/admin/audit';
import type { AuditRow, Option, PaginatedOf } from '@/types/admin-editorial';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Audit log', href: '/admin/audit' }] },
});

type AuditFilters = {
    actor: number | '' | null;
    action: string | null;
    subject_type: string | null;
    from: string;
    to: string;
    search: string | null;
    preset: string | null;
    sort: string;
};

const props = defineProps<{
    events: PaginatedOf<AuditRow>;
    filters: AuditFilters;
    actors: Option<number>[];
    subjectTypes: string[];
    actionPrefixes: string[];
    presets: { value: string; label: string; count: number }[];
}>();

const { dateTime, date } = useFormat();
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
} = useQueryFilters<AuditFilters>(index.url(), {
    ...props.filters,
    actor: props.filters.actor ?? '',
    action: props.filters.action ?? '',
    subject_type: props.filters.subject_type ?? '',
    search: props.filters.search ?? '',
    preset: props.filters.preset ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const actionOptions = computed(() =>
    props.actionPrefixes.map((p) => ({ value: p, label: `${p}.*` })),
);
const subjectOptions = computed(() =>
    props.subjectTypes.map((s) => ({ value: s, label: s })),
);

const quickViews = computed(() => [
    {
        key: 'all',
        label: 'All events',
        href: hrefWith({ preset: null }),
        active: !props.filters.preset,
    },
    ...props.presets.map((preset) => ({
        key: preset.value,
        label: preset.label,
        href: hrefWith({ preset: preset.value }),
        active: props.filters.preset === preset.value,
        count: preset.count,
    })),
]);

const activeChips = computed(() =>
    chips({
        search: { label: 'Search' },
        actor: { label: 'Actor', options: props.actors },
        action: { label: 'Action', options: actionOptions.value },
        subject_type: { label: 'Subject', options: subjectOptions.value },
        from: { label: 'From', format: date },
        to: { label: 'To', format: date },
    }),
);

const hasFilters = computed(() =>
    Object.entries(props.filters).some(
        ([key, value]) => key !== 'sort' && value !== null && value !== '',
    ),
);

const columns = [
    { key: 'created_at', label: 'When (IST)', sortable: 'time' },
    { key: 'action', label: 'Action' },
    { key: 'actor', label: 'Actor' },
    { key: 'subject', label: 'Subject' },
    {
        key: 'reason',
        label: 'Reason',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
];

const selected = ref<AuditRow | null>(null);

const exportOpen = ref(false);
const purpose = ref('');
const exportError = ref('');
const exporting = ref(false);

const runExport = async () => {
    if (purpose.value.trim().length < 5) {
        exportError.value =
            'State why you need this export (at least 5 characters).';

        return;
    }

    exporting.value = true;
    exportError.value = '';

    try {
        const query = Object.fromEntries(
            Object.entries(props.filters).filter(
                ([, v]) => v !== null && v !== '' && v !== undefined,
            ),
        );
        const response = await fetch(exportMethod.url(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json, text/csv',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ ...query, purpose: purpose.value.trim() }),
        });

        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            exportError.value =
                body?.errors?.purpose?.[0] ?? body?.message ?? 'Export failed.';

            return;
        }

        const blob = await response.blob();
        const name =
            response.headers
                .get('content-disposition')
                ?.match(/filename="?([^";]+)"?/)?.[1] ?? 'audit-log.csv';
        const url = URL.createObjectURL(blob);
        const link = Object.assign(document.createElement('a'), {
            href: url,
            download: name,
        });
        link.click();
        URL.revokeObjectURL(url);
        exportOpen.value = false;
        purpose.value = '';
        toast.success('Export downloaded and recorded in the audit log.');
    } finally {
        exporting.value = false;
    }
};
</script>

<template>
    <Head title="Audit log" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Audit log"
            description="Append-only record of staff actions. Entries cannot be edited or deleted; exports are audited."
        >
            <template #actions>
                <Button variant="outline" @click="exportOpen = true"
                    ><Download class="size-4" /> Export CSV</Button
                >
            </template>
        </AdminPageHeader>

        <FilterChips :options="quickViews" label="Quick views" />

        <ListToolbar
            v-model:search="filters.search"
            search-placeholder="Subject, reason or action"
            search-label="Search subject label, reason or action"
            :total="events.total"
            :noun="['event', 'events']"
            :chips="activeChips"
            :advanced-open="!!(filters.from || filters.to)"
            label="Audit filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.actor"
                aria-label="Actor"
                :options="actors"
                placeholder="Any actor"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.action"
                aria-label="Action"
                :options="actionOptions"
                placeholder="Any action"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.subject_type"
                aria-label="Subject type"
                :options="subjectOptions"
                placeholder="Any subject"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    From (IST)
                    <Input
                        v-model="filters.from"
                        type="date"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    To (IST)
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
            v-if="!events.data.length && !processing"
            :icon="hasFilters ? SearchX : History"
            :title="
                hasFilters
                    ? 'No events match these filters'
                    : 'No audit events yet'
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
                :rows="events.data"
                row-key="id"
                :sort="filters.sort || '-time'"
                :loading="processing"
                caption="Audit events"
                @sort="sortBy"
            >
                <template #cell-created_at="{ row }">
                    <button
                        type="button"
                        class="text-left text-sm hover:text-gold hover:underline xl:whitespace-nowrap"
                        @click="selected = row"
                    >
                        {{ dateTime(row.created_at) }}
                    </button>
                </template>
                <template #cell-action="{ row }">
                    <button
                        type="button"
                        class="rounded-md bg-primary/10 px-2 py-0.5 font-mono text-xs text-info hover:bg-primary/20"
                        :aria-label="`Details for ${row.action}`"
                        @click="selected = row"
                    >
                        {{ row.action }}
                    </button>
                </template>
                <template #cell-actor="{ row }">
                    <span class="text-sm">{{
                        row.actor?.name ?? 'System'
                    }}</span>
                </template>
                <template #cell-subject="{ row }">
                    <span class="text-xs"
                        >{{ row.subject_type ?? '—'
                        }}<span v-if="row.subject_id">
                            #{{ row.subject_id }}</span
                        ></span
                    >
                    <span
                        v-if="row.subject_label"
                        class="block max-w-56 truncate text-xs text-muted-foreground"
                        >{{ row.subject_label }}</span
                    >
                </template>
                <template #cell-reason="{ row }">
                    <span
                        class="line-clamp-2 max-w-xs text-xs text-muted-foreground"
                        >{{ row.reason ?? '—' }}</span
                    >
                </template>
            </DataTable>

            <ListPagination :paginator="events" />
        </template>

        <Sheet :open="!!selected" @update:open="(v) => !v && (selected = null)">
            <SheetContent class="w-full overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle class="font-mono">{{
                        selected?.action
                    }}</SheetTitle>
                    <SheetDescription
                        >Event #{{ selected?.id }} ·
                        {{ dateTime(selected?.created_at) }}
                        IST</SheetDescription
                    >
                </SheetHeader>
                <dl
                    v-if="selected"
                    class="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2 px-4 text-sm"
                >
                    <dt class="text-muted-foreground">Actor</dt>
                    <dd class="break-words">
                        {{
                            selected.actor
                                ? `${selected.actor.name} (${selected.actor.email})`
                                : 'System'
                        }}
                    </dd>
                    <dt class="text-muted-foreground">Subject</dt>
                    <dd class="break-words">
                        {{ selected.subject_type ?? '—' }}
                        {{
                            selected.subject_id ? `#${selected.subject_id}` : ''
                        }}
                        {{ selected.subject_label ?? '' }}
                    </dd>
                    <dt class="text-muted-foreground">Reason</dt>
                    <dd class="whitespace-pre-line">
                        {{ selected.reason ?? '—' }}
                    </dd>
                    <dt class="text-muted-foreground">IP address</dt>
                    <dd class="font-mono text-xs">
                        {{ selected.ip_address ?? '—' }}
                    </dd>
                </dl>
                <div v-if="selected" class="px-4 pb-6">
                    <p class="mb-1 text-sm text-muted-foreground">Details</p>
                    <div
                        class="max-h-[50vh] overflow-auto rounded-xl bg-muted/60 p-3"
                    >
                        <StructuredValue
                            v-if="selected.meta"
                            :value="selected.meta"
                        />
                        <span v-else class="text-xs text-muted-foreground"
                            >None</span
                        >
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <ActionDialog
            v-model:open="exportOpen"
            title="Export the audit log"
            :description="`Downloads the ${events.total.toLocaleString('en-IN')} events matching the current filters as CSV. The export and its purpose are recorded.`"
            submit-label="Download CSV"
            :processing="exporting"
            @submit="runExport"
        >
            <FormField
                id="export-purpose"
                label="Purpose"
                required
                :error="exportError"
                hint="For example: quarterly access review."
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="purpose"
                        :rows="2"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
