<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { LogIn } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { login as passkeyLogin, loginOptions } from '@/routes/passkey';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Sign in to Temple Astro',
        description:
            'For staff, partners and content contributors. Accounts are created by an administrator.',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();
</script>

<template>
    <Head title="Staff & partner sign in" />

    <div
        v-if="status"
        class="mb-5 rounded-xl border border-success/35 bg-success/10 px-4 py-3 text-center text-sm font-medium text-success"
        role="status"
    >
        {{ status }}
    </div>

    <PasskeyVerify
        :routes="{ options: loginOptions(), submit: passkeyLogin() }"
        label="Sign in with a passkey"
        loading-label="Checking passkey…"
        separator="Or use your email and password"
    />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="grid gap-5"
    >
        <div class="grid gap-2">
            <Label for="email">Email</Label>
            <Input
                id="email"
                type="email"
                name="email"
                required
                v-focus
                autocomplete="username"
                class="h-11"
                :aria-invalid="!!errors.email"
                :aria-describedby="errors.email ? 'email-error' : undefined"
            />
            <InputError id="email-error" :message="errors.email" />
        </div>

        <div class="grid gap-2">
            <div class="flex items-center justify-between gap-2">
                <Label for="password">Password</Label>
                <TextLink
                    v-if="canResetPassword"
                    :href="request()"
                    class="text-sm"
                    >Forgot password?</TextLink
                >
            </div>
            <PasswordInput
                id="password"
                name="password"
                required
                autocomplete="current-password"
                class="h-11"
                :aria-invalid="!!errors.password"
                :aria-describedby="
                    errors.password ? 'password-error' : undefined
                "
            />
            <InputError id="password-error" :message="errors.password" />
        </div>

        <Label
            for="remember"
            class="flex min-h-11 items-center gap-3 font-normal"
        >
            <Checkbox id="remember" name="remember" />
            <span>Keep me signed in on this device</span>
        </Label>

        <Button
            type="submit"
            class="h-11 w-full"
            :disabled="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            <LogIn v-else class="size-4" aria-hidden="true" />
            Sign in
        </Button>
    </Form>
</template>
