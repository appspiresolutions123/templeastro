<script setup lang="ts">
/*
 * Staff first sign-in: replace an admin-issued temporary password before using the console.
 */
import { Form, Head, Link } from '@inertiajs/vue3';
import { KeyRound, LogOut } from '@lucide/vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { update } from '@/routes/password/change';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Choose your password', href: '/password/change' },
        ],
    },
});

defineProps<{
    email: string;
    passwordRules: string;
}>();
</script>

<template>
    <Head title="Choose your password" />

    <div class="mx-auto flex w-full max-w-lg flex-col gap-5">
        <AdminPageHeader
            title="Choose your own password"
            description="You signed in with a temporary password. Set a password only you know before using the console."
        />

        <InfoCallout tone="gold" title="Why am I seeing this?">
            An administrator issued this account a temporary password. Other
            devices are signed out when you save, and the change is recorded in
            the audit log.
        </InfoCallout>

        <Form
            v-bind="update.form()"
            :reset-on-success="['password', 'password_confirmation']"
            :reset-on-error="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="grid gap-5 rounded-2xl border border-border bg-card p-5"
        >
            <p class="text-sm text-muted-foreground">
                Signed in as
                <span class="block font-medium break-all text-foreground">{{
                    email
                }}</span>
            </p>

            <div class="grid gap-2">
                <Label for="password">New password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    autocomplete="new-password"
                    autofocus
                    required
                    :passwordrules="passwordRules"
                    :aria-invalid="!!errors.password"
                    aria-describedby="password-hint password-error"
                />
                <p id="password-hint" class="text-xs text-muted-foreground">
                    Use a long password you do not use anywhere else, not the
                    temporary one.
                </p>
                <InputError id="password-error" :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm new password</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                    required
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <Link
                    :href="logout()"
                    as="button"
                    class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground hover:underline"
                >
                    <LogOut class="size-4" aria-hidden="true" />
                    Sign out
                </Link>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="change-password-button"
                >
                    <Spinner v-if="processing" />
                    <KeyRound v-else class="size-4" aria-hidden="true" />
                    Save password and continue
                </Button>
            </div>
        </Form>
    </div>
</template>
