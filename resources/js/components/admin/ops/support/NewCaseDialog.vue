<script setup lang="ts">
/*
 * Staff-opened case for a devotee who phoned, emailed or messaged. The due date is set
 * from the priority on the server; the case is assigned to the creator.
 */
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/admin/support';
import type { Option } from '@/types/admin';

defineProps<{ categoryOptions: Option[]; sourceOptions: Option[] }>();

const open = ref(false);

const priorityOptions: Option[] = [
    { value: 'urgent', label: 'Urgent — due in 2 hours' },
    { value: 'high', label: 'High — due in 4 hours' },
    { value: 'normal', label: 'Normal — due in 1 day' },
    { value: 'low', label: 'Low — due in 3 days' },
];

const form = useForm({
    lookup: '',
    category: 'booking',
    priority: 'normal',
    source: 'phone',
    subject: '',
    body: '',
});

const submit = () =>
    form.post(store.url(), {
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
</script>

<template>
    <div>
        <Button class="min-h-11 sm:min-h-9" @click="open = true">
            <Plus class="size-4" aria-hidden="true" />
            New case
        </Button>
        <ActionDialog
            v-model:open="open"
            title="New support case"
            description="Record a request from a devotee who contacted the team. The first message is visible to the devotee in their account."
            submit-label="Open case"
            :processing="form.processing"
            wide
            @submit="submit"
        >
            <FormField
                id="new-case-lookup"
                label="Devotee email or booking reference"
                hint="Optional. Exact match only, for example TA-ABC123."
                :error="form.errors.lookup"
            >
                <template #default="{ id, describedBy, invalid }">
                    <Input
                        :id="id"
                        v-model="form.lookup"
                        autocomplete="off"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    id="new-case-category"
                    label="Category"
                    required
                    :error="form.errors.category"
                >
                    <template #default="{ id, describedBy, invalid }">
                        <NativeSelect
                            :id="id"
                            v-model="form.category"
                            :options="categoryOptions"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                        />
                    </template>
                </FormField>
                <FormField
                    id="new-case-priority"
                    label="Priority"
                    required
                    :error="form.errors.priority"
                >
                    <template #default="{ id, describedBy, invalid }">
                        <NativeSelect
                            :id="id"
                            v-model="form.priority"
                            :options="priorityOptions"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                        />
                    </template>
                </FormField>
                <FormField
                    id="new-case-source"
                    label="Contact channel"
                    required
                    :error="form.errors.source"
                >
                    <template #default="{ id, describedBy, invalid }">
                        <NativeSelect
                            :id="id"
                            v-model="form.source"
                            :options="sourceOptions"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                        />
                    </template>
                </FormField>
            </div>
            <FormField
                id="new-case-subject"
                label="Subject"
                required
                :error="form.errors.subject"
            >
                <template #default="{ id, describedBy, invalid }">
                    <Input
                        :id="id"
                        v-model="form.subject"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
            <FormField
                id="new-case-body"
                label="First message"
                required
                :error="form.errors.body"
            >
                <template #default="{ id, describedBy, invalid }">
                    <TextArea
                        :id="id"
                        v-model="form.body"
                        :rows="4"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
