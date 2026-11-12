<script setup lang="ts">
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PaymentSummary, RefundSummary } from '@/types/domain';
import { paymentTone, refundTone } from './helpers';

defineProps<{ payments: PaymentSummary[]; refunds: RefundSummary[] }>();

const { t } = useTrans();
const { dateTime } = useFormat();
</script>

<template>
    <div class="space-y-4 text-sm">
        <div>
            <h3
                class="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ t('Payments') }}
            </h3>
            <ul v-if="payments.length" class="space-y-2">
                <li
                    v-for="payment in payments"
                    :key="payment.id"
                    class="rounded-xl border border-border bg-background/50 p-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold tabular-nums">{{
                            payment.amount
                        }}</span>
                        <StatusBadge
                            :tone="paymentTone(payment.status)"
                            :label="t(payment.status_label)"
                        />
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        <template v-if="payment.captured_at">{{
                            t('Captured :time', {
                                time: dateTime(payment.captured_at),
                            })
                        }}</template>
                        <template v-else>{{
                            t('Started :time', {
                                time: dateTime(payment.created_at),
                            })
                        }}</template>
                        <template v-if="payment.method">
                            · {{ payment.method }}</template
                        >
                    </p>
                    <p
                        v-if="
                            payment.gateway_payment_id ||
                            payment.gateway_order_id
                        "
                        class="mt-0.5 font-mono text-xs break-all text-muted-foreground"
                    >
                        {{
                            payment.gateway_payment_id ??
                            payment.gateway_order_id
                        }}
                    </p>
                    <p
                        v-if="payment.failure_reason"
                        class="mt-1 text-xs text-vermilion"
                    >
                        {{ payment.failure_reason }}
                    </p>
                </li>
            </ul>
            <p v-else class="text-muted-foreground">
                {{ t('No payment has been taken.') }}
            </p>
        </div>
        <div v-if="refunds.length">
            <h3
                class="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ t('Refunds') }}
            </h3>
            <ul class="space-y-2">
                <li
                    v-for="refund in refunds"
                    :key="refund.id"
                    class="rounded-xl border border-border bg-background/50 p-3"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold tabular-nums">{{
                            refund.amount
                        }}</span>
                        <StatusBadge
                            :tone="refundTone(refund.status)"
                            :label="t(refund.status_label)"
                        />
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ refund.reference }} ·
                        {{
                            t('Requested :time', {
                                time: dateTime(refund.created_at),
                            })
                        }}
                    </p>
                    <p
                        v-if="refund.gateway_refund_id"
                        class="mt-0.5 font-mono text-xs text-muted-foreground"
                    >
                        {{ refund.gateway_refund_id }}
                    </p>
                    <p
                        v-if="
                            refund.status === 'processing' ||
                            refund.status === 'approved'
                        "
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{
                            t(
                                'Banks usually settle refunds within 5–7 working days after processing.',
                            )
                        }}
                    </p>
                    <p
                        v-if="refund.failure_reason"
                        class="mt-1 text-xs text-vermilion"
                    >
                        {{ refund.failure_reason }}
                    </p>
                </li>
            </ul>
        </div>
    </div>
</template>
