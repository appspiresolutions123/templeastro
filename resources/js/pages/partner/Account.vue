<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { updatePassword } from '@/actions/App/Http/Controllers/Partner/AccountController';
import FormField from '@/components/admin/ops/FormField.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerPasskeys from '@/components/partner/security/PartnerPasskeys.vue';
import type { PartnerPasskey } from '@/components/partner/security/PartnerPasskeys.vue';
import PartnerTwoFactor from '@/components/partner/security/PartnerTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/composables/useTrans';

defineProps<{
    email: string;
    locale: string;
    passwordRules: string;
    canManageTwoFactor: boolean;
    twoFactorEnabled: boolean;
    requiresConfirmation: boolean;
    canManagePasskeys: boolean;
    passkeys: PartnerPasskey[];
}>();

const { t } = useTrans();

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const submit = () =>
    form.put(updatePassword.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () =>
            form.reset('password', 'password_confirmation', 'current_password'),
    });
</script>

<template>
    <Head :title="t('Account & security')" />

    <div class="flex max-w-3xl flex-col gap-6">
        <PartnerPageHeader
            :title="t('Account & security')"
            :description="
                t('You sign in with :email.', {
                    email,
                })
            "
        />

        <Panel
            :title="t('Password')"
            :description="
                t('Use a long password that you do not use anywhere else.')
            "
        >
            <form class="grid gap-4" novalidate @submit.prevent="submit">
                <FormField
                    id="current_password"
                    :label="t('Current password')"
                    required
                    :error="form.errors.current_password"
                >
                    <PasswordInput
                        id="current_password"
                        v-model="form.current_password"
                        autocomplete="current-password"
                    />
                </FormField>
                <FormField
                    id="password"
                    :label="t('New password')"
                    required
                    :error="form.errors.password"
                >
                    <PasswordInput
                        id="password"
                        v-model="form.password"
                        autocomplete="new-password"
                        :passwordrules="passwordRules"
                    />
                </FormField>
                <FormField
                    id="password_confirmation"
                    :label="t('Confirm new password')"
                    required
                    :error="form.errors.password_confirmation"
                >
                    <PasswordInput
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        autocomplete="new-password"
                        :passwordrules="passwordRules"
                    />
                </FormField>
                <div>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        {{ t('Update password') }}
                    </Button>
                </div>
            </form>
        </Panel>

        <Panel
            v-if="canManageTwoFactor"
            :title="t('Two-factor authentication (optional)')"
            :description="
                t(
                    'Adds a code from an authenticator app on your phone when you sign in.',
                )
            "
        >
            <PartnerTwoFactor
                :requires-confirmation="requiresConfirmation"
                :two-factor-enabled="twoFactorEnabled"
            />
        </Panel>

        <Panel
            v-if="canManagePasskeys"
            id="passkeys"
            :title="t('Passkeys (optional)')"
            :description="
                t(
                    'Sign in with your fingerprint, face or phone screen lock instead of typing your password. Only works on this website.',
                )
            "
        >
            <PartnerPasskeys :passkeys="passkeys" />
        </Panel>
    </div>
</template>
