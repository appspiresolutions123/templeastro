<script setup lang="ts">
import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import { Check, RotateCcw, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import KeyValueList from '@/components/admin/ops/KeyValueList.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import type {
    ApprovalLimit,
    AuditEntry,
    RefundDetail,
} from '@/components/admin/ops/refunds/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { show as bookingShow } from '@/routes/admin/bookings';
import { show as paymentShow } from '@/routes/admin/payments';
import {
    approve,
    index as refundsIndex,
    reject,
    retry,
} from '@/routes/admin/refunds';
import type { PaymentSummary } from '@/types/domain';

const props = defineProps<{
    refund: RefundDetail;
    booking: {
        id: string;
        reference: string;
        status_label: string;
        tone: string;
        service: string | null;
        customer: string | null;
        scheduled_start: string | null;
        cancellation_reason: string | null;
        refundable_balance: string;
    } | null;
    payment: PaymentSummary | null;
    history: AuditEntry[];
    approvalLimit: ApprovalLimit;
    can: {
        approve: boolean;
        approveOverLimit: boolean;
        viewBooking: boolean;
        viewPayment: boolean;
    };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Refunds', href: refundsIndex.url() },
        { title: props.refund.reference, href: '' },
    ],
});

const { appointment } = useFormat();
const tone: Record<string, string> = {
    requested: 'info',
    approved: 'action',
    processing: 'action',
    succeeded: 'success',
    failed: 'danger',
    rejected: 'muted',
};

const approveOpen = ref(false);
const rejectOpen = ref(false);
const approveForm = useForm({ note: '' });
const rejectForm = useForm({ note: '' });

const submitApprove = () =>
    approveForm.post(approve.url(props.refund.id), {
        preserveScroll: true,
        onSuccess: () => (approveOpen.value = false),
    });
const submitReject = () =>
    rejectForm.post(reject.url(props.refund.id), {
        preserveScroll: true,
        onSuccess: () => (rejectOpen.value = false),
    });

const retrying = ref(false);
const runRetry = () =>
    router.post(
        retry.url(props.refund.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (retrying.value = true),
            onFinish: () => (retrying.value = false),
        },
    );

const canDecide = computed(
    () =>
        props.can.approve &&
        props.refund.status === 'requested' &&
        !props.refund.requested_by_me,
);

const blockedByLimit = computed(
    () => props.refund.over_limit && !props.can.approveOverLimit,
);

const snapshot = computed(() =>
    Object.entries(props.refund.policy_snapshot ?? {}).map(([key, value]) => ({
        key,
        label: key.replaceAll('_', ' '),
        value:
            typeof value === 'object' && value !== null
                ? JSON.stringify(value)
                : String(value ?? '—'),
    })),
);

const page = usePage();
const domainError = computed(
    () =>
        (page.props.errors as Record<string, string> | undefined)?.domain ?? '',
);

const actionLabel = (action: string) =>
    action.replace('refund.', '').replaceAll('_', ' ');
</script>

<template>
    <Head :title="`Refund ${refund.reference}`" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            :title="`Refund ${refund.reference}`"
            :description="`${refund.amount} · ${refund.reason.replaceAll('_', ' ')}${booking ? ` · booking ${booking.reference}` : ''}`"
        >
            <template #badge>
                <StatusBadge
                    :label="refund.status_label"
                    :tone="tone[refund.status] ?? 'info'"
                />
                <StatusBadge
                    v-if="refund.over_limit && refund.status === 'requested'"
                    label="Needs super admin"
                    tone="warning"
                    :dot="false"
                />
            </template>
            <template v-if="refund.attempts > 1" #meta>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ refund.attempts }} gateway attempts
                </p>
            </template>
            <template
                v-if="canDecide || (can.approve && refund.status === 'failed')"
                #actions
            >
                <template v-if="canDecide">
                    <Button
                        :disabled="blockedByLimit"
                        :title="
                            blockedByLimit
                                ? `Above the ${approvalLimit.formatted} delegated limit`
                                : undefined
                        "
                        @click="approveOpen = true"
                        ><Check class="size-4" aria-hidden="true" />
                        Approve</Button
                    >
                    <Button variant="outline" @click="rejectOpen = true"
                        ><X class="size-4" aria-hidden="true" /> Reject</Button
                    >
                </template>
                <Button
                    v-if="can.approve && refund.status === 'failed'"
                    :disabled="retrying"
                    @click="runRetry"
                >
                    <Spinner v-if="retrying" />
                    <RotateCcw v-else class="size-4" aria-hidden="true" />
                    Retry with same key
                </Button>
            </template>
        </AdminPageHeader>

        <InfoCallout
            v-if="refund.status === 'requested' && refund.requested_by_me"
            tone="warning"
            title="Separation of duties"
        >
            You requested this refund, so another finance approver must decide
            it.
        </InfoCallout>
        <InfoCallout
            v-else-if="refund.status === 'requested' && refund.over_limit"
            :tone="blockedByLimit ? 'warning' : 'info'"
            title="Above the delegated approval limit"
        >
            Refunds over {{ approvalLimit.formatted }} need a super admin{{
                blockedByLimit ? '; you can still reject it with a note.' : '.'
            }}
        </InfoCallout>
        <InfoCallout
            v-if="refund.status === 'failed'"
            tone="danger"
            title="Gateway refund failed"
        >
            {{ refund.failure_reason ?? 'The gateway declined the refund.' }} It
            stays open and assigned; a retry reuses the original idempotency key
            so no duplicate refund is created.
        </InfoCallout>

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-6 xl:col-span-2">
                <Panel id="refund" title="Refund">
                    <KeyValueList
                        :columns="2"
                        :items="[
                            {
                                key: 'amount',
                                label: 'Amount',
                                value: refund.amount,
                            },
                            {
                                key: 'reason',
                                label: 'Reason',
                                value: refund.reason.replaceAll('_', ' '),
                            },
                            {
                                key: 'detail',
                                label: 'Detail',
                                value: refund.reason_detail,
                            },
                            {
                                key: 'requester',
                                label: 'Requested by',
                                value: refund.requester ?? 'System',
                            },
                            {
                                key: 'created',
                                label: 'Requested at',
                                value: refund.created_at,
                            },
                            {
                                key: 'approver',
                                label: 'Decided by',
                                value: refund.approver,
                            },
                            {
                                key: 'approved',
                                label: 'Approved at',
                                value: refund.approved_at,
                            },
                            {
                                key: 'note',
                                label: 'Decision note',
                                value: refund.decision_note,
                            },
                            {
                                key: 'gateway',
                                label: 'Gateway reference',
                                value: refund.gateway_refund_id,
                            },
                            {
                                key: 'processed',
                                label: 'Processed at',
                                value: refund.processed_at,
                            },
                        ]"
                    >
                        <template #value-created="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                        <template #value-approved="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                        <template #value-processed="{ item }"
                            ><TimeStamp :value="item.value as string | null"
                        /></template>
                        <template #value-gateway="{ item }"
                            ><span class="font-mono text-xs">{{
                                item.value ?? '—'
                            }}</span></template
                        >
                    </KeyValueList>
                </Panel>

                <Panel
                    id="policy"
                    title="Policy snapshot"
                    description="The cancellation terms captured when this refund was requested."
                >
                    <KeyValueList
                        v-if="snapshot.length"
                        :columns="3"
                        :items="snapshot"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        No policy snapshot — operator-initiated refund (for
                        example provider cancellation) outside the user
                        cancellation tiers.
                    </p>
                </Panel>

                <Panel id="history" title="Decision history" flush>
                    <ol v-if="history.length" class="divide-y divide-border">
                        <li
                            v-for="entry in history"
                            :key="entry.id"
                            class="flex flex-wrap items-baseline justify-between gap-2 px-5 py-3 text-sm"
                        >
                            <div>
                                <span class="font-medium capitalize">{{
                                    actionLabel(entry.action)
                                }}</span>
                                <span class="text-muted-foreground">
                                    · {{ entry.actor }}</span
                                >
                                <p
                                    v-if="entry.reason"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ entry.reason }}
                                </p>
                            </div>
                            <TimeStamp
                                :value="entry.created_at"
                                :relative="false"
                                class="text-xs text-muted-foreground"
                            />
                        </li>
                    </ol>
                    <p v-else class="px-5 py-6 text-sm text-muted-foreground">
                        No recorded actions yet.
                    </p>
                </Panel>
            </div>

            <aside
                class="flex flex-col gap-6 xl:sticky xl:top-20 xl:self-start"
                aria-label="Booking and payment"
            >
                <Panel id="booking" title="Booking">
                    <div v-if="booking" class="flex flex-col gap-2 text-sm">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <Link
                                v-if="can.viewBooking"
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
                        <p
                            v-if="booking.scheduled_start"
                            class="text-muted-foreground"
                        >
                            {{ appointment(booking.scheduled_start) }}
                        </p>
                        <p
                            v-if="booking.cancellation_reason"
                            class="text-muted-foreground"
                        >
                            Cancellation: {{ booking.cancellation_reason }}
                        </p>
                        <p class="rounded-lg bg-muted/50 px-3 py-2">
                            Remaining refundable balance:
                            <span class="font-semibold">{{
                                booking.refundable_balance
                            }}</span>
                        </p>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        No booking linked.
                    </p>
                </Panel>

                <Panel id="payment" title="Captured payment">
                    <div v-if="payment" class="flex flex-col gap-2 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">{{
                                payment.amount
                            }}</span>
                            <StatusBadge
                                :label="payment.status_label"
                                :tone="
                                    payment.status === 'captured'
                                        ? 'success'
                                        : 'info'
                                "
                            />
                        </div>
                        <p
                            class="font-mono text-xs break-all text-muted-foreground"
                        >
                            {{
                                payment.gateway_payment_id ??
                                payment.gateway_order_id
                            }}
                        </p>
                        <Link
                            v-if="can.viewPayment"
                            :href="paymentShow.url(payment.id)"
                            class="text-sm text-primary hover:underline"
                            >Open in ledger</Link
                        >
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        No payment linked.
                    </p>
                </Panel>

                <p class="px-1 text-xs text-muted-foreground">
                    Settlement timing depends on the bank and gateway; do not
                    promise a date without gateway evidence.
                </p>
            </aside>
        </div>
        <ActionDialog
            v-model:open="approveOpen"
            title="Approve refund"
            :description="`Send ${refund.amount} back to the original payment method. This calls the gateway immediately.`"
            submit-label="Approve and send"
            :processing="approveForm.processing"
            @submit="submitApprove"
        >
            <p v-if="domainError" class="text-sm text-vermilion" role="alert">
                {{ domainError }}
            </p>
            <FormField
                id="approve-note"
                label="Note (optional)"
                :error="approveForm.errors.note"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="approveForm.note"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>

        <ActionDialog
            v-model:open="rejectOpen"
            title="Reject refund"
            description="The requester and booking timeline keep this decision. Explain why so support can respond."
            submit-label="Reject refund"
            destructive
            :processing="rejectForm.processing"
            @submit="submitReject"
        >
            <FormField
                id="reject-note"
                label="Reason"
                required
                :error="rejectForm.errors.note"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="rejectForm.note"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        required
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
