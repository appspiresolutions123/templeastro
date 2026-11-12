<script setup lang="ts">
/*
 * Request a (partial) refund. Finance approves separately; the requester can never approve it.
 */
import { useForm } from '@inertiajs/vue3';
import { requestRefund } from '@/actions/App/Http/Controllers/Admin/Operations/BookingActionController';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import type { BookingDetail } from '@/components/admin/ops/bookings/types';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Input } from '@/components/ui/input';
import type { Option } from '@/types/admin';

const props = defineProps<{ booking: BookingDetail; reasons: Option[] }>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    amount: String(props.booking.refundable_balance_minor / 100),
    reason: '',
    detail: '',
});

const submit = () => {
    form.transform((data) => ({
        ...data,
        version: props.booking.version,
    })).post(requestRefund.url(props.booking.id), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
};
</script>

<template>
    <ActionDialog
        v-model:open="open"
        title="Request a refund"
        :description="`Refundable balance for ${booking.reference}: ${booking.refundable_balance}. A finance approver must approve the request.`"
        submit-label="Request refund"
        :processing="form.processing"
        @submit="submit"
    >
        <InfoCallout tone="info"
            >Partial refunds are allowed. Requested, approved and processing
            refunds already count against the balance.</InfoCallout
        >
        <FormField
            id="refund-amount"
            label="Amount (₹)"
            :error="form.errors.amount"
            required
            :hint="`Up to ${booking.refundable_balance}.`"
        >
            <template #default="{ id, describedBy, invalid }">
                <Input
                    :id="id"
                    v-model="form.amount"
                    type="number"
                    min="1"
                    step="0.01"
                    :max="booking.refundable_balance_minor / 100"
                    inputmode="decimal"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="refund-reason"
            label="Reason"
            :error="form.errors.reason"
            required
        >
            <template #default="{ id, describedBy, invalid }">
                <NativeSelect
                    :id="id"
                    v-model="form.reason"
                    :options="reasons"
                    placeholder="Choose a reason"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
        <FormField
            id="refund-detail"
            label="Detail for finance"
            :error="form.errors.detail"
            required
        >
            <template #default="{ id, describedBy, invalid }">
                <TextArea
                    :id="id"
                    v-model="form.detail"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>
</template>
