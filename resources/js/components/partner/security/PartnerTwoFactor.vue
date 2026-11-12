<script setup lang="ts">
/*
 * Partner copy of two-factor management (Fortify) with every label translated: turn on with a
 * QR code or setup key, confirm with a 6-digit code, view or regenerate recovery codes, turn off.
 * Uses the shared useTwoFactorAuth composable and Fortify routes; the staff component is untouched.
 */
import { Form, router } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import {
    Check,
    Copy,
    Eye,
    EyeOff,
    LockKeyhole,
    RefreshCw,
    ShieldCheck,
    ShieldOff,
} from '@lucide/vue';
import { nextTick, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { useConfirm } from '@/components/partner/useConfirm';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { useTrans } from '@/composables/useTrans';
import {
    confirm as confirmRoute,
    disable,
    enable,
    regenerateRecoveryCodes,
} from '@/routes/two-factor';

const props = defineProps<{
    requiresConfirmation: boolean;
    twoFactorEnabled: boolean;
}>();

const { t } = useTrans();
const ask = useConfirm();
const { copy, copied } = useClipboard();
const {
    qrCodeSvg,
    manualSetupKey,
    recoveryCodesList,
    errors,
    hasSetupData,
    clearSetupData,
    clearTwoFactorAuthData,
    fetchSetupData,
    fetchRecoveryCodes,
} = useTwoFactorAuth();

const setupOpen = ref(false);
const verifying = ref(false);
const code = ref('');
const codesVisible = ref(false);
const otpContainer = useTemplateRef('otpContainer');
const disabling = ref(false);

const nextStep = () => {
    if (props.requiresConfirmation) {
        verifying.value = true;
        nextTick(() => otpContainer.value?.querySelector('input')?.focus());

        return;
    }

    clearSetupData();
    setupOpen.value = false;
};

watch(setupOpen, async (open) => {
    if (!open) {
        verifying.value = false;
        code.value = '';

        if (props.twoFactorEnabled) {
            clearSetupData();
        }

        return;
    }

    if (!qrCodeSvg.value) {
        await fetchSetupData();
    }
});

const toggleCodes = async () => {
    if (!codesVisible.value && !recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }

    codesVisible.value = !codesVisible.value;
};

const confirmDisable = async () => {
    if (
        await ask({
            title: t('Turn off two-factor authentication?'),
            description: t(
                'You will sign in with your password only. You can turn it on again at any time.',
            ),
            confirmLabel: t('Turn off'),
        })
    ) {
        router.delete(disable.url(), {
            preserveScroll: true,
            onStart: () => (disabling.value = true),
            onFinish: () => (disabling.value = false),
        });
    }
};

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <div class="grid gap-4">
        <div
            class="flex items-start gap-3 rounded-xl border px-4 py-3 text-sm"
            :class="
                twoFactorEnabled
                    ? 'border-success/30 bg-success/8'
                    : 'border-border bg-muted/20'
            "
        >
            <ShieldCheck
                v-if="twoFactorEnabled"
                class="mt-0.5 size-4 shrink-0 text-success"
                aria-hidden="true"
            />
            <ShieldOff
                v-else
                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <p>
                <span class="font-semibold">{{
                    twoFactorEnabled ? t('On') : t('Off')
                }}</span>
                ·
                {{
                    twoFactorEnabled
                        ? t(
                              'When you sign in, we also ask for the 6-digit code from your authenticator app.',
                          )
                        : t(
                              'Turn it on to also ask for a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator) when you sign in.',
                          )
                }}
            </p>
        </div>

        <div v-if="!twoFactorEnabled" class="flex flex-wrap gap-2">
            <Button v-if="hasSetupData" @click="setupOpen = true">
                <ShieldCheck aria-hidden="true" />{{ t('Continue setup') }}
            </Button>
            <Form
                v-else
                v-bind="enable.form()"
                #default="{ processing }"
                @success="setupOpen = true"
            >
                <Button type="submit" :disabled="processing">
                    <Spinner v-if="processing" />
                    <ShieldCheck v-else aria-hidden="true" />
                    {{ t('Turn on two-factor authentication') }}
                </Button>
            </Form>
        </div>

        <template v-else>
            <div class="rounded-xl border border-border p-4">
                <p class="flex items-center gap-2 text-sm font-semibold">
                    <LockKeyhole class="size-4" aria-hidden="true" />
                    {{ t('Recovery codes') }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'If you lose your phone, each recovery code lets you sign in once. Keep them somewhere safe and private.',
                        )
                    }}
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Button variant="outline" @click="toggleCodes">
                        <component
                            :is="codesVisible ? EyeOff : Eye"
                            aria-hidden="true"
                        />
                        {{
                            codesVisible
                                ? t('Hide recovery codes')
                                : t('Show recovery codes')
                        }}
                    </Button>
                    <Form
                        v-if="codesVisible && recoveryCodesList.length"
                        v-bind="regenerateRecoveryCodes.form()"
                        :options="{ preserveScroll: true }"
                        #default="{ processing }"
                        @success="fetchRecoveryCodes"
                    >
                        <Button
                            variant="secondary"
                            type="submit"
                            :disabled="processing"
                        >
                            <RefreshCw aria-hidden="true" />
                            {{ t('Create new codes') }}
                        </Button>
                    </Form>
                </div>
                <div v-if="codesVisible" class="mt-3 grid gap-2">
                    <ul
                        v-if="errors.length"
                        class="text-sm text-vermilion"
                        role="alert"
                    >
                        <li v-for="error in errors" :key="error">
                            {{ t(error) }}
                        </li>
                    </ul>
                    <div
                        v-else
                        class="grid grid-cols-2 gap-1 rounded-lg bg-muted p-4 font-mono text-sm"
                    >
                        <template v-if="recoveryCodesList.length">
                            <span
                                v-for="recovery in recoveryCodesList"
                                :key="recovery"
                                >{{ recovery }}</span
                            >
                        </template>
                        <span
                            v-for="n in 8"
                            v-else
                            :key="n"
                            class="h-4 animate-pulse rounded bg-muted-foreground/20"
                        />
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'Each code works once. Creating new codes stops the old ones working.',
                            )
                        }}
                    </p>
                </div>
            </div>

            <div>
                <Button
                    type="button"
                    variant="ghost"
                    class="text-vermilion"
                    :disabled="disabling"
                    @click="confirmDisable"
                >
                    <Spinner v-if="disabling" />
                    {{ t('Turn off two-factor authentication') }}
                </Button>
            </div>
        </template>

        <Dialog v-model:open="setupOpen">
            <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        verifying
                            ? t('Enter the code from your app')
                            : t('Set up your authenticator app')
                    }}</DialogTitle>
                    <DialogDescription>{{
                        verifying
                            ? t(
                                  'Type the 6-digit code your authenticator app shows for Temple Astro.',
                              )
                            : t(
                                  'Open your authenticator app, add an account and scan this QR code. If you cannot scan, type the setup key instead.',
                              )
                    }}</DialogDescription>
                </DialogHeader>

                <div v-if="!verifying" class="grid gap-4">
                    <ul
                        v-if="errors.length"
                        class="text-sm text-vermilion"
                        role="alert"
                    >
                        <li v-for="error in errors" :key="error">
                            {{ t(error) }}
                        </li>
                    </ul>
                    <template v-else>
                        <div
                            class="mx-auto grid aspect-square w-56 place-items-center overflow-hidden rounded-xl border border-border bg-white p-3"
                        >
                            <Spinner v-if="!qrCodeSvg" class="size-6" />
                            <div
                                v-else
                                class="flex size-full items-center justify-center [&_svg]:size-full"
                                :aria-label="
                                    t('QR code for your authenticator app')
                                "
                                role="img"
                                v-html="qrCodeSvg"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <p class="text-xs text-muted-foreground">
                                {{ t('Setup key') }}
                            </p>
                            <div
                                class="flex items-stretch overflow-hidden rounded-xl border border-border"
                            >
                                <input
                                    type="text"
                                    readonly
                                    :value="manualSetupKey ?? ''"
                                    :aria-label="t('Setup key')"
                                    class="min-w-0 flex-1 bg-background p-2.5 font-mono text-sm"
                                />
                                <button
                                    type="button"
                                    class="border-l border-border px-3 hover:bg-muted"
                                    :aria-label="t('Copy')"
                                    @click="copy(manualSetupKey || '')"
                                >
                                    <Check
                                        v-if="copied"
                                        class="size-4 text-success"
                                        aria-hidden="true"
                                    />
                                    <Copy
                                        v-else
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                        </div>
                        <Button class="w-full" @click="nextStep">{{
                            requiresConfirmation ? t('Next') : t('Done')
                        }}</Button>
                    </template>
                </div>

                <Form
                    v-else
                    v-bind="confirmRoute.form()"
                    error-bag="confirmTwoFactorAuthentication"
                    reset-on-error
                    #default="{ errors: formErrors, processing }"
                    @finish="code = ''"
                    @success="setupOpen = false"
                >
                    <input type="hidden" name="code" :value="code" />
                    <div
                        ref="otpContainer"
                        class="grid justify-items-center gap-3 py-2"
                    >
                        <InputOTP
                            id="partner-otp"
                            v-model="code"
                            :maxlength="6"
                            :disabled="processing"
                            autofocus
                        >
                            <InputOTPGroup>
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                        <InputError
                            :message="
                                formErrors?.code
                                    ? t(formErrors.code)
                                    : undefined
                            "
                        />
                    </div>
                    <div class="mt-2 flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="flex-1"
                            :disabled="processing"
                            @click="verifying = false"
                            >{{ t('Back') }}</Button
                        >
                        <Button
                            type="submit"
                            class="flex-1"
                            :disabled="processing || code.length < 6"
                        >
                            <Spinner v-if="processing" />
                            {{ t('Confirm') }}
                        </Button>
                    </div>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
