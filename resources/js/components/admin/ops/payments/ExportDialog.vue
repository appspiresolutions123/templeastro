<script setup lang="ts">
/*
 * Audited CSV export: asks for a purpose (recorded server-side), then downloads the
 * current filtered view. Used by finance, bookings and other lists with safe columns only.
 */
import { Download } from '@lucide/vue';
import { computed, ref } from 'vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import { Button } from '@/components/ui/button';

const props = withDefaults(
    defineProps<{
        url: string;
        label: string;
        filters: Record<string, string | number | null | undefined>;
        description?: string;
        purposeHint?: string;
    }>(),
    {
        description:
            'Downloads the current filtered view as CSV. Columns are limited to references, amounts, statuses and gateway identifiers. The export and its purpose are recorded in the audit log.',
        purposeHint: 'For example: October settlement reconciliation.',
    },
);

const open = ref(false);
const purpose = ref('');
const error = ref('');

const query = computed(() => {
    const params = new URLSearchParams();

    Object.entries(props.filters).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) {
            params.set(key, String(value));
        }
    });

    return params;
});

const submit = () => {
    if (purpose.value.trim().length < 5) {
        error.value = 'State why you need this export (at least 5 characters).';

        return;
    }

    const params = new URLSearchParams(query.value);
    params.set('purpose', purpose.value.trim());
    window.location.assign(`${props.url}?${params.toString()}`);
    open.value = false;
    purpose.value = '';
    error.value = '';
};
</script>

<template>
    <div>
        <Button variant="outline" @click="open = true">
            <Download class="size-4" aria-hidden="true" />
            {{ label }}
        </Button>
        <ActionDialog
            v-model:open="open"
            :title="label"
            :description="description"
            submit-label="Download CSV"
            @submit="submit"
        >
            <FormField
                id="export-purpose"
                label="Purpose"
                required
                :error="error"
                :hint="purposeHint"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="purpose"
                        :rows="2"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
