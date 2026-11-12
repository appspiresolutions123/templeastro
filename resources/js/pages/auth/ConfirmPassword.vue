<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import TextLink from '@/components/TextLink.vue';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Confirm it’s you',
        description:
            'This is a protected area. Confirm your password before continuing.',
    },
});

const page = usePage();

/** Staff return to the console, partners to their portal. */
const backHref = computed(() =>
    page.props.auth?.user?.is_staff ? '/admin' : '/partner',
);
const backLabel = computed(() =>
    page.props.auth?.user?.is_staff
        ? 'Back to the console'
        : 'Back to the partner portal',
);
</script>

<template>
    <Head title="Confirm password" />

    <PasskeyVerify
        :routes="{ options: confirmOptions(), submit: confirmStore() }"
        label="Confirm with passkey"
        loading-label="Confirming…"
        separator="Or confirm with your password"
    />

    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
        class="grid gap-5"
    >
        <div class="grid gap-2">
            <Label for="password">Password</Label>
            <PasswordInput
                id="password"
                name="password"
                class="h-11"
                required
                autocomplete="current-password"
                autofocus
                :aria-invalid="!!errors.password"
                :aria-describedby="
                    errors.password ? 'password-error' : undefined
                "
            />
            <InputError id="password-error" :message="errors.password" />
        </div>

        <Button
            class="h-11 w-full"
            :disabled="processing"
            data-test="confirm-password-button"
        >
            <Spinner v-if="processing" />
            Confirm password
        </Button>
    </Form>

    <p class="mt-6 text-center text-sm text-muted-foreground">
        Changed your mind?
        <TextLink :href="backHref">{{ backLabel }}</TextLink>
    </p>
</template>
