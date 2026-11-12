<script setup lang="ts">
/*
 * "Add partner" shortcut: choose the position (pandit, astrologer, Vastu expert), create the
 * provider draft and, optionally, its partner portal login in one step. The draft still goes
 * through verification → approval → publish before it can be booked.
 */
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import { storePartner } from '@/actions/App/Http/Controllers/Admin/Operations/PartnerAccessController';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import type { Option } from '@/types/admin';

const open = defineModel<boolean>('open', { default: false });

defineProps<{ cities: Option<number>[] }>();

const positions = [
    { value: 'priest', label: 'Pandit / priest' },
    { value: 'astrologer', label: 'Astrologer' },
    { value: 'vastu_expert', label: 'Vastu expert' },
    { value: 'tour_operator', label: 'Tour operator' },
];

const form = useForm({
    type: 'priest',
    name: '',
    city_id: '' as number | string,
    create_login: true,
    login_name: '',
    login_email: '',
});

let loginNameTouched = false;

watch(
    () => form.name,
    (name) => {
        if (!loginNameTouched) {
            form.login_name = name;
        }
    },
);

const submit = () => {
    form.transform((data) => ({
        ...data,
        city_id: data.city_id === '' ? null : data.city_id,
        login_name: data.create_login ? data.login_name : null,
        login_email: data.create_login ? data.login_email : null,
    })).post(storePartner.url(), {
        onSuccess: () => {
            open.value = false;
            form.reset();
            loginNameTouched = false;
        },
    });
};
</script>

<template>
    <ActionDialog
        v-model:open="open"
        title="Add partner"
        description="Creates a private provider draft for the position you choose. Complete evidence and consent, then submit it for verification before it can be published or booked."
        submit-label="Create partner"
        :processing="form.processing"
        wide
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <FormField
                id="partner_type"
                label="Position"
                required
                :error="form.errors.type"
            >
                <NativeSelect
                    id="partner_type"
                    v-model="form.type"
                    :options="positions"
                />
            </FormField>
            <FormField
                id="partner_city"
                label="Base city"
                :error="form.errors.city_id"
            >
                <NativeSelect
                    id="partner_city"
                    v-model="form.city_id"
                    :options="cities"
                    placeholder="Choose later"
                />
            </FormField>
            <FormField
                id="partner_name"
                label="Public name"
                required
                class="sm:col-span-2"
                :error="form.errors.name"
            >
                <Input
                    id="partner_name"
                    v-model="form.name"
                    autocomplete="off"
                />
            </FormField>
        </div>

        <label
            class="flex items-start gap-3 rounded-xl border border-border p-3 text-sm"
        >
            <input
                v-model="form.create_login"
                type="checkbox"
                class="mt-0.5 size-4 accent-[var(--primary)]"
            />
            <span>
                <span class="font-medium">Create a partner portal login</span>
                <span class="block text-muted-foreground"
                    >A temporary password is shown once after saving. You can
                    also add or link a login later from the provider
                    record.</span
                >
            </span>
        </label>

        <div v-if="form.create_login" class="grid gap-4 sm:grid-cols-2">
            <FormField
                id="partner_login_name_new"
                label="Name on the login"
                required
                :error="form.errors.login_name"
            >
                <Input
                    id="partner_login_name_new"
                    v-model="form.login_name"
                    autocomplete="off"
                    @input="loginNameTouched = true"
                />
            </FormField>
            <FormField
                id="partner_login_email_new"
                label="Sign-in email"
                required
                :error="form.errors.login_email"
            >
                <Input
                    id="partner_login_email_new"
                    v-model="form.login_email"
                    type="email"
                    autocomplete="off"
                />
            </FormField>
        </div>
    </ActionDialog>
</template>
