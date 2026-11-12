<script setup lang="ts">
/*
 * Paid needs resolution: rebook onto a time the devotee agreed to, or cancel and refund in full.
 */
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { resolve } from '@/actions/App/Http/Controllers/Admin/Operations/BookingActionController';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import ScheduleFields from '@/components/admin/ops/bookings/ScheduleFields.vue';
import type {
    BookingDetail,
    OfferOptions,
} from '@/components/admin/ops/bookings/types';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';

const props = defineProps<{
    booking: BookingDetail;
    options: OfferOptions | null;
}>();
const open = defineModel<boolean>('open', { default: false });

const providers = computed(() => props.options?.providers ?? []);
const providerId = ref<number | string>(
    props.booking.assigned_provider?.id ?? providers.value[0]?.id ?? '',
);

const form = useForm({
    resolution: 'rebook' as 'rebook' | 'refund',
    slot_id: '' as number | string | null,
    starts_on: '',
    starts_time: '',
    consent: false,
    reason: '',
});

const provider = computed(
    () =>
        providers.value.find((p) => p.id === Number(providerId.value)) ?? null,
);
watch(providerId, () => (form.slot_id = ''));

const submit = () => {
    form.transform((data) => ({
        ...data,
        version: props.booking.version,
    })).post(resolve.url(props.booking.id), {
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
        wide
        title="Resolve paid booking"
        description="Money was captured but the reserved time was lost. Rebook only with the devotee's agreement; otherwise cancel and refund in full."
        :submit-label="
            form.resolution === 'rebook'
                ? 'Rebook and confirm'
                : 'Cancel and request refund'
        "
        :destructive="form.resolution === 'refund'"
        :processing="form.processing"
        @submit="submit"
    >
        <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">Resolution</legend>
            <label
                class="flex min-h-11 items-center gap-3 rounded-xl border border-border px-3 py-2 has-[:checked]:border-primary/60 has-[:checked]:bg-primary/10"
            >
                <input
                    v-model="form.resolution"
                    type="radio"
                    name="resolution"
                    value="rebook"
                    class="size-4 accent-[var(--primary)]"
                />
                <span
                    ><span class="font-medium">Rebook</span>
                    <span class="text-sm text-muted-foreground"
                        >— confirm a new time the devotee agreed to</span
                    ></span
                >
            </label>
            <label
                class="flex min-h-11 items-center gap-3 rounded-xl border border-border px-3 py-2 has-[:checked]:border-vermilion/60 has-[:checked]:bg-vermilion/10"
            >
                <input
                    v-model="form.resolution"
                    type="radio"
                    name="resolution"
                    value="refund"
                    class="size-4 accent-[var(--vermilion)]"
                />
                <span
                    ><span class="font-medium">Cancel and refund</span>
                    <span class="text-sm text-muted-foreground"
                        >— full refundable balance
                        {{ booking.refundable_balance }}</span
                    ></span
                >
            </label>
            <p
                v-if="form.errors.resolution"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ form.errors.resolution }}
            </p>
        </fieldset>

        <template v-if="form.resolution === 'rebook'">
            <FormField id="resolve-provider" label="Provider">
                <template #default="{ id }">
                    <NativeSelect
                        :id="id"
                        v-model="providerId"
                        :options="
                            providers.map((p) => ({
                                value: p.id,
                                label: p.name,
                            }))
                        "
                        placeholder="Keep the assigned provider"
                    />
                </template>
            </FormField>
            <ScheduleFields
                id-prefix="resolve"
                v-model:slot-id="form.slot_id"
                v-model:starts-on="form.starts_on"
                v-model:starts-time="form.starts_time"
                :slots="provider?.slots ?? []"
                :duration-minutes="booking.duration_minutes"
                :errors="form.errors"
            />
            <div class="grid gap-1">
                <label class="flex items-start gap-3 text-sm">
                    <input
                        id="resolve-consent"
                        v-model="form.consent"
                        type="checkbox"
                        class="mt-0.5 size-4 accent-[var(--primary)]"
                        :aria-invalid="!!form.errors.consent"
                        :aria-describedby="
                            form.errors.consent
                                ? 'resolve-consent-error'
                                : undefined
                        "
                    />
                    <span
                        >The devotee agreed to this new time (and any provider
                        change).</span
                    >
                </label>
                <p
                    v-if="form.errors.consent"
                    id="resolve-consent-error"
                    class="text-sm text-vermilion"
                    role="alert"
                >
                    {{ form.errors.consent }}
                </p>
            </div>
        </template>
        <InfoCallout v-else tone="warning"
            >The booking is cancelled and a refund of
            {{ booking.refundable_balance }} is requested for finance
            approval.</InfoCallout
        >

        <FormField
            id="resolve-reason"
            label="Reason / record of agreement"
            :error="form.errors.reason"
            required
        >
            <template #default="{ id, describedBy, invalid }">
                <TextArea
                    :id="id"
                    v-model="form.reason"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>
    </ActionDialog>
</template>
