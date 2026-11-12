<script setup lang="ts">
/*
 * Exact trip offer (operator portal and admin trips queue), pre-filled from the departure fares.
 */
import { useForm } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { computed } from 'vue';
import FormField from '@/components/admin/ops/FormField.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { OfferSuggestion } from '@/types/pilgrimage';

const props = defineProps<{
    suggestion: OfferSuggestion;
    action: string;
    revising?: boolean;
}>();

const { t } = useTrans();
const { money } = useFormat();

const form = useForm({
    base_rupees: props.suggestion.base_minor / 100,
    travel_rupees: 0,
    tax_rupees: props.suggestion.tax_minor / 100,
    notes: props.suggestion.breakdown,
    expires_in_hours: 48,
});
const domainError = computed(
    () => (form.errors as Record<string, string | undefined>).domain,
);

const total = computed(() =>
    Math.round(
        (Number(form.base_rupees || 0) +
            Number(form.travel_rupees || 0) +
            Number(form.tax_rupees || 0)) *
            100,
    ),
);
const recalcTax = () => {
    form.tax_rupees =
        Math.round(
            (Number(form.base_rupees || 0) + Number(form.travel_rupees || 0)) *
                props.suggestion.tax_percent,
        ) / 100;
};

const send = () => form.post(props.action, { preserveScroll: true });
</script>

<template>
    <form class="grid gap-4" novalidate @submit.prevent="send">
        <p class="text-sm text-muted-foreground">
            {{
                t('Suggested from the departure fares: :breakdown.', {
                    breakdown: suggestion.breakdown,
                })
            }}
        </p>
        <div class="grid gap-4 sm:grid-cols-3">
            <FormField
                id="offer-base"
                :label="t('Trip fare (₹)')"
                required
                :error="form.errors.base_rupees"
            >
                <Input
                    id="offer-base"
                    v-model="form.base_rupees"
                    type="number"
                    min="1"
                    @change="recalcTax"
                />
            </FormField>
            <FormField
                id="offer-travel"
                :label="t('Extra transport (₹)')"
                :error="form.errors.travel_rupees"
            >
                <Input
                    id="offer-travel"
                    v-model="form.travel_rupees"
                    type="number"
                    min="0"
                    @change="recalcTax"
                />
            </FormField>
            <FormField
                id="offer-tax"
                :label="
                    t('GST :percent% (₹)', { percent: suggestion.tax_percent })
                "
                :error="form.errors.tax_rupees"
            >
                <Input
                    id="offer-tax"
                    v-model="form.tax_rupees"
                    type="number"
                    min="0"
                    step="0.01"
                />
            </FormField>
        </div>
        <FormField
            id="offer-notes"
            :label="t('Note to the devotee')"
            :error="form.errors.notes"
        >
            <TextArea
                id="offer-notes"
                v-model="form.notes"
                :rows="2"
                maxlength="1000"
            />
        </FormField>
        <div class="grid gap-4 sm:grid-cols-[12rem_1fr] sm:items-end">
            <FormField
                id="offer-expiry"
                :label="t('Offer valid for (hours)')"
                :error="form.errors.expires_in_hours"
            >
                <Input
                    id="offer-expiry"
                    v-model="form.expires_in_hours"
                    type="number"
                    min="6"
                    max="168"
                />
            </FormField>
            <div
                class="flex items-center justify-between gap-3 rounded-xl bg-muted/40 px-4 py-3"
            >
                <span class="text-sm">{{ t('Total') }}</span>
                <span class="text-xl font-bold text-gold">{{
                    money(total)
                }}</span>
            </div>
        </div>
        <p
            v-if="domainError"
            class="rounded-lg bg-vermilion/10 p-3 text-sm text-vermilion"
            role="alert"
        >
            {{ domainError }}
        </p>
        <div>
            <Button type="submit" :disabled="form.processing">
                <Spinner v-if="form.processing" />
                <Send v-else aria-hidden="true" />
                {{ revising ? t('Send revised offer') : t('Send exact offer') }}
            </Button>
        </div>
    </form>
</template>
