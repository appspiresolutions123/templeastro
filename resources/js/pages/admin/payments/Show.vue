<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { BadgeCheck, CheckCircle2, RefreshCw, XCircle } from '@lucide/vue';
import { ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import KeyValueList from '@/components/admin/ops/KeyValueList.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import type {
    PaymentDetail,
    PaymentEventRow,
    PaymentRefundRow,
} from '@/components/admin/ops/payments/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { show as bookingShow } from '@/routes/admin/bookings';
import {
    index as paymentsIndex,
    markReconciled,
    reconcile,
} from '@/routes/admin/payments';
import { show as refundShow } from '@/routes/admin/refunds';

const props = defineProps<{
    payment: PaymentDetail;
    booking: {
        id: string;
        reference: string;
        status: string;
        status_label: string;
        tone: string;
        service: string | null;
        customer: string | null;
        refundable_balance: string;
    } | null;
    quote: {
        id: number;
        version: number;
        status: string;
        total: string;
    } | null;
    hold: {
        status: string;
        expires_at: string | null;
        slot_starts_at: string | null;
    } | null;
    events: PaymentEventRow[];
    refunds: PaymentRefundRow[];
    canViewBookings: boolean;
    canReconcile: boolean;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Payments', href: paymentsIndex.url() },
        { title: props.booking?.reference ?? props.payment.id, href: '' },
    ],
});

const { appointment } = useFormat();
const tone: Record<string, string> = {
    captured: 'success',
    pending: 'action',
    created: 'info',
    failed: 'danger',
    expired: 'muted',
};
const refundTone: Record<string, string> = {
    requested: 'info',
    approved: 'action',
    processing: 'action',
    succeeded: 'success',
    failed: 'danger',
    rejected: 'muted',
};

const reconciling = ref(false);
const runReconcile = () => {
    router.post(
        reconcile.url(props.payment.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (reconciling.value = true),
            onFinish: () => (reconciling.value = false),
        },
    );
};

const settleOpen = ref(false);
const settleForm = useForm({ settlement_reference: '', note: '' });
const submitSettle = () =>
    settleForm.post(markReconciled.url(props.payment.id), {
        preserveScroll: true,
        onSuccess: () => {
            settleOpen.value = false;
            settleForm.reset();
        },
    });
</script>

<template>
    <Head :title="`Payment ${booking?.reference ?? ''}`" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            :title="`Payment ${payment.amount}`"
            :description="`${booking ? `Booking ${booking.reference} · ` : ''}${payment.gateway} order ${payment.gateway_order_id ?? 'not created yet'}`"
        >
            <template #badge>
                <StatusBadge
                    :label="payment.status_label"
                    :tone="tone[payment.status] ?? 'info'"
                />
                <StatusBadge
                    v-if="payment.reconciled"
                    label="Reconciled"
                    tone="success"
                    :dot="false"
                />
            </template>
            <template #meta>
                <p
                    v-if="payment.last_checked_at"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    Gateway last checked
                    <TimeStamp
                        :value="payment.last_checked_at"
                        :relative="false"
                    />
                </p>
            </template>
            <template #actions>
                <Button
                    v-if="!payment.is_final"
                    :disabled="reconciling"
                    @click="runReconcile"
                >
                    <Spinner v-if="reconciling" />
                    <RefreshCw v-else class="size-4" aria-hidden="true" />
                    Reconcile now
                </Button>
                <Button
                    v-if="
                        canReconcile &&
                        payment.status === 'captured' &&
                        !payment.reconciled
                    "
                    variant="outline"
                    @click="settleOpen = true"
                >
                    <BadgeCheck class="size-4" aria-hidden="true" />
                    Mark reconciled
                </Button>
            </template>
        </AdminPageHeader>

        <ActionDialog
            v-model:open="settleOpen"
            title="Mark payment reconciled"
            description="Record the gateway settlement this captured payment was paid out in. The amount stays read-only and the action is audited."
            submit-label="Mark reconciled"
            :processing="settleForm.processing"
            @submit="submitSettle"
        >
            <FormField
                id="settlement-reference"
                label="Settlement / UTR reference"
                required
                :error="settleForm.errors.settlement_reference"
            >
                <template #default="{ id, describedBy, invalid }">
                    <Input
                        :id="id"
                        v-model="settleForm.settlement_reference"
                        autocomplete="off"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
            <FormField
                id="settlement-note"
                label="Note"
                :error="settleForm.errors.note"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="settleForm.note"
                        :rows="2"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>

        <InfoCallout
            v-if="payment.exception"
            tone="danger"
            title="Finance attention needed"
        >
            {{ payment.exception }}
        </InfoCallout>

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-6 xl:col-span-2">
                <Panel id="summary" title="Attempt">
                    <KeyValueList
                        :columns="2"
                        :items="[
                            {
                                key: 'amount',
                                label: 'Amount (read-only)',
                                value: `${payment.amount} ${payment.currency}`,
                            },
                            {
                                key: 'method',
                                label: 'Method',
                                value: payment.method,
                            },
                            {
                                key: 'payment_id',
                                label: 'Gateway payment id',
                                value: payment.gateway_payment_id,
                            },
                            {
                                key: 'order',
                                label: 'Gateway order id',
                                value: payment.gateway_order_id,
                            },
                            {
                                key: 'idem',
                                label: 'Idempotency key',
                                value: payment.idempotency_key,
                            },
                            {
                                key: 'created',
                                label: 'Created',
                                value: payment.created_at,
                            },
                            {
                                key: 'captured',
                                label: 'Captured',
                                value: payment.captured_at,
                            },
                            {
                                key: 'expires',
                                label: 'Hold / attempt expiry',
                                value: payment.expires_at,
                            },
                            {
                                key: 'failure',
                                label: 'Failure reason',
                                value: payment.failure_reason,
                            },
                        ]"
                    >
                        <template #value-created="{ item }"
                            ><TimeStamp :value="item.value as string"
                        /></template>
                        <template #value-captured="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                        <template #value-expires="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                        <template #value-idem="{ item }"
                            ><span class="font-mono text-xs break-all">{{
                                item.value
                            }}</span></template
                        >
                        <template #value-order="{ item }"
                            ><span class="font-mono text-xs break-all">{{
                                item.value ?? '—'
                            }}</span></template
                        >
                    </KeyValueList>
                </Panel>

                <Panel
                    id="events"
                    title="Gateway events"
                    description="Signed events received for this order. Only non-sensitive payload fields are shown."
                    flush
                >
                    <ol v-if="events.length" class="divide-y divide-border">
                        <li
                            v-for="event in events"
                            :key="event.id"
                            class="flex flex-col gap-2 px-5 py-4"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-semibold">{{
                                    event.type
                                }}</span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
                                    :class="
                                        event.signature_valid
                                            ? 'bg-success/12 text-success ring-success/30'
                                            : 'bg-vermilion/12 text-vermilion ring-vermilion/35'
                                    "
                                >
                                    <CheckCircle2
                                        v-if="event.signature_valid"
                                        class="size-3"
                                        aria-hidden="true"
                                    />
                                    <XCircle
                                        v-else
                                        class="size-3"
                                        aria-hidden="true"
                                    />
                                    {{
                                        event.signature_valid
                                            ? 'Signature valid'
                                            : 'Invalid signature'
                                    }}
                                </span>
                                <StatusBadge
                                    v-if="event.outcome"
                                    :label="`Outcome: ${event.outcome.replaceAll('_', ' ')}`"
                                    tone="muted"
                                    :dot="false"
                                />
                            </div>
                            <p
                                class="font-mono text-xs break-all text-muted-foreground"
                            >
                                {{ event.event_id }}
                            </p>
                            <dl
                                v-if="Object.keys(event.payload).length"
                                class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-xs"
                            >
                                <template
                                    v-for="(value, key) in event.payload"
                                    :key="key"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ key }}
                                    </dt>
                                    <dd class="font-mono break-all">
                                        {{ value }}
                                    </dd>
                                </template>
                            </dl>
                            <p class="text-xs text-muted-foreground">
                                Received
                                <TimeStamp
                                    :value="event.created_at"
                                    :relative="false"
                                />
                                · processed
                                <TimeStamp
                                    :value="event.processed_at"
                                    :relative="false"
                                />
                            </p>
                        </li>
                    </ol>
                    <p
                        v-else
                        class="px-5 py-8 text-center text-sm text-muted-foreground"
                    >
                        No gateway events yet. Use “Reconcile now” to query the
                        gateway instead of trusting a browser return.
                    </p>
                </Panel>

                <Panel id="refunds" title="Refunds against this payment" flush>
                    <ul v-if="refunds.length" class="divide-y divide-border">
                        <li
                            v-for="refund in refunds"
                            :key="refund.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-3"
                        >
                            <div>
                                <Link
                                    :href="refundShow.url(refund.id)"
                                    class="font-mono text-sm font-semibold hover:text-gold hover:underline"
                                    >{{ refund.reference }}</Link
                                >
                                <p class="text-xs text-muted-foreground">
                                    {{ refund.reason.replaceAll('_', ' ') }} ·
                                    requested by
                                    {{ refund.requester ?? 'system' }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-semibold tabular-nums">{{
                                    refund.amount
                                }}</span>
                                <StatusBadge
                                    :label="refund.status_label"
                                    :tone="refundTone[refund.status] ?? 'info'"
                                />
                            </div>
                        </li>
                    </ul>
                    <p
                        v-else
                        class="px-5 py-8 text-center text-sm text-muted-foreground"
                    >
                        No refunds have been requested against this payment.
                    </p>
                </Panel>
            </div>

            <aside
                class="flex flex-col gap-6 xl:sticky xl:top-20 xl:self-start"
                aria-label="Booking and settlement"
            >
                <Panel
                    v-if="payment.status === 'captured'"
                    id="settlement"
                    title="Settlement"
                >
                    <div v-if="payment.reconciled" class="grid gap-1 text-sm">
                        <p class="font-mono font-semibold">
                            {{ payment.settlement_reference }}
                        </p>
                        <p class="text-muted-foreground">
                            Reconciled by
                            {{ payment.reconciled_by ?? 'finance' }}
                            <TimeStamp
                                :value="payment.reconciled_at"
                                :relative="false"
                            />
                        </p>
                        <p
                            v-if="payment.reconciliation_note"
                            class="text-muted-foreground"
                        >
                            {{ payment.reconciliation_note }}
                        </p>
                    </div>
                    <p v-else class="text-sm text-warning">
                        Awaiting settlement match.
                    </p>
                </Panel>
                <Panel id="booking" title="Booking">
                    <div v-if="booking" class="flex flex-col gap-3 text-sm">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <Link
                                v-if="canViewBookings"
                                :href="bookingShow.url(booking.id)"
                                class="font-mono font-semibold hover:text-gold hover:underline"
                                >{{ booking.reference }}</Link
                            >
                            <span v-else class="font-mono font-semibold">{{
                                booking.reference
                            }}</span>
                            <StatusBadge
                                :label="booking.status_label"
                                :tone="booking.tone"
                            />
                        </div>
                        <p>{{ booking.service }}</p>
                        <p class="text-muted-foreground">
                            {{ booking.customer }}
                        </p>
                        <p class="text-muted-foreground">
                            Refundable balance:
                            <span class="font-semibold text-foreground">{{
                                booking.refundable_balance
                            }}</span>
                        </p>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        No booking linked.
                    </p>
                </Panel>

                <Panel id="quote" title="Accepted quote & hold">
                    <KeyValueList
                        :items="[
                            {
                                key: 'quote',
                                label: 'Quote',
                                value: quote
                                    ? `v${quote.version} · ${quote.status} · ${quote.total}`
                                    : null,
                            },
                            {
                                key: 'hold',
                                label: 'Capacity hold',
                                value: hold
                                    ? hold.status
                                    : 'No slot hold (manual time)',
                            },
                            {
                                key: 'slot',
                                label: 'Slot start',
                                value: hold?.slot_starts_at
                                    ? appointment(hold.slot_starts_at)
                                    : null,
                            },
                            {
                                key: 'hold_exp',
                                label: 'Hold expiry',
                                value: hold?.expires_at ?? null,
                            },
                        ]"
                    >
                        <template #value-hold_exp="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                    </KeyValueList>
                </Panel>
            </aside>
        </div>
    </div>
</template>
