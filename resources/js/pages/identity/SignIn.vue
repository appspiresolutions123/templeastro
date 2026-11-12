<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarCheck2,
    KeyRound,
    LockKeyhole,
    Mail,
    ShieldCheck,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import FieldError from '@/components/account/FieldError.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/composables/useTrans';
import { store } from '@/routes/sign-in';

const props = defineProps<{
    email: string;
    returnPath: string | null;
    returnsToBooking: boolean;
    retryAfter: number;
}>();

const { t } = useTrans();

const form = useForm({ email: props.email, return: props.returnPath ?? '' });

const remaining = ref(props.retryAfter);
let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    timer = setInterval(() => {
        if (remaining.value > 0) {
            remaining.value--;
        }
    }, 1000);
});

onBeforeUnmount(() => clearInterval(timer));

watch(
    () => props.retryAfter,
    (value) => {
        remaining.value = value;
    },
);

const submit = () => {
    form.post(store.url(), { preserveScroll: true });
};

const benefits = computed(() => [
    {
        icon: KeyRound,
        title: t('No password to remember'),
        body: t('We email you a 6-digit code each time you sign in.'),
    },
    {
        icon: CalendarCheck2,
        title: t('All your bookings in one place'),
        body: t(
            'Track requests, offers, payments and receipts for poojas, astrology and Vastu.',
        ),
    },
    {
        icon: LockKeyhole,
        title: t('Private by default'),
        body: t(
            'Birth details and floor plans are visible only to you and the people serving your booking.',
        ),
    },
]);
</script>

<template>
    <Head :title="t('Sign in')">
        <meta name="robots" content="noindex" />
    </Head>

    <section class="relative overflow-hidden">
        <div
            class="pointer-events-none absolute inset-0 bg-aurora"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute inset-0 bg-grid opacity-50"
            aria-hidden="true"
        />
        <div
            class="relative container-page grid items-center gap-10 py-12 sm:py-16 lg:grid-cols-[1fr_28rem] lg:gap-16 lg:py-24"
        >
            <div class="order-2 lg:order-1">
                <p
                    class="mb-3 inline-flex items-center gap-2 rounded-full border border-gold/30 bg-gold/10 px-3 py-1 text-xs font-semibold tracking-wide text-gold"
                >
                    <ShieldCheck class="size-3.5" aria-hidden="true" />
                    {{ t('Secure email sign-in') }}
                </p>
                <h2
                    class="text-3xl font-bold tracking-tight text-balance sm:text-4xl"
                >
                    {{ t('Your devotional services,') }}
                    <span class="text-gradient">{{
                        t('organised and private')
                    }}</span>
                </h2>
                <p class="mt-3 max-w-xl text-muted-foreground">
                    {{
                        t(
                            'Browsing never needs an account. Sign in when you are ready to submit a request, pay an offer or check a booking.',
                        )
                    }}
                </p>
                <ul
                    class="mt-8 grid gap-4 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3"
                >
                    <li
                        v-for="item in benefits"
                        :key="item.title"
                        class="rounded-2xl border border-border bg-card/70 p-4 backdrop-blur"
                    >
                        <component
                            :is="item.icon"
                            class="mb-3 size-5 text-gold"
                            aria-hidden="true"
                        />
                        <p class="font-semibold">{{ item.title }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ item.body }}
                        </p>
                    </li>
                </ul>
            </div>

            <div class="order-1 lg:order-2">
                <div
                    class="rounded-3xl border border-border bg-card p-6 shadow-xl shadow-primary/5 sm:p-8"
                >
                    <span
                        class="mb-5 grid size-12 place-items-center rounded-2xl bg-gradient-to-br from-primary/30 to-vermilion/20 ring-1 ring-primary/30"
                    >
                        <Mail class="size-5 text-gold" aria-hidden="true" />
                    </span>
                    <h1 class="text-2xl font-bold tracking-tight">
                        {{ t('Sign in or create an account') }}
                    </h1>
                    <p class="mt-2 text-sm text-muted-foreground">
                        {{
                            t(
                                "Enter your email and we'll send a 6-digit code — no password needed. New here? The same code creates your account.",
                            )
                        }}
                    </p>

                    <InfoCallout
                        v-if="returnsToBooking"
                        tone="gold"
                        class="mt-5"
                    >
                        {{
                            t(
                                'Your booking details are saved. After you verify your email you will return to finish your request.',
                            )
                        }}
                    </InfoCallout>

                    <form
                        class="mt-6 space-y-5"
                        novalidate
                        @submit.prevent="submit"
                    >
                        <div>
                            <Label for="email" class="mb-1.5">{{
                                t('Email address')
                            }}</Label>
                            <Input
                                id="email"
                                v-model="form.email"
                                type="email"
                                @input="form.clearErrors('email')"
                                name="email"
                                autocomplete="email"
                                inputmode="email"
                                required
                                autofocus
                                class="h-11 rounded-xl"
                                :aria-invalid="!!form.errors.email || undefined"
                                :aria-describedby="
                                    form.errors.email
                                        ? 'email-error email-help'
                                        : 'email-help'
                                "
                            />
                            <p
                                id="email-help"
                                class="mt-1.5 text-xs text-muted-foreground"
                            >
                                {{
                                    t(
                                        'We use it only for sign-in codes and notices about your bookings.',
                                    )
                                }}
                            </p>
                            <FieldError
                                id="email-error"
                                :message="form.errors.email"
                            />
                            <p
                                v-if="remaining > 0 && form.errors.email"
                                class="mt-1 text-xs text-muted-foreground"
                                aria-live="polite"
                            >
                                {{
                                    t(
                                        'You can ask again in :seconds seconds.',
                                        { seconds: remaining },
                                    )
                                }}
                            </p>
                        </div>

                        <Button
                            type="submit"
                            class="h-11 w-full rounded-xl text-base"
                            :disabled="form.processing"
                        >
                            <Spinner v-if="form.processing" />
                            {{ t('Email me a code') }}
                            <ArrowRight
                                v-if="!form.processing"
                                class="size-4"
                                aria-hidden="true"
                            />
                        </Button>
                    </form>

                    <p
                        class="mt-6 border-t border-border pt-5 text-xs text-muted-foreground"
                    >
                        {{
                            t(
                                'By continuing you agree to receive a one-time code by email. You accept the terms when you submit your first booking.',
                            )
                        }}
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
