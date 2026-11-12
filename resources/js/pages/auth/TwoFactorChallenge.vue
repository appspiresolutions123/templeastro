<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Use a recovery code',
            description:
                'Enter one of the emergency recovery codes you saved when you enabled two-factor authentication.',
            buttonText: 'Use an authenticator code instead',
        };
    }

    return {
        title: 'Two-factor check',
        description: 'Enter the 6-digit code from your authenticator app.',
        buttonText: 'Use a recovery code instead',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head title="Two-factor authentication" />

    <Form
        v-if="!showRecoveryInput"
        v-bind="store.form()"
        class="grid gap-5"
        reset-on-error
        @error="code = ''"
        #default="{ errors, processing, clearErrors }"
    >
        <input type="hidden" name="code" :value="code" />
        <div class="grid justify-items-center gap-3">
            <Label for="otp" class="sr-only">Authentication code</Label>
            <InputOTP
                id="otp"
                v-model="code"
                :maxlength="6"
                :disabled="processing"
                autofocus
                aria-describedby="otp-error"
            >
                <InputOTPGroup>
                    <InputOTPSlot
                        v-for="index in 6"
                        :key="index"
                        :index="index - 1"
                        class="size-11 text-lg"
                    />
                </InputOTPGroup>
            </InputOTP>
            <InputError id="otp-error" :message="errors.code" />
        </div>
        <Button
            type="submit"
            class="h-11 w-full"
            :disabled="processing || code.length < 6"
        >
            <Spinner v-if="processing" />
            Verify and continue
        </Button>
        <button
            type="button"
            class="min-h-11 text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
            @click="() => toggleRecoveryMode(clearErrors)"
        >
            {{ authConfigContent.buttonText }}
        </button>
    </Form>

    <Form
        v-else
        v-bind="store.form()"
        class="grid gap-5"
        reset-on-error
        #default="{ errors, processing, clearErrors }"
    >
        <div class="grid gap-2">
            <Label for="recovery_code">Recovery code</Label>
            <Input
                id="recovery_code"
                name="recovery_code"
                type="text"
                autocomplete="one-time-code"
                class="h-11 font-mono"
                v-focus
                required
                :aria-invalid="!!errors.recovery_code"
                aria-describedby="recovery-error"
            />
            <InputError id="recovery-error" :message="errors.recovery_code" />
        </div>
        <Button type="submit" class="h-11 w-full" :disabled="processing">
            <Spinner v-if="processing" />
            Verify and continue
        </Button>
        <button
            type="button"
            class="min-h-11 text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
            @click="() => toggleRecoveryMode(clearErrors)"
        >
            {{ authConfigContent.buttonText }}
        </button>
    </Form>
</template>
