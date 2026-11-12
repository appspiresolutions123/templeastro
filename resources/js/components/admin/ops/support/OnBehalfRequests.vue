<script setup lang="ts">
/*
 * Record a devotee's cancellation or reschedule request on their behalf (support), and let
 * operators complete a recorded cancellation under the accepted policy. Refunds created here
 * still need a separate finance approver.
 */
import { useForm } from '@inertiajs/vue3';
import { CalendarClock, CircleX, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import type { OnBehalfState } from '@/components/admin/ops/support/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import {
    cancellationRequest,
    rescheduleRequest,
} from '@/routes/admin/bookings';
import { processCancellation } from '@/routes/admin/support';

const props = defineProps<{ state: OnBehalfState; caseId: string }>();

type Kind = 'cancellation' | 'reschedule';

const requestOpen = ref(false);
const kind = ref<Kind>('cancellation');
const requestForm = useForm({
    reason: '',
    preferred_times: '',
    case_id: props.caseId,
    version: props.state.version,
});

const openRequest = (next: Kind) => {
    kind.value = next;
    requestForm.reset();
    requestForm.clearErrors();
    requestForm.case_id = props.caseId;
    requestForm.version = props.state.version;
    requestOpen.value = true;
};

const requestTitle = computed(() =>
    kind.value === 'cancellation'
        ? `Record cancellation request for ${props.state.reference}`
        : `Record reschedule request for ${props.state.reference}`,
);

const submitRequest = () => {
    const url =
        kind.value === 'cancellation'
            ? cancellationRequest.url(props.state.booking_id)
            : rescheduleRequest.url(props.state.booking_id);

    requestForm.post(url, {
        preserveScroll: true,
        onSuccess: () => (requestOpen.value = false),
    });
};

const processOpen = ref(false);
const processForm = useForm({ reason: '', version: props.state.version });

const openProcess = () => {
    processForm.reset();
    processForm.clearErrors();
    processForm.version = props.state.version;
    processOpen.value = true;
};

const submitProcess = () =>
    processForm.post(processCancellation.url(props.caseId), {
        preserveScroll: true,
        onSuccess: () => (processOpen.value = false),
    });
</script>

<template>
    <Panel
        id="on-behalf"
        title="Requests for this booking"
        description="Record what the devotee asked for. Operators confirm the outcome; finance approves any refund."
    >
        <div class="flex flex-col gap-3">
            <p class="text-sm">
                Booking status:
                <span class="font-medium">{{ state.status_label }}</span>
            </p>

            <div v-if="state.can_request" class="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    class="min-h-11 sm:min-h-9"
                    :disabled="!state.can_request_cancellation"
                    @click="openRequest('cancellation')"
                >
                    <CircleX class="size-4" aria-hidden="true" />
                    Record cancellation request
                </Button>
                <Button
                    variant="outline"
                    class="min-h-11 sm:min-h-9"
                    :disabled="!state.can_request_reschedule"
                    @click="openRequest('reschedule')"
                >
                    <CalendarClock class="size-4" aria-hidden="true" />
                    Record reschedule request
                </Button>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                This booking is closed, so no new requests can be recorded.
            </p>

            <template v-if="state.can_process">
                <InfoCallout
                    :tone="state.estimate?.eligible ? 'info' : 'warning'"
                    title="Cancellation requested"
                >
                    <template v-if="state.estimate?.eligible">
                        Estimated refund under the accepted policy:
                        <strong>{{ state.estimate.refund }}</strong>
                        ({{ state.estimate.percent }}%).
                    </template>
                    {{ state.estimate?.reason }}
                </InfoCallout>
                <Button
                    class="min-h-11 self-start sm:min-h-9"
                    :disabled="!state.estimate?.eligible"
                    @click="openProcess"
                >
                    <ShieldCheck class="size-4" aria-hidden="true" />
                    Process cancellation
                </Button>
            </template>
        </div>

        <ActionDialog
            v-model:open="requestOpen"
            :title="requestTitle"
            description="Adds a message to this case and a public update on the booking timeline."
            submit-label="Record request"
            :processing="requestForm.processing"
            @submit="submitRequest"
        >
            <FormField
                id="on-behalf-reason"
                label="What the devotee asked for"
                required
                :error="requestForm.errors.reason"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="requestForm.reason"
                        :rows="3"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
            <FormField
                v-if="kind === 'reschedule'"
                id="on-behalf-times"
                label="Preferred new times"
                :error="requestForm.errors.preferred_times"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="requestForm.preferred_times"
                        :rows="2"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>

        <ActionDialog
            v-model:open="processOpen"
            :title="`Cancel ${state.reference}`"
            description="Cancels the booking under the accepted policy, releases capacity and opens a refund request for finance approval."
            submit-label="Cancel booking"
            destructive
            :processing="processForm.processing"
            @submit="submitProcess"
        >
            <FormField
                id="process-reason"
                label="Cancellation reason"
                required
                :error="processForm.errors.reason"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="processForm.reason"
                        :rows="3"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>
    </Panel>
</template>
