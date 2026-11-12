<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ExternalLink, LifeBuoy, SearchX } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import SavedViews from '@/components/admin/list/SavedViews.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import NewCaseDialog from '@/components/admin/ops/support/NewCaseDialog.vue';
import type {
    CaseRow,
    CorrectionRow,
} from '@/components/admin/ops/support/types';
import {
    caseStatusTone,
    priorityTone,
} from '@/components/admin/ops/support/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { decide } from '@/routes/admin/corrections';
import {
    exportMethod as supportExport,
    index as supportIndex,
    show as caseShow,
} from '@/routes/admin/support';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Support cases', href: '/admin/support' }],
    },
});

type Filters = {
    tab: 'cases' | 'corrections';
    category: string;
    priority: string;
    status: string;
    assignee: string;
    due: string;
    source: string;
    q: string;
    sort: string;
};

type QuickViewCounts = {
    needs_action: number;
    mine: number;
    unassigned: number;
    overdue: number;
    urgent: number;
};

const props = defineProps<{
    filters: Filters;
    cases: Paginated<CaseRow>;
    corrections: Paginated<CorrectionRow> | null;
    pendingCorrections: number;
    quickViews: QuickViewCounts;
    categoryOptions: Option[];
    statusOptions: Option[];
    sourceOptions: Option[];
    assigneeOptions: { id: number; name: string }[];
    newCaseSources: Option[];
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
} = useQueryFilters(supportIndex.url(), { ...props.filters });

const { appointment, dateTime, relative, zoneLabel } = useFormat();

const isCases = computed(() => props.filters.tab === 'cases');

const presets: {
    key: string;
    label: string;
    query: Partial<Filters>;
    count?: keyof QuickViewCounts;
}[] = [
    { key: 'all', label: 'All', query: {} },
    {
        key: 'needs_action',
        label: 'Needs action',
        query: { status: 'needs_action' },
        count: 'needs_action',
    },
    {
        key: 'mine',
        label: 'Mine',
        query: { assignee: 'me', status: 'active' },
        count: 'mine',
    },
    {
        key: 'unassigned',
        label: 'Unassigned',
        query: { assignee: 'unassigned', status: 'active' },
        count: 'unassigned',
    },
    {
        key: 'overdue',
        label: 'Overdue',
        query: { due: 'overdue' },
        count: 'overdue',
    },
    {
        key: 'urgent',
        label: 'Urgent',
        query: { priority: 'urgent', status: 'active' },
        count: 'urgent',
    },
];

const presetMatches = (query: Partial<Filters>) =>
    isCases.value &&
    (
        [
            'category',
            'priority',
            'status',
            'assignee',
            'due',
            'source',
            'q',
        ] as const
    ).every((key) => (props.filters[key] || '') === (query[key] ?? ''));

const views = computed(() => [
    ...presets.map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: supportIndex.url({ query: preset.query }),
        active: presetMatches(preset.query),
        count: preset.count ? props.quickViews[preset.count] || null : null,
    })),
    {
        key: 'corrections',
        label: 'Content corrections',
        href: supportIndex.url({ query: { tab: 'corrections' } }),
        active: !isCases.value,
        count: props.pendingCorrections || null,
    },
]);

const priorityOptions: Option[] = [
    { value: 'urgent', label: 'Urgent' },
    { value: 'high', label: 'High' },
    { value: 'normal', label: 'Normal' },
    { value: 'low', label: 'Low' },
];

const statusFilterOptions = computed<Option[]>(() => [
    { value: 'needs_action', label: 'Needs action (open, in progress)' },
    { value: 'active', label: 'Not closed (incl. awaiting)' },
    ...props.statusOptions,
]);

const assigneeFilterOptions = computed<Option[]>(() => [
    { value: 'me', label: 'Me' },
    { value: 'unassigned', label: 'Unassigned' },
    ...props.assigneeOptions.map((staff) => ({
        value: String(staff.id),
        label: staff.name,
    })),
]);

const dueOptions: Option[] = [
    { value: 'overdue', label: 'Overdue' },
    { value: 'today', label: 'Due today' },
    { value: 'week', label: 'Due within 7 days' },
    { value: 'none', label: 'No due date' },
];

const activeChips = computed(() =>
    chips({
        q: { label: 'Reference' },
        status: { label: 'Status', options: statusFilterOptions.value },
        priority: { label: 'Priority', options: priorityOptions },
        category: { label: 'Category', options: props.categoryOptions },
        assignee: { label: 'Assignee', options: assigneeFilterOptions.value },
        due: { label: 'Due', options: dueOptions },
        source: { label: 'Source', options: props.sourceOptions },
    }),
);

const exportFilters = computed(() => {
    const { tab: _tab, ...rest } = props.filters;

    return rest;
});

const columns = [
    { key: 'reference', label: 'Case', sortable: 'reference' },
    {
        key: 'priority',
        label: 'Priority',
        sortable: 'priority',
        class: 'hidden xl:table-cell',
    },
    { key: 'status', label: 'Status' },
    {
        key: 'assignee',
        label: 'Assignee',
        class: 'hidden xl:table-cell',
    },
    { key: 'due_at', label: 'Due', sortable: 'due' },
    {
        key: 'booking',
        label: 'Booking / source',
        class: 'hidden 2xl:table-cell',
        hideOnMobile: true,
    },
    {
        key: 'updated_at',
        label: 'Updated',
        sortable: 'updated',
        class: 'hidden 2xl:table-cell',
        hideOnMobile: true,
    },
];

const rowHref = (row: CaseRow) => caseShow.url(row.id);

const correctionColumns = [
    { key: 'reference', label: 'Suggestion' },
    { key: 'subject', label: 'Record' },
    { key: 'proposed', label: 'Proposed change' },
    { key: 'status', label: 'Status' },
    { key: 'created_at', label: 'Submitted', class: 'hidden xl:table-cell' },
    { key: 'actions', label: 'Decision' },
];

const correctionTone: Record<string, string> = {
    submitted: 'info',
    approved: 'success',
    rejected: 'muted',
};

const decisionOpen = ref(false);
const selected = ref<CorrectionRow | null>(null);
const decisionForm = useForm<{
    decision: 'approved' | 'rejected';
    reason: string;
}>({ decision: 'approved', reason: '' });

const openDecision = (
    correction: CorrectionRow,
    decision: 'approved' | 'rejected',
) => {
    selected.value = correction;
    decisionForm.reset();
    decisionForm.clearErrors();
    decisionForm.decision = decision;
    decisionOpen.value = true;
};

const submitDecision = () => {
    if (!selected.value) {
        return;
    }

    decisionForm.post(decide.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => (decisionOpen.value = false),
    });
};
</script>

<template>
    <Head title="Support cases" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Support cases"
            description="Urgent appointment and payment issues first. Public replies never include internal notes."
        >
            <template #actions>
                <ExportDialog
                    v-if="isCases"
                    :url="supportExport.url()"
                    label="Export CSV"
                    :filters="exportFilters"
                    description="Downloads the current filtered list: case and booking references, category, priority, status, source, assignee and dates. No devotee names, contact details or messages. The export and its purpose are recorded in the audit log."
                    purpose-hint="For example: monthly SLA review."
                />
                <NewCaseDialog
                    :category-options="categoryOptions"
                    :source-options="newCaseSources"
                />
            </template>
        </AdminPageHeader>

        <FilterChips label="Support views" :options="views" />

        <template v-if="isCases">
            <ListToolbar
                v-model:search="filters.q"
                search-placeholder="SC- or TA- reference"
                search-label="Search by case or booking reference"
                :total="cases.total"
                :noun="['case', 'cases']"
                :chips="activeChips"
                :advanced-open="!!(filters.source || filters.category)"
                label="Case filters"
                @search="applyDebounced()"
                @remove="remove"
                @clear="clear()"
            >
                <NativeSelect
                    v-model="filters.status"
                    aria-label="Status"
                    :options="statusFilterOptions"
                    placeholder="Any status"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.priority"
                    aria-label="Priority"
                    :options="priorityOptions"
                    placeholder="Any priority"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.assignee"
                    aria-label="Assignee"
                    :options="assigneeFilterOptions"
                    placeholder="Any assignee"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.due"
                    aria-label="Due"
                    :options="dueOptions"
                    placeholder="Any due date"
                    @change="apply()"
                />
                <template #advanced>
                    <label class="grid gap-1 text-xs text-muted-foreground">
                        Category
                        <NativeSelect
                            v-model="filters.category"
                            :options="categoryOptions"
                            placeholder="Any category"
                            @change="apply()"
                        />
                    </label>
                    <label class="grid gap-1 text-xs text-muted-foreground">
                        Source
                        <NativeSelect
                            v-model="filters.source"
                            :options="sourceOptions"
                            placeholder="Any source"
                            @change="apply()"
                        />
                    </label>
                </template>
                <template #actions>
                    <SavedViews list="support" url="/admin/support" />
                </template>
            </ListToolbar>

            <EmptyState
                v-if="!cases.data.length && !processing && activeChips.length"
                :icon="SearchX"
                title="No cases match these filters"
                description="Try another view or clear the filters."
            >
                <Button variant="outline" size="sm" @click="clear()"
                    >Clear filters</Button
                >
            </EmptyState>
            <EmptyState
                v-else-if="!cases.data.length && !processing"
                :icon="LifeBuoy"
                title="No support cases yet"
                description="Cases opened by devotees, or recorded by staff from calls and messages, appear here."
            />

            <template v-else>
                <DataTable
                    :columns="columns"
                    :rows="cases.data"
                    row-key="id"
                    :sort="filters.sort"
                    :loading="processing"
                    :row-href="rowHref"
                    caption="Support cases"
                    @sort="sortBy"
                >
                    <template #cell-reference="{ row }">
                        <div class="max-w-xs min-w-0">
                            <Link
                                :href="caseShow.url(row.id)"
                                class="font-mono text-sm font-semibold hover:text-gold hover:underline"
                                >{{ row.reference }}</Link
                            >
                            <p class="truncate text-sm" :title="row.subject">
                                {{ row.subject }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ row.category_label }}
                            </p>
                        </div>
                    </template>
                    <template #cell-priority="{ row }"
                        ><StatusBadge
                            :label="row.priority"
                            :tone="priorityTone[row.priority] ?? 'info'"
                            class="capitalize"
                    /></template>
                    <template #cell-status="{ row }">
                        <div
                            class="flex flex-col items-end gap-1 md:items-start"
                        >
                            <StatusBadge
                                :label="row.status_label"
                                :tone="caseStatusTone[row.status] ?? 'info'"
                                :dot="false"
                            />
                            <span
                                v-if="
                                    row.priority === 'urgent' ||
                                    row.priority === 'high'
                                "
                                class="text-xs font-medium capitalize xl:hidden"
                                :class="
                                    row.priority === 'urgent'
                                        ? 'text-vermilion'
                                        : 'text-warning'
                                "
                                >{{ row.priority }} priority</span
                            >
                        </div>
                    </template>
                    <template #cell-assignee="{ row }">
                        <span v-if="row.assignee">{{ row.assignee }}</span>
                        <span v-else class="text-xs font-medium text-warning"
                            >Unassigned</span
                        >
                    </template>
                    <template #cell-due_at="{ row }">
                        <time
                            v-if="row.due_at"
                            :datetime="row.due_at"
                            :title="`${dateTime(row.due_at)} ${zoneLabel()}`"
                            class="inline-flex items-start gap-1 text-sm"
                            :class="
                                row.is_overdue
                                    ? 'font-medium text-vermilion'
                                    : ''
                            "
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
                                {{ relative(row.due_at) }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{ appointment(row.due_at) }}</span
                                >
                            </span>
                        </time>
                        <span v-else class="text-muted-foreground">—</span>
                    </template>
                    <template #cell-booking="{ row }">
                        <span class="font-mono text-sm">{{
                            row.booking_reference ?? '—'
                        }}</span>
                        <span
                            class="block text-xs text-muted-foreground capitalize"
                            >{{ row.source.replaceAll('_', ' ') }}</span
                        >
                    </template>
                    <template #cell-updated_at="{ row }"
                        ><TimeStamp :value="row.updated_at"
                    /></template>
                </DataTable>

                <ListPagination :paginator="cases" />
            </template>
        </template>

        <template v-else-if="corrections">
            <InfoCallout tone="gold" title="Corrections never publish directly">
                Approving only records the decision; an editor drafts the change
                and it goes through review.
            </InfoCallout>

            <DataTable
                :columns="correctionColumns"
                :rows="corrections.data"
                row-key="id"
                empty="No correction suggestions yet."
            >
                <template #cell-reference="{ row }">
                    <span class="font-mono text-sm font-semibold">{{
                        row.reference
                    }}</span>
                    <span class="block text-xs text-muted-foreground"
                        >Field: {{ row.field }}</span
                    >
                </template>
                <template #cell-subject="{ row }">
                    <span class="text-sm font-medium">{{
                        row.subject_label
                    }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        row.subject_type
                    }}</span>
                </template>
                <template #cell-proposed="{ row }">
                    <p class="max-w-sm text-right text-sm md:text-left">
                        {{ row.excerpt }}
                    </p>
                    <a
                        v-if="row.source_url"
                        :href="row.source_url"
                        target="_blank"
                        rel="noopener noreferrer nofollow"
                        class="mt-1 inline-flex items-center gap-1 text-xs text-info hover:underline"
                    >
                        Source
                        <ExternalLink class="size-3" aria-hidden="true" />
                    </a>
                </template>
                <template #cell-status="{ row }">
                    <StatusBadge
                        :label="row.status"
                        :tone="correctionTone[row.status] ?? 'info'"
                        class="capitalize"
                    />
                    <span
                        v-if="row.decision_reason"
                        class="mt-1 block max-w-xs text-xs text-muted-foreground"
                        >{{ row.reviewer }}: {{ row.decision_reason }}</span
                    >
                </template>
                <template #cell-created_at="{ row }"
                    ><TimeStamp :value="row.created_at"
                /></template>
                <template #cell-actions="{ row }">
                    <div
                        v-if="row.status === 'submitted'"
                        class="flex flex-wrap justify-end gap-2 md:justify-start"
                    >
                        <Button size="sm" @click="openDecision(row, 'approved')"
                            >Approve</Button
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openDecision(row, 'rejected')"
                            >Reject</Button
                        >
                    </div>
                    <TimeStamp
                        v-else
                        :value="row.decided_at"
                        :relative="false"
                    />
                </template>
            </DataTable>

            <ListPagination :paginator="corrections" fixed />
        </template>
        <ActionDialog
            v-model:open="decisionOpen"
            :title="
                decisionForm.decision === 'approved'
                    ? 'Approve correction'
                    : 'Reject correction'
            "
            :description="
                decisionForm.decision === 'approved'
                    ? 'Records approval only. The record is not edited — ask an editor to create a content draft.'
                    : 'Record why the suggestion will not be used.'
            "
            :submit-label="
                decisionForm.decision === 'approved'
                    ? 'Record approval'
                    : 'Record rejection'
            "
            :processing="decisionForm.processing"
            @submit="submitDecision"
        >
            <div v-if="selected" class="rounded-lg bg-muted/50 p-3 text-sm">
                <p class="font-medium">
                    {{ selected.subject_label }} · {{ selected.field }}
                </p>
                <p class="mt-1 whitespace-pre-line text-muted-foreground">
                    {{ selected.proposed_text }}
                </p>
            </div>
            <FormField
                id="decision-reason"
                label="Decision reason"
                required
                :error="decisionForm.errors.reason"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="decisionForm.reason"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        required
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
