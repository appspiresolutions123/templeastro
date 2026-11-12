<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, CreditCard, SearchX } from '@lucide/vue';
import { computed } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import type {
    PaymentRow,
    PaymentTotals,
} from '@/components/admin/ops/payments/types';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import { show as bookingShow } from '@/routes/admin/bookings';
import {
    exportMethod as paymentsExport,
    index as paymentsIndex,
    show as paymentShow,
} from '@/routes/admin/payments';
import type { Option } from '@/types/admin';
import type { Paginated } from '@/types/domain';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Payments', href: '/admin/payments' }] },
});

type PaymentFilters = {
    tab: 'ledger' | 'exceptions';
    status: string;
    gateway: string;
    from: string;
    to: string;
    reconciled: string;
    q: string;
    sort: string;
};

const props = defineProps<{
    filters: PaymentFilters;
    payments: Paginated<PaymentRow>;
    totals: PaymentTotals;
    exceptionCount: number;
    unreconciledCount: number;
    statusOptions: Option[];
    gatewayOptions: Option[];
    canViewBookings: boolean;
    canReconcile: boolean;
}>();

const { date } = useFormat();

const reconciledOptions: Option[] = [
    { value: 'yes', label: 'Reconciled' },
    { value: 'no', label: 'Captured, not reconciled' },
];

const exportFilters = computed(() => ({
    status: props.filters.status,
    gateway: props.filters.gateway,
    from: props.filters.from,
    to: props.filters.to,
    reconciled: props.filters.reconciled,
    q: props.filters.q,
}));

const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
} = useQueryFilters(paymentsIndex.url(), { ...props.filters });

const isExceptions = computed(() => props.filters.tab === 'exceptions');

const views = computed(() => [
    {
        key: 'ledger',
        label: 'Ledger',
        href: paymentsIndex.url(),
        active:
            !isExceptions.value &&
            !props.filters.reconciled &&
            !props.filters.status,
    },
    {
        key: 'exceptions',
        label: 'Exceptions',
        href: paymentsIndex.url({ query: { tab: 'exceptions' } }),
        active: isExceptions.value,
        count: props.exceptionCount,
    },
    {
        key: 'unreconciled',
        label: 'Unreconciled',
        href: paymentsIndex.url({ query: { reconciled: 'no' } }),
        active: !isExceptions.value && props.filters.reconciled === 'no',
        count: props.unreconciledCount,
    },
    {
        key: 'failed',
        label: 'Failed',
        href: paymentsIndex.url({ query: { status: 'failed' } }),
        active: !isExceptions.value && props.filters.status === 'failed',
    },
]);

const activeChips = computed(() =>
    chips({
        q: { label: 'Search' },
        status: { label: 'Status', options: props.statusOptions },
        gateway: { label: 'Gateway', options: props.gatewayOptions },
        reconciled: { label: 'Reconciliation', options: reconciledOptions },
        from: { label: 'From', format: date },
        to: { label: 'To', format: date },
    }),
);

const hasFilters = computed(() => activeChips.value.length > 0);

const tone: Record<string, string> = {
    captured: 'success',
    pending: 'action',
    created: 'info',
    failed: 'danger',
    expired: 'muted',
};

const columns = [
    { key: 'booking', label: 'Booking' },
    {
        key: 'amount',
        label: 'Amount',
        class: 'text-right',
        sortable: 'amount',
    },
    { key: 'status', label: 'Status', sortable: 'status' },
    {
        key: 'gateway',
        label: 'Gateway / order',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'reconciled', label: 'Settlement' },
    { key: 'created_at', label: 'Created', sortable: 'created' },
];

const rowHref = (row: PaymentRow) => paymentShow.url(row.id);
</script>

<template>
    <Head title="Payments" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Payments"
            description="Gateway attempts against bookings. Amounts are read-only; corrections go through controlled refunds."
        >
            <template #actions>
                <ExportDialog
                    :url="paymentsExport.url()"
                    label="Export CSV"
                    :filters="exportFilters"
                />
            </template>
        </AdminPageHeader>

        <dl
            class="grid grid-cols-3 divide-x divide-border rounded-2xl border border-border bg-card"
            aria-label="Totals for the current filters"
        >
            <div class="px-4 py-3 sm:px-5">
                <dt class="text-xs text-muted-foreground">Captured</dt>
                <dd class="mt-0.5 text-lg font-bold tabular-nums sm:text-xl">
                    {{ totals.captured }}
                </dd>
            </div>
            <div class="px-4 py-3 sm:px-5">
                <dt class="text-xs text-muted-foreground">Refunded</dt>
                <dd
                    class="mt-0.5 text-lg font-bold text-gold tabular-nums sm:text-xl"
                >
                    {{ totals.refunded }}
                </dd>
            </div>
            <div class="px-4 py-3 sm:px-5">
                <dt class="text-xs text-muted-foreground">Net</dt>
                <dd
                    class="mt-0.5 text-lg font-bold text-success tabular-nums sm:text-xl"
                >
                    {{ totals.net }}
                </dd>
            </div>
        </dl>

        <FilterChips label="Ledger views" :options="views" />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Booking ref, order or payment id"
            search-label="Search by booking reference, gateway order id or payment id"
            :total="payments.total"
            :noun="['attempt', 'attempts']"
            :chips="isExceptions ? [] : activeChips"
            :searchable="!isExceptions"
            :advanced-open="!!(filters.from || filters.to)"
            label="Payment filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <template v-if="!isExceptions">
                <NativeSelect
                    v-model="filters.status"
                    aria-label="Status"
                    :options="statusOptions"
                    placeholder="Any status"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.reconciled"
                    aria-label="Reconciliation"
                    :options="reconciledOptions"
                    placeholder="Any settlement"
                    @change="apply()"
                />
                <NativeSelect
                    v-model="filters.gateway"
                    aria-label="Gateway"
                    :options="gatewayOptions"
                    placeholder="Any gateway"
                    @change="apply()"
                />
            </template>
            <template v-if="!isExceptions" #advanced>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Created from (IST)
                    <Input
                        v-model="filters.from"
                        type="date"
                        @change="apply()"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Created to (IST)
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
            v-if="!payments.data.length && !processing && isExceptions"
            :icon="CreditCard"
            title="No payment exceptions"
            description="Stale pending attempts, captures without a confirmed booking and duplicate captures appear here."
        />
        <EmptyState
            v-else-if="!payments.data.length && !processing && hasFilters"
            :icon="SearchX"
            title="No payments match these filters"
            description="Try another view or clear the filters."
        >
            <Button variant="outline" size="sm" @click="clear()"
                >Clear filters</Button
            >
        </EmptyState>
        <EmptyState
            v-else-if="!payments.data.length && !processing"
            :icon="CreditCard"
            title="No payment attempts yet"
            description="Attempts appear here as soon as a devotee starts paying an offer."
        />

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="payments.data"
                row-key="id"
                :sort="filters.sort"
                :loading="processing"
                :row-href="rowHref"
                caption="Payment attempts"
                @sort="sortBy"
            >
                <template #cell-booking="{ row }">
                    <Link
                        v-if="canViewBookings && row.booking_reference"
                        :href="bookingShow.url(row.booking_id)"
                        class="font-mono text-sm font-semibold hover:text-gold hover:underline"
                    >
                        {{ row.booking_reference }}
                    </Link>
                    <Link
                        v-else
                        :href="paymentShow.url(row.id)"
                        class="font-mono text-sm font-semibold hover:underline"
                        >{{ row.booking_reference ?? `#${row.id}` }}</Link
                    >
                    <span class="block text-xs text-muted-foreground">{{
                        [row.customer, row.booking_status]
                            .filter(Boolean)
                            .join(' · ')
                    }}</span>
                    <span
                        v-if="row.exception"
                        class="mt-1 flex items-start gap-1.5 text-xs text-vermilion"
                    >
                        <AlertTriangle
                            class="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        {{ row.exception }}
                    </span>
                </template>
                <template #cell-amount="{ row }">
                    <span class="font-semibold tabular-nums">{{
                        row.amount
                    }}</span>
                    <span
                        v-if="row.refunds_count"
                        class="block text-xs text-muted-foreground"
                        >{{ row.refunds_count }}
                        {{
                            row.refunds_count === 1 ? 'refund' : 'refunds'
                        }}</span
                    >
                </template>
                <template #cell-status="{ row }"
                    ><StatusBadge
                        :label="row.status_label"
                        :tone="tone[row.status] ?? 'info'"
                /></template>
                <template #cell-gateway="{ row }">
                    <span class="text-sm capitalize">{{ row.gateway }}</span>
                    <span
                        class="block max-w-56 truncate font-mono text-xs text-muted-foreground"
                        :title="row.gateway_order_id ?? undefined"
                        >{{ row.gateway_order_id ?? 'No order yet' }}</span
                    >
                </template>
                <template #cell-reconciled="{ row }">
                    <span v-if="row.reconciled" class="text-sm text-success"
                        >Reconciled</span
                    >
                    <span
                        v-else-if="row.status === 'captured'"
                        class="text-sm text-warning"
                        >Awaiting settlement</span
                    >
                    <span v-else class="text-muted-foreground">—</span>
                </template>
                <template #cell-created_at="{ row }"
                    ><TimeStamp :value="row.created_at"
                /></template>
            </DataTable>

            <ListPagination :paginator="payments" />
        </template>
    </div>
</template>
