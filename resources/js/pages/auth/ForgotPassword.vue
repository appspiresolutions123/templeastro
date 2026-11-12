<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Reset your password',
        description:
            'Enter the email you sign in with. If it belongs to a staff or partner account, we will email a reset link.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Forgot password" />

    <div
        v-if="status"
        class="mb-5 rounded-xl border border-success/35 bg-success/10 px-4 py-3 text-center text-sm font-medium text-success"
        role="status"
    >
        {{ status }}
    </div>

    <div class="grid gap-6">
        <Form
            v-bind="email.form()"
            v-slot="{ errors, processing }"
            class="grid gap-5"
        >
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="username"
                    v-focus
                    class="h-11"
                    :aria-invalid="!!errors.email"
                    :aria-describedby="errors.email ? 'email-error' : undefined"
                />
                <InputError id="email-error" :message="errors.email" />
            </div>

            <Button
                class="h-11 w-full"
                :disabled="processing"
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                <Mail v-else class="size-4" aria-hidden="true" />
                Email reset link
            </Button>
        </Form>

        <p class="text-center text-sm text-muted-foreground">
            Remembered it? <TextLink :href="login()">Back to sign in</TextLink>
        </p>
    </div>
</template>
