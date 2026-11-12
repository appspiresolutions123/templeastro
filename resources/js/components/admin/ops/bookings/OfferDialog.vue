<script setup lang="ts">
/*
 * Issue an exact, expiring offer: provider, slot or manual time, itemised fees in rupees, expiry.
 */
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { issueOffer } from '@/actions/App/Http/Controllers/Admin/Operations/BookingActionController';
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
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';

const props = defineProps<{
    booking: BookingDetail;
    options: OfferOptions | null;
}>();
const open = defineModel<boolean>('open', { default: false });

const { money } = useFormat();

const providers = computed(() => props.options?.providers ?? []);
const initialProvider =
    providers.value.find((p) => p.requested) ??
    providers.value.find((p) => p.serves_city) ??
    providers.value[0];
const rupees = (minor: number | null | undefined) =>
    minor ? String(minor / 100) : '';

const form = useForm({
    provider_id: (initialProvider?.id ?? '') as number | string,
    slot_id: '' as number | string | null,
    starts_on: '',
    starts_time: '',
    mode: props.booking.mode ?? '',
    base: rupees(
        initialProvider?.price_minor ?? props.options?.service_price_minor,
    ),
    materials: rupees(props.options?.fee_defaults.materials_minor),
    travel: '',
    platform_fee: rupees(props.options?.fee_defaults.platform_fee_minor),
    tax: '',
    notes: '',
    expires_in_hours: 48,
});

const provider = computed(
    () =>
        providers.value.find((p) => p.id === Number(form.provider_id)) ?? null,
);

watch(
    () => form.provider_id,
    () => {
        form.slot_id = '';

        if (provider.value?.price_minor) {
            form.base = rupees(provider.value.price_minor);
        }
    },
);

const toMinor = (value: string | number) =>
    Math.round((Number(value) || 0) * 100);

/* Tax pre-fills from the service rate until the operator edits it. */
const taxPercent = computed(() => props.options?.fee_defaults.tax_percent ?? 0);
const taxEdited = ref(false);
const suggestedTaxMinor = computed(() =>
    Math.round(
        ((toMinor(form.base) +
            toMinor(form.materials) +
            toMinor(form.travel) +
            toMinor(form.platform_fee)) *
            taxPercent.value) /
            100,
    ),
);
watch(
    suggestedTaxMinor,
    (minor) => {
        if (!taxEdited.value && taxPercent.value > 0) {
            form.tax = minor ? String(minor / 100) : '';
        }
    },
    { immediate: true },
);
const markEdited = (key: string) => {
    if (key === 'tax') {
        taxEdited.value = true;
    }
};

const acceptanceMissing = computed(() => {
    const acceptance = props.booking.provider_acceptance;

    return (
        acceptance === null ||
        (acceptance.provider_id !== null &&
            acceptance.provider_id !== Number(form.provider_id))
    );
});
const lines = computed(() =>
    [
        ['Service fee', form.base],
        ['Materials (samagri)', form.materials],
        ['Travel', form.travel],
        ['Platform fee', form.platform_fee],
        ['Tax', form.tax],
    ]
        .map(([label, value]) => ({
            label: String(label),
            minor: toMinor(value),
        }))
        .filter((line) => line.minor > 0),
);
const total = computed(() =>
    lines.value.reduce((sum, line) => sum + line.minor, 0),
);

const providerOptions = computed(() =>
    providers.value.map((p) => ({
        value: p.id,
        label: `${p.name}${p.requested ? ' (requested by devotee)' : ''} · ${p.city ?? 'Online'}${p.serves_city && props.booking.city ? ` · serves ${props.booking.city}` : ''}`,
    })),
);
const modeOptions = computed(() =>
    props.booking.delivery_modes.map((mode) => ({
        value: mode,
        label: mode.replace('_', ' '),
    })),
);

const moneyFields = [
    { key: 'base', label: 'Service fee (₹)', required: true },
    { key: 'materials', label: 'Materials (₹)' },
    { key: 'travel', label: 'Travel (₹)' },
    { key: 'platform_fee', label: 'Platform fee (₹)' },
    { key: 'tax', label: 'Tax (₹)' },
] as const;

const submit = () => {
    form.transform((data) => ({
        ...data,
        version: props.booking.version,
    })).post(issueOffer.url(props.booking.id), {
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
        title="Issue exact offer"
        :description="`Itemised, expiring offer for ${booking.reference}. The devotee must accept it before any payment is taken.`"
        submit-label="Send offer"
        :processing="form.processing"
        :disabled="!providers.length"
        @submit="submit"
    >
        <InfoCallout
            v-if="!providers.length"
            tone="warning"
            title="No bookable provider"
        >
            No approved, published provider is linked to this service. Link or
            approve a provider first, or reject the request with alternatives.
        </InfoCallout>
        <template v-else>
            <InfoCallout
                v-if="acceptanceMissing"
                tone="warning"
                title="Provider acceptance not recorded"
            >
                {{
                    booking.provider_acceptance
                        ? `Acceptance was recorded for ${booking.provider_acceptance.provider ?? 'another provider'}, not the provider selected here.`
                        : 'Confirm the provider has agreed to this request and record it (Record provider acceptance) before sending the offer.'
                }}
            </InfoCallout>
            <InfoCallout v-if="booking.pricing_type === 'quote'" tone="gold">
                This is a quote-required service: the devotee cannot pay until
                they accept this exact offer.
            </InfoCallout>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="offer-provider"
                    label="Provider"
                    :error="form.errors.provider_id"
                    required
                    class="sm:col-span-2"
                >
                    <template #default="{ id, describedBy, invalid }">
                        <NativeSelect
                            :id="id"
                            v-model="form.provider_id"
                            :options="providerOptions"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            required
                        />
                    </template>
                </FormField>
                <p
                    v-if="provider"
                    class="-mt-2 text-xs text-muted-foreground sm:col-span-2"
                >
                    {{ provider.type_label }} ·
                    {{
                        provider.languages.join(', ') || 'Languages not listed'
                    }}
                    · modes:
                    {{
                        provider.delivery_modes.join(', ').replaceAll('_', ' ')
                    }}
                    · timezone {{ provider.timezone }}
                </p>
                <FormField
                    v-if="modeOptions.length > 1"
                    id="offer-mode"
                    label="Mode"
                    :error="form.errors.mode"
                >
                    <template #default="{ id, describedBy, invalid }">
                        <NativeSelect
                            :id="id"
                            v-model="form.mode"
                            :options="modeOptions"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                        />
                    </template>
                </FormField>
                <FormField
                    id="offer-expiry"
                    label="Offer expires after (hours)"
                    :error="form.errors.expires_in_hours"
                    hint="1–168 hours. Unpaid offers expire without a charge."
                >
                    <template #default="{ id, describedBy, invalid }">
                        <Input
                            :id="id"
                            v-model="form.expires_in_hours"
                            type="number"
                            min="1"
                            max="168"
                            inputmode="numeric"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                        />
                    </template>
                </FormField>
            </div>

            <ScheduleFields
                id-prefix="offer"
                v-model:slot-id="form.slot_id"
                v-model:starts-on="form.starts_on"
                v-model:starts-time="form.starts_time"
                :slots="provider?.slots ?? []"
                :duration-minutes="booking.duration_minutes"
                :errors="form.errors"
            />

            <fieldset class="grid gap-3 sm:grid-cols-3">
                <legend class="mb-2 text-sm font-medium">
                    Itemised amounts in rupees
                </legend>
                <FormField
                    v-for="field in moneyFields"
                    :id="`offer-${field.key}`"
                    :key="field.key"
                    :label="field.label"
                    :error="form.errors[field.key]"
                    :required="'required' in field"
                >
                    <template #default="{ id, describedBy, invalid }">
                        <Input
                            :id="id"
                            v-model="form[field.key]"
                            type="number"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            @input="markEdited(field.key)"
                        />
                    </template>
                </FormField>
                <p
                    v-if="taxPercent > 0"
                    class="text-xs text-muted-foreground sm:col-span-3"
                >
                    Service tax rate {{ taxPercent }}% of the subtotal ≈
                    {{ money(suggestedTaxMinor)
                    }}{{ taxEdited ? ' (edited manually)' : '' }}. Platform fee
                    and materials are pre-filled from the service; adjust them
                    if this request differs.
                </p>
            </fieldset>

            <div
                class="rounded-xl border border-gold/30 bg-gold/5 p-4 text-sm"
                aria-live="polite"
            >
                <dl class="grid gap-1">
                    <div
                        v-for="line in lines"
                        :key="line.label"
                        class="flex justify-between gap-4"
                    >
                        <dt class="text-muted-foreground">{{ line.label }}</dt>
                        <dd class="tabular-nums">{{ money(line.minor) }}</dd>
                    </div>
                    <div
                        class="mt-1 flex justify-between gap-4 border-t border-border pt-2 text-base font-semibold"
                    >
                        <dt>Total the devotee will see</dt>
                        <dd class="tabular-nums">{{ money(total) }}</dd>
                    </div>
                </dl>
            </div>

            <FormField
                id="offer-notes"
                label="Notes for the devotee"
                :error="form.errors.notes"
                hint="Scope, materials or preparation the price covers."
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="form.notes"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </template>
    </ActionDialog>
</template>
