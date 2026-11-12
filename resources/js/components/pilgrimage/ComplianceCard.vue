<script setup lang="ts">
/*
 * Operator licence, tax and insurance details in the partner portal, with an edit dialog.
 */
import { useForm } from '@inertiajs/vue3';
import { BadgeCheck, FileWarning, Pencil } from '@lucide/vue';
import { ref } from 'vue';
import { update as updateCompliance } from '@/actions/App/Http/Controllers/Partner/Pilgrimage/ComplianceController';
import FormField from '@/components/admin/ops/FormField.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import PartnerDialog from '@/components/partner/PartnerDialog.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { Compliance } from '@/types/pilgrimage';

const props = defineProps<{ compliance: Compliance }>();

const { t } = useTrans();
const { date } = useFormat();
const open = ref(false);

const form = useForm({
    licence_number: props.compliance.licence_number ?? '',
    tax_registration: props.compliance.tax_registration ?? '',
    insurance_note: props.compliance.insurance_note ?? '',
});

const save = () =>
    form.put(updateCompliance.url(), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
</script>

<template>
    <Panel
        :title="t('Operator verification')"
        :description="
            t(
                'Temple Astro checks these details before your packages are shown to devotees.',
            )
        "
    >
        <template #actions>
            <Button variant="outline" size="sm" @click="open = true"
                ><Pencil aria-hidden="true" /> {{ t('Edit details') }}</Button
            >
        </template>
        <div class="flex flex-wrap items-center gap-2">
            <StatusBadge
                :tone="
                    compliance.verified
                        ? 'success'
                        : compliance.complete
                          ? 'info'
                          : 'warning'
                "
                :label="
                    compliance.verified
                        ? t('Verified')
                        : compliance.complete
                          ? t('Waiting for verification')
                          : t('Details missing')
                "
            />
            <span
                v-if="compliance.verified && compliance.verified_at"
                class="text-xs text-muted-foreground"
            >
                <BadgeCheck
                    class="inline size-3.5 text-emerald-400"
                    aria-hidden="true"
                />
                {{
                    t('Verified on :date', {
                        date: date(compliance.verified_at),
                    })
                }}
            </span>
        </div>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-xs text-muted-foreground">
                    {{ t('Licence or registration number') }}
                </dt>
                <dd>{{ compliance.licence_number || '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">
                    {{ t('Tax registration (GSTIN)') }}
                </dt>
                <dd>{{ compliance.tax_registration || '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted-foreground">
                    {{ t('Insurance or permit note') }}
                </dt>
                <dd>{{ compliance.insurance_note || '—' }}</dd>
            </div>
        </dl>
        <p
            v-if="!compliance.verified && compliance.verification_note"
            class="mt-3 flex gap-2 rounded-lg bg-vermilion/8 px-3 py-2 text-sm"
        >
            <FileWarning
                class="mt-0.5 size-4 shrink-0 text-vermilion"
                aria-hidden="true"
            />
            {{ compliance.verification_note }}
        </p>

        <PartnerDialog
            v-model:open="open"
            :title="t('Operator verification details')"
            :description="
                t(
                    'Changing a verified detail sends it for a fresh check; your packages are hidden until then.',
                )
            "
            :processing="form.processing"
            @submit="save"
        >
            <FormField
                id="licence"
                :label="t('Licence or registration number')"
                required
                :error="form.errors.licence_number"
            >
                <Input
                    id="licence"
                    v-model="form.licence_number"
                    maxlength="80"
                />
            </FormField>
            <FormField
                id="gstin"
                :label="t('Tax registration (GSTIN)')"
                required
                :error="form.errors.tax_registration"
            >
                <Input
                    id="gstin"
                    v-model="form.tax_registration"
                    maxlength="40"
                />
            </FormField>
            <FormField
                id="insurance"
                :label="t('Insurance or permit note')"
                required
                :hint="
                    t(
                        'e.g. Group travel insurance with …, valid to …; contract carriage permits.',
                    )
                "
                :error="form.errors.insurance_note"
            >
                <TextArea
                    id="insurance"
                    v-model="form.insurance_note"
                    :rows="3"
                    maxlength="1000"
                />
            </FormField>
        </PartnerDialog>
    </Panel>
</template>
