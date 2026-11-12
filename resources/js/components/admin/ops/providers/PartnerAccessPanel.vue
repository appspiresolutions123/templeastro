<script setup lang="ts">
/*
 * "Partner portal login" panel on the provider record (permission partners.manage):
 * create or link a login, enable/disable portal access, regenerate the temporary password.
 * Temporary passwords arrive once as the `partnerCredentials` flash and are never stored.
 */
import { useForm } from '@inertiajs/vue3';
import { KeyRound, Link2, LogIn, Power, UserPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    disable,
    enable,
    link,
    regenerate,
    store,
} from '@/actions/App/Http/Controllers/Admin/Operations/PartnerAccessController';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import PartnerCredentialsDialog from '@/components/admin/ops/providers/PartnerCredentialsDialog.vue';
import type { PartnerAccess } from '@/components/admin/ops/providers/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    providerId: number;
    providerName: string;
    access: PartnerAccess;
}>();

const createOpen = ref(false);
const linkOpen = ref(false);
const reasonAction = ref<'enable' | 'disable' | 'regenerate' | null>(null);
const reasonOpen = ref(false);

const createForm = useForm({ name: props.providerName, email: '' });
const linkForm = useForm({ email: '', reason: '' });
const reasonForm = useForm({ reason: '' });
const linkDomainError = computed(
    () => (linkForm.errors as Record<string, string>).domain,
);

const runCreate = () =>
    createForm.post(store.url(props.providerId), {
        preserveScroll: true,
        onSuccess: () => {
            createOpen.value = false;
            createForm.reset('email');
        },
    });

const runLink = () =>
    linkForm.post(link.url(props.providerId), {
        preserveScroll: true,
        onSuccess: () => {
            linkOpen.value = false;
            linkForm.reset();
        },
    });

const openReason = (action: 'enable' | 'disable' | 'regenerate') => {
    reasonAction.value = action;
    reasonForm.reset();
    reasonForm.clearErrors();
    reasonOpen.value = true;
};

const reasonCopy = {
    enable: {
        title: 'Enable portal access',
        description:
            'The partner can sign in again with their existing password.',
        submit: 'Enable access',
    },
    disable: {
        title: 'Disable portal access',
        description:
            'The partner is signed out everywhere and cannot sign in until access is enabled again. Their provider profile and bookings are unchanged.',
        submit: 'Disable access',
    },
    regenerate: {
        title: 'Regenerate temporary password',
        description:
            'The current password stops working and the partner is signed out. You will see the new temporary password once.',
        submit: 'Regenerate',
    },
} as const;

const runReason = () => {
    if (!reasonAction.value) {
        return;
    }

    const url = {
        enable: enable.url(props.providerId),
        disable: disable.url(props.providerId),
        regenerate: regenerate.url(props.providerId),
    }[reasonAction.value];

    reasonForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            reasonOpen.value = false;
            reasonForm.reset();
        },
    });
};
</script>

<template>
    <div>
        <Panel
            id="partner-portal"
            title="Partner portal login"
            description="Partners manage their profile, services, prices and availability; changes still need admin approval."
        >
            <div class="grid gap-4 text-sm">
                <template v-if="access.user">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge
                            :tone="access.portal_enabled ? 'success' : 'muted'"
                            :label="
                                access.portal_enabled
                                    ? 'Portal access on'
                                    : 'Portal access off'
                            "
                        />
                        <StatusBadge
                            v-if="access.user.status !== 'active'"
                            tone="danger"
                            :label="`Account ${access.user.status}`"
                        />
                        <StatusBadge
                            v-if="access.user.must_change_password"
                            tone="warning"
                            label="Temporary password"
                            title="The partner must choose their own password at the next sign-in."
                        />
                    </div>
                    <dl class="grid grid-cols-2 gap-3">
                        <div class="col-span-2">
                            <dt class="text-xs text-muted-foreground">Login</dt>
                            <dd class="mt-0.5 break-words">
                                {{ access.user.name }}
                                <span class="block text-muted-foreground">{{
                                    access.user.email
                                }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Last sign-in
                            </dt>
                            <dd class="mt-0.5">
                                <TimeStamp
                                    v-if="access.user.last_login_at"
                                    :value="access.user.last_login_at"
                                />
                                <span v-else class="text-muted-foreground"
                                    >Never signed in</span
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Active sessions
                            </dt>
                            <dd class="mt-0.5">{{ access.sessions }}</dd>
                        </div>
                    </dl>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="access.portal_enabled"
                            variant="outline"
                            size="sm"
                            @click="openReason('disable')"
                            ><Power aria-hidden="true" /> Disable access</Button
                        >
                        <Button v-else size="sm" @click="openReason('enable')"
                            ><LogIn aria-hidden="true" /> Enable access</Button
                        >
                        <Button
                            variant="outline"
                            size="sm"
                            @click="openReason('regenerate')"
                            ><KeyRound aria-hidden="true" /> New temporary
                            password</Button
                        >
                    </div>
                </template>
                <template v-else>
                    <p class="text-muted-foreground">
                        No login yet. Create one with a temporary password, or
                        link an existing devotee account the partner already
                        uses.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button size="sm" @click="createOpen = true"
                            ><UserPlus aria-hidden="true" /> Create
                            login</Button
                        >
                        <Button
                            variant="outline"
                            size="sm"
                            @click="linkOpen = true"
                            ><Link2 aria-hidden="true" /> Link existing
                            account</Button
                        >
                    </div>
                </template>
            </div>
        </Panel>

        <ActionDialog
            v-model:open="createOpen"
            title="Create partner login"
            description="Creates a partner account (not staff) with a temporary password shown once. A password-reset link is also written to the application log."
            submit-label="Create login"
            :processing="createForm.processing"
            @submit="runCreate"
        >
            <FormField
                id="partner_login_name"
                label="Name on the login"
                required
                :error="createForm.errors.name"
            >
                <Input
                    id="partner_login_name"
                    v-model="createForm.name"
                    autocomplete="off"
                />
            </FormField>
            <FormField
                id="partner_login_email"
                label="Sign-in email"
                required
                hint="Must not already belong to another account."
                :error="createForm.errors.email"
            >
                <template #default="{ describedBy, invalid }">
                    <Input
                        id="partner_login_email"
                        v-model="createForm.email"
                        type="email"
                        autocomplete="off"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid || undefined"
                    />
                </template>
            </FormField>
        </ActionDialog>

        <ActionDialog
            v-model:open="linkOpen"
            title="Link an existing account"
            description="Only active devotee accounts can be linked. Staff accounts and accounts already managing another provider are refused."
            submit-label="Link account"
            :processing="linkForm.processing"
            @submit="runLink"
        >
            <FormField
                id="partner_link_email"
                label="Account email"
                required
                :error="linkForm.errors.email"
            >
                <Input
                    id="partner_link_email"
                    v-model="linkForm.email"
                    type="email"
                    autocomplete="off"
                />
            </FormField>
            <FormField
                id="partner_link_reason"
                label="Reason"
                required
                :error="linkForm.errors.reason"
            >
                <TextArea id="partner_link_reason" v-model="linkForm.reason" />
            </FormField>
            <p
                v-if="linkDomainError"
                class="text-sm text-vermilion"
                role="alert"
            >
                {{ linkDomainError }}
            </p>
        </ActionDialog>

        <ActionDialog
            v-if="reasonAction"
            v-model:open="reasonOpen"
            :title="reasonCopy[reasonAction].title"
            :description="reasonCopy[reasonAction].description"
            :submit-label="reasonCopy[reasonAction].submit"
            :destructive="reasonAction === 'disable'"
            :processing="reasonForm.processing"
            @submit="runReason"
        >
            <FormField
                id="partner_reason"
                label="Reason"
                required
                :error="reasonForm.errors.reason"
            >
                <TextArea id="partner_reason" v-model="reasonForm.reason" />
            </FormField>
        </ActionDialog>

        <PartnerCredentialsDialog />
    </div>
</template>
