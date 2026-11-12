<script setup lang="ts">
/*
 * Verify / complete / reject controls for one privacy request (privacy.process).
 */
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import type { PrivacyRow } from '@/components/admin/ops/users/types';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { complete, reject, verify } from '@/routes/admin/privacy';
import type { Option } from '@/types/admin';

const props = defineProps<{ request: PrivacyRow; categories: Option[] }>();

const verifyOpen = ref(false);
const completeOpen = ref(false);
const rejectOpen = ref(false);

const verifyForm = useForm({ note: '' });
const completeForm = useForm<{ retained_categories: string[]; notes: string }>({
    retained_categories: ['bookings', 'payments_refunds', 'audit_log'],
    notes: '',
});
const rejectForm = useForm({ reason: '' });

const submitVerify = () =>
    verifyForm.post(verify.url(props.request.id), {
        preserveScroll: true,
        onSuccess: () => (verifyOpen.value = false),
    });
const submitComplete = () =>
    completeForm.post(complete.url(props.request.id), {
        preserveScroll: true,
        onSuccess: () => (completeOpen.value = false),
    });
const submitReject = () =>
    rejectForm.post(reject.url(props.request.id), {
        preserveScroll: true,
        onSuccess: () => (rejectOpen.value = false),
    });

const open = (status: string) =>
    ['requested', 'verifying', 'processing'].includes(status);

const consequence: Record<PrivacyRow['type'], string> = {
    deletion:
        'Deletes saved participants, removes phone, anonymises name and email, ends sessions and disables sign-in. Booking, payment and refund records are kept and linked to the anonymous account.',
    export: 'Prepares a private JSON export of profile, participants, bookings and public case messages. The export expires after 24 hours.',
    consent_withdrawal:
        'Turns off marketing consent and records the withdrawal. Service notices about bookings continue.',
};
</script>

<template>
    <div>
        <div v-if="open(request.status)" class="flex flex-wrap gap-2">
            <Button
                v-if="request.status !== 'processing'"
                size="sm"
                class="min-h-9"
                @click="verifyOpen = true"
                >Verify identity</Button
            >
            <Button
                v-else
                size="sm"
                class="min-h-9"
                @click="completeOpen = true"
                >Complete</Button
            >
            <Button
                size="sm"
                variant="outline"
                class="min-h-9"
                @click="rejectOpen = true"
                >Reject</Button
            >
        </div>

        <ActionDialog
            v-model:open="verifyOpen"
            :title="`Verify identity · ${request.reference}`"
            description="Confirm how the requester proved control of the account (for example a signed-in request plus an email confirmation). Do not disclose records before this step."
            submit-label="Mark verified"
            :processing="verifyForm.processing"
            @submit="submitVerify"
        >
            <FormField
                :id="`verify-note-${request.id}`"
                label="Verification method and evidence"
                required
                :error="verifyForm.errors.note"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="verifyForm.note"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        required
                    />
                </template>
            </FormField>
        </ActionDialog>

        <ActionDialog
            v-model:open="completeOpen"
            :title="`Complete ${request.type_label.toLowerCase()} · ${request.reference}`"
            :description="consequence[request.type]"
            submit-label="Complete request"
            :destructive="request.type === 'deletion'"
            :processing="completeForm.processing"
            @submit="submitComplete"
        >
            <InfoCallout v-if="request.type === 'deletion'" tone="warning"
                >This cannot be undone.</InfoCallout
            >
            <fieldset class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">
                    Retained under approved exceptions
                </legend>
                <label
                    v-for="category in categories"
                    :key="category.value"
                    class="inline-flex min-h-9 items-center gap-2 text-sm"
                >
                    <input
                        v-model="completeForm.retained_categories"
                        type="checkbox"
                        :value="category.value"
                        class="size-4 rounded border-input accent-primary"
                    />
                    {{ category.label }}
                </label>
                <p
                    v-if="completeForm.errors.retained_categories"
                    class="text-sm text-vermilion"
                    role="alert"
                >
                    {{ completeForm.errors.retained_categories }}
                </p>
            </fieldset>
            <FormField
                :id="`complete-notes-${request.id}`"
                label="Completion notes"
                :error="completeForm.errors.notes"
                hint="Explain retained categories and any delayed removal from backups."
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="completeForm.notes"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>

        <ActionDialog
            v-model:open="rejectOpen"
            :title="`Reject ${request.reference}`"
            description="Record why the request cannot be completed (for example identity could not be verified)."
            submit-label="Reject request"
            destructive
            :processing="rejectForm.processing"
            @submit="submitReject"
        >
            <FormField
                :id="`reject-reason-${request.id}`"
                label="Reason"
                required
                :error="rejectForm.errors.reason"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="rejectForm.reason"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        required
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
