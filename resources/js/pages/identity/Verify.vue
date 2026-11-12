<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Clock, MailCheck, RotateCw, Terminal } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FieldError from '@/components/account/FieldError.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { signIn } from '@/routes';
import { resend, store } from '@/routes/verify';

const props = defineProps<{
    maskedEmail: string;
    expiresAt: string;
    resendAvailableAt: string;
    ttlMinutes: number;
    maxAttempts: number;
    errorCode: string | null;
    staffSignInUrl: string;
}>();

const { t, locale } = useTrans();
const page = usePage();

const form = useForm({ code: '' });
const resending = ref(false);
const now = ref(Date.now());
let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 1000);
});

onBeforeUnmount(() => clearInterval(timer));

const secondsUntil = (iso: string) =>
    Math.max(0, Math.ceil((new Date(iso).getTime() - now.value) / 1000));

const expiresIn = computed(() => secondsUntil(props.expiresAt));
const resendIn = computed(() => secondsUntil(props.resendAvailableAt));
const expired = computed(
    () =>
        expiresIn.value === 0 ||
        props.errorCode === 'CODE_EXPIRED' ||
        props.errorCode === 'CODE_LOCKED',
);

const mmss = (total: number) =>
    `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;

const resendError = computed(
    () => (page.props.errors as Record<string, string>)?.resend,
);
const devCode = computed(() => page.props.devLoginCode as string | null);

watch(
    () => form.code,
    (value) => {
        if (value.length === 6 && !form.processing) {
            submit();
        }
    },
);

function submit() {
    form.post(store.url(), {
        // Keep the place only when the code is wrong; a signed-in landing page starts at the top.
        preserveScroll: 'errors',
        onError: () => form.reset('code'),
    });
}

function requestNewCode() {
    resending.value = true;
    router.post(
        resend.url(),
        {},
        {
            preserveScroll: true,
            onFinish: () => (resending.value = false),
            onSuccess: () => form.reset('code'),
        },
    );
}
</script>

<template>
    <Head :title="t('Enter your code')">
        <meta name="robots" content="noindex" />
    </Head>

    <section class="relative overflow-hidden">
        <div
            class="pointer-events-none absolute inset-0 bg-aurora"
            aria-hidden="true"
        />
        <div class="relative container-page flex justify-center py-12 sm:py-20">
            <div
                class="w-full max-w-md rounded-3xl border border-border bg-card p-6 shadow-xl shadow-primary/5 sm:p-8"
            >
                <Link
                    :href="signIn.url()"
                    class="mb-5 inline-flex min-h-11 items-center gap-1.5 rounded text-sm text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <ArrowLeft class="size-4" aria-hidden="true" />
                    {{ t('Use a different email') }}
                </Link>
                <span
                    class="mb-5 grid size-12 place-items-center rounded-2xl bg-gradient-to-br from-primary/30 to-vermilion/20 ring-1 ring-primary/30"
                >
                    <MailCheck class="size-5 text-gold" aria-hidden="true" />
                </span>
                <h1 class="text-2xl font-bold tracking-tight">
                    {{ t('Check your email') }}
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{
                        t(
                            'If :email can receive mail, a 6-digit code is on its way. It works once and expires in :minutes minutes.',
                            { email: maskedEmail, minutes: ttlMinutes },
                        )
                    }}
                </p>

                <div
                    v-if="devCode"
                    class="mt-5 flex items-start gap-3 rounded-xl border border-dashed border-warning/50 bg-warning/8 p-3 text-sm"
                    role="note"
                >
                    <Terminal
                        class="mt-0.5 size-4 shrink-0 text-warning"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-semibold">{{ t('Local dev code') }}</p>
                        <p class="text-muted-foreground">
                            {{
                                t(
                                    'Shown only in the local environment instead of real email:',
                                )
                            }}
                            <span
                                class="font-mono text-base font-bold tracking-widest text-foreground"
                                >{{ devCode }}</span
                            >
                        </p>
                    </div>
                </div>

                <form
                    class="mt-6 space-y-4"
                    novalidate
                    @submit.prevent="submit"
                >
                    <div>
                        <Label for="otp" class="mb-2">{{
                            t('6-digit code')
                        }}</Label>
                        <InputOTP
                            id="otp"
                            v-model="form.code"
                            :maxlength="6"
                            :disabled="form.processing || expired"
                            autocomplete="one-time-code"
                            inputmode="numeric"
                            pattern="^[0-9]*$"
                            autofocus
                            :aria-invalid="!!form.errors.code || undefined"
                            aria-describedby="otp-help otp-error"
                        >
                            <InputOTPGroup
                                class="w-full justify-between gap-2 sm:justify-start"
                            >
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                    class="size-12 rounded-xl border text-xl font-semibold first:rounded-xl last:rounded-xl"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                        <p
                            id="otp-help"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            {{
                                t(
                                    'You can paste the code. After :attempts wrong tries the code stops working.',
                                    { attempts: maxAttempts },
                                )
                            }}
                        </p>
                        <FieldError
                            id="otp-error"
                            :message="form.errors.code"
                        />
                    </div>

                    <p
                        class="flex items-center gap-2 text-sm"
                        :class="
                            expired ? 'text-vermilion' : 'text-muted-foreground'
                        "
                        aria-live="polite"
                    >
                        <Clock class="size-4" aria-hidden="true" />
                        <span v-if="!expired">{{
                            t('Code expires in :time', {
                                time: mmss(expiresIn),
                            })
                        }}</span>
                        <span v-else>{{
                            t(
                                'This code can no longer be used. Request a new one below.',
                            )
                        }}</span>
                    </p>

                    <Button
                        type="submit"
                        class="h-11 w-full rounded-xl text-base"
                        :disabled="
                            form.processing || form.code.length < 6 || expired
                        "
                    >
                        <Spinner v-if="form.processing" />
                        {{ t('Verify and continue') }}
                    </Button>
                </form>

                <div class="mt-5 rounded-2xl bg-muted/50 p-4 text-sm">
                    <p class="font-medium">{{ t("Didn't get it?") }}</p>
                    <p class="mt-1 text-muted-foreground">
                        {{
                            t(
                                'Check spam or promotions folders. Codes can take a minute to arrive.',
                            )
                        }}
                    </p>
                    <Button
                        variant="outline"
                        class="mt-3 h-11 w-full rounded-xl"
                        :disabled="resendIn > 0 || resending"
                        :aria-describedby="
                            resendError ? 'resend-error' : undefined
                        "
                        @click="requestNewCode"
                    >
                        <Spinner v-if="resending" />
                        <RotateCw v-else class="size-4" aria-hidden="true" />
                        <span v-if="resendIn > 0">{{
                            t('Send a new code in :seconds s', {
                                seconds: resendIn,
                            })
                        }}</span>
                        <span v-else>{{ t('Send a new code') }}</span>
                    </Button>
                    <FieldError id="resend-error" :message="resendError" />
                </div>

                <InfoCallout tone="info" class="mt-5">
                    {{
                        t(
                            'Lost access to this email? Contact support — we verify ownership before changing any account.',
                        )
                    }}
                    <Link :href="localePath(locale, '/contact')">{{
                        t('Contact support')
                    }}</Link>
                </InfoCallout>

                <p class="mt-4 text-xs text-muted-foreground">
                    {{ t('Temple Astro staff sign in through the') }}
                    <a
                        :href="staffSignInUrl"
                        class="font-medium text-foreground underline underline-offset-4"
                        >{{ t('staff console') }}</a
                    >.
                </p>
            </div>
        </div>
    </section>
</template>
