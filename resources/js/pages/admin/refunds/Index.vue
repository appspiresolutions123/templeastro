<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Receipt, SearchX } from '@lucide/vue';
import { computed } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import type {
    ApprovalLimit,
    RefundRow,
} from '@/components/admin/ops/refunds/types';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import {
    exportMethod as refundsExport,
    index as refundsIndex,
    show as refundShow,
} from '@/routes/admin/refunds';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Refunds', href: '/admin/refunds' }] },
});

type RefundFilters = {
    status: string;
    q: string;
    from: string;
    to: string;
    requester: string;
    min: string;
    max: string;
    over_limit: string;
    reconciled: string;
    sort: string;
};

const props = defineProps<{
    filters: RefundFilters;
    refunds: Paginated<RefundRow>;
    counts: Record<string, number>;
    canApprove: boolean;
    canExport: boolean;
    isSuperAdmin: boolean;
    approvalLimit: ApprovalLimit;
    requesterOptions: { value: string; label: string }[];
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
    hrefWith,
} = useQueryFilters(refundsIndex.url(), { ...props.filters });

const { date } = useFormat();

const reconciledOptions = [
    { value: 'yes', label: 'Payment reconciled' },
    { value: 'no', label: 'Payment not reconciled' },
];

const overLimitOptions = computed(() => [
    { value: '1', label: `Over ${props.approvalLimit.formatted}` },
]);

const tabDefs = [
    { key: 'requested', label: 'Awaiting approval' },
    { key: 'approved', label: 'Approved' },
    { key: 'processing', label: 'Processing' },
    { key: 'failed', label: 'Failed' },
    { key: 'succeeded', label: 'Succeeded' },
    { key: 'rejected', label: 'Rejected' },
    { key: 'all', label: 'All' },
];

const tabs = computed(() =>
    tabDefs.map((tab) => ({
        ...tab,
        href: hrefWith({
            status: tab.key === 'requested' ? null : tab.key,
        }),
        active: props.filters.status === tab.key,
        count:
            tab.key === 'all' || !props.counts[tab.key]
                ? null
                : props.counts[tab.key],
    })),
);

const activeChips = computed(() =>
    chips({
        q: { label: 'Reference' },
        requester: { label: 'Requester', options: props.requesterOptions },
        reconciled: { label: 'Payment', options: reconciledOptions },
        over_limit: { label: 'Amount', options: overLimitOptions.value },
        min: { label: 'Min', format: (v) => `₹${v}` },
        max: { label: 'Max', format: (v) => `₹${v}` },
        from: { label: 'From', format: date },
        to: { label: 'To', format: date },
    }),
);

/* "Clear all" keeps the status tab the viewer is on. */
const clearFilters = () =>
    apply({
        q: '',
        from: '',
        to: '',
        requester: '',
        min: '',
        max: '',
        over_limit: '',
        reconciled: '',
    });

const tone: Record<string, string> = {
    requested: 'info',
    approved: 'action',
    processing: 'action',
    succeeded: 'success',
    failed: 'danger',
    rejected: 'muted',
};

const columns = [
    { key: 'reference', label: 'Refund', sortable: 'reference' },
    {
        key: 'amount',
        label: 'Amount',
        class: 'text-right',
        sortable: 'amount',
    },
    { key: 'status', label: 'Status' },
    {
        key: 'people',
        label: 'Requester / approver',
        class: 'hidden xl:table-cell',
    },
    {
        key: 'reconciled',
        label: 'Payment',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'created_at', label: 'Requested', sortable: 'created' },
];

const rowHref = (row: RefundRow) => refundShow.url(row.id);
</script>

<template>
    <Head title="Refunds" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Refunds"
            :description="`Maker/checker queue: requesters never approve their own refunds. Approval limit ${approvalLimit.formatted} per refund; larger ones need a super admin.`"
        >
            <template v-if="canExport" #actions>
                <ExportDialog
                    :url="refundsExport.url()"
                    label="Export CSV"
                    :filters="props.filters"
                />
            </template>
        </AdminPageHeader>

        <FilterChips label="Refund status" :options="tabs" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="RF- or TA- reference"
            search-label="Search by refund or booking reference"
            :total="refunds.total"
            :noun="['refund', 'refunds']"
            :chips="activeChips"
            :advanced-open="
                !!(filters.from || filters.to || filters.min || filters.max)
            "
            label="Refund filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clearFilters"
        >
            <NativeSelect
                v-model="filters.requester"
                aria-label="Requester"
                :options="requesterOptions"
                placeholder="Any requester"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.over_limit"
                aria-label="Amount band"
                :options="overLimitOptions"
                placeholder="Any amount"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.reconciled"
                aria-label="Payment reconciliation"
                :options="reconciledOptions"
                placeholder="Any payment"
                @change="apply()"
            />
            <template #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Requested from (IST)
                    <Input
                        v-model="filters.from"
                        type="date"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Requested to (IST)
                    <Input
                        v-model="filters.to"
                        type="date"
                        :min="filters.from || undefined"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Min amount (₹)
                    <Input
                        v-model="filters.min"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        autocomplete="off"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Max amount (₹)
                    <Input
                        v-model="filters.max"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        autocomplete="off"
                        @change="apply()"
                    />
                </label>
            </template>
        </ListToolbar>

        <EmptyState
            v-if="!refunds.data.length && !processing && activeChips.length"
            :icon="SearchX"
            title="No refunds match these filters"
            description="Try another status or clear the filters."
        >
            <Button variant="outline" size="sm" @click="clearFilters"
                >Clear filters</Button
            >
        </EmptyState>
        <EmptyState
            v-else-if="!refunds.data.length && !processing"
            :icon="Receipt"
            :title="
                filters.status === 'requested'
                    ? 'No refunds awaiting approval'
                    : 'No refunds in this view'
            "
            description="Refunds are requested from a booking and appear here for a second person to approve."
        />

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="refunds.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Refunds"
                @sort="sortBy"
            >
                <template #cell-reference="{ row }">
                    <Link
                        :href="refundShow.url(row.id)"
                        class="font-mono text-sm font-semibold hover:text-gold hover:underline"
                        >{{ row.reference }}</Link
                    >
                    <span class="block text-xs text-muted-foreground">
                        {{ row.booking_reference ?? '—' }} ·
                        <span class="capitalize">{{
                            row.reason.replaceAll('_', ' ')
                        }}</span>
                    </span>
                </template>
                <template #cell-amount="{ row }"
                    ><span class="font-semibold tabular-nums">{{
                        row.amount
                    }}</span></template
                >
                <template #cell-status="{ row }">
                    <div class="flex flex-col items-end gap-1 md:items-start">
                        <StatusBadge
                            :label="row.status_label"
                            :tone="tone[row.status] ?? 'info'"
                        />
                        <span
                            v-if="row.over_limit && row.status === 'requested'"
                            class="text-xs text-warning"
                            >Needs super admin</span
                        >
                        <span
                            v-else-if="
                                row.status === 'requested' &&
                                row.requested_by_me
                            "
                            class="text-xs text-muted-foreground"
                            >You requested this</span
                        >
                        <span
                            v-else-if="
                                row.status === 'requested' &&
                                canApprove &&
                                (!row.over_limit || isSuperAdmin)
                            "
                            class="text-xs font-medium text-gold"
                            >Ready for your decision</span
                        >
                    </div>
                </template>
                <template #cell-people="{ row }">
                    <span class="text-sm">{{ row.requester ?? 'System' }}</span>
                    <span
                        v-if="row.approver"
                        class="block text-xs text-muted-foreground"
                        >Decided by {{ row.approver }}</span
                    >
                </template>
                <template #cell-reconciled="{ row }">
                    <span
                        class="text-sm"
                        :class="
                            row.payment_reconciled
                                ? 'text-success'
                                : 'text-muted-foreground'
                        "
                        >{{
                            row.payment_reconciled ? 'Reconciled' : 'Open'
                        }}</span
                    >
                </template>
                <template #cell-created_at="{ row }"
                    ><TimeStamp :value="row.created_at"
                /></template>
            </DataTable>

            <ListPagination :paginator="refunds" />
        </template>
    </div>
</template>
