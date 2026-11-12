<script setup lang="ts">
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import {
    AlertTriangle,
    BellRing,
    CalendarPlus,
    CheckCircle2,
    CircleX,
    LifeBuoy,
    Loader2,
    Printer,
    RefreshCw,
    Star,
    UserCheck,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { show as checkoutShow } from '@/routes/checkout';
import type { PaymentSummary } from '@/types/domain';
import type { CheckoutBooking, ReturnState } from '@/types/services';

const props = defineProps<{
    booking: CheckoutBooking;
    payment: PaymentSummary | null;
    state: ReturnState;
    checkedAt: string;
    canRetry: boolean;
}>();

const MAX_POLLS = 15;

const page = usePage();
const { t } = useTrans();
const { dateTime, zoneLabel, appointment } = useFormat();

const polls = ref(0);
const checking = ref(false);

const { start, stop } = usePoll(
    4000,
    {
        only: ['booking', 'payment', 'state', 'checkedAt', 'canRetry'],
        onFinish: () => {
            polls.value++;

            if (polls.value >= MAX_POLLS) {
                stop();
            }
        },
    },
    { autoStart: false },
);

onMounted(() => {
    if (props.state === 'pending') {
        start();
    }
});

watch(
    () => props.state,
    (state) => {
        if (state !== 'pending') {
            stop();
        }
    },
);

const pollingStopped = computed(
    () => props.state === 'pending' && polls.value >= MAX_POLLS,
);

function checkNow() {
    checking.value = true;
    router.reload({
        only: ['booking', 'payment', 'state', 'checkedAt', 'canRetry'],
        onFinish: () => (checking.value = false),
    });
}

const supportUrl = computed(() =>
    localePath(page.props.locale, '/account/support'),
);
/** After a verified payment: what the devotee can expect, step by step. */
const afterPayment = computed(() => [
    {
        icon: CheckCircle2,
        title: t('Booking confirmed'),
        body: t(
            'Details are in your account; we also send a confirmation message.',
        ),
    },
    {
        icon: BellRing,
        title: t('Reminders before the day'),
        body: t(
            'We remind you ahead of the appointment with anything to prepare.',
        ),
    },
    {
        icon: UserCheck,
        title:
            props.booking.mode === 'online' || props.booking.mode === 'phone'
                ? t('Join at the scheduled time')
                : t('Your provider arrives at the scheduled time'),
        body:
            props.booking.mode === 'online'
                ? t(
                      'The meeting link appears in your booking before the session.',
                  )
                : props.booking.mode === 'phone'
                  ? t('The provider calls the number you shared.')
                  : t(
                        'Keep your phone reachable in case they need directions.',
                    ),
    },
    {
        icon: Star,
        title: t('Share a verified review'),
        body: t('After it is completed, you can review it from your account.'),
    },
]);

const title = computed(
    () =>
        ({
            pending: t('Checking payment…'),
            success: t('Payment verified — booking confirmed'),
            failed: t('Payment not completed'),
            needs_resolution: t('Payment received — needs resolution'),
            none: t('No payment found'),
        })[props.state],
);
</script>

<template>
    <Head :title="title">
        <meta name="robots" content="noindex" />
    </Head>

    <section class="relative overflow-hidden">
        <div
            class="pointer-events-none absolute inset-0 bg-aurora"
            aria-hidden="true"
        />
        <div
            class="relative container-page flex min-h-[60vh] flex-col items-center justify-center py-14 text-center"
        >
            <div
                class="flex w-full max-w-xl flex-col items-center gap-5 rounded-3xl border border-border bg-card/80 p-6 shadow-xl glass sm:p-10"
                aria-live="polite"
            >
                <span
                    class="grid size-16 grid-cols-1 place-items-center rounded-2xl ring-1"
                    :class="{
                        'bg-primary/12 ring-primary/30':
                            state === 'pending' || state === 'none',
                        'bg-success/12 ring-success/30': state === 'success',
                        'bg-vermilion/12 ring-vermilion/30':
                            state === 'failed' || state === 'needs_resolution',
                    }"
                >
                    <Loader2
                        v-if="state === 'pending'"
                        class="size-8 animate-spin text-info"
                        aria-hidden="true"
                    />
                    <CheckCircle2
                        v-else-if="state === 'success'"
                        class="size-8 text-success"
                        aria-hidden="true"
                    />
                    <AlertTriangle
                        v-else-if="state === 'needs_resolution'"
                        class="size-8 text-vermilion"
                        aria-hidden="true"
                    />
                    <CircleX
                        v-else
                        class="size-8 text-vermilion"
                        aria-hidden="true"
                    />
                </span>

                <div class="flex flex-col gap-2">
                    <h1 class="text-2xl font-bold sm:text-3xl">{{ title }}</h1>
                    <p class="text-sm text-muted-foreground">
                        {{ booking.service.title }} ·
                        {{
                            t('Reference :reference', {
                                reference: booking.reference,
                            })
                        }}
                    </p>
                </div>

                <template v-if="state === 'pending'">
                    <p class="text-muted-foreground">
                        {{
                            t(
                                'We are waiting for the payment provider to confirm. This page updates by itself — you can also check now.',
                            )
                        }}
                    </p>
                    <p
                        class="rounded-xl border border-warning/35 bg-warning/8 p-3 text-sm font-medium"
                    >
                        {{ t('Please do not pay again while we check.') }}
                    </p>
                    <p
                        v-if="pollingStopped"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'It is taking longer than usual. Your account will update automatically once the provider confirms — no need to stay on this page.',
                            )
                        }}
                    </p>
                </template>

                <template v-else-if="state === 'success'">
                    <p class="text-muted-foreground">
                        {{
                            t(
                                'Your payment was verified by the payment provider and your booking is confirmed.',
                            )
                        }}
                    </p>
                    <p v-if="booking.scheduled_start" class="font-medium">
                        {{
                            appointment(
                                booking.scheduled_start,
                                booking.timezone,
                            )
                        }}
                    </p>
                    <section
                        class="w-full rounded-xl border border-border bg-background/40 p-4 text-left"
                        :aria-label="t('What happens next')"
                    >
                        <h2 class="text-sm font-semibold">
                            {{ t('What happens next') }}
                        </h2>
                        <ol class="mt-3 grid gap-3">
                            <li
                                v-for="(step, index) in afterPayment"
                                :key="step.title"
                                class="flex gap-3"
                            >
                                <span
                                    class="grid size-8 shrink-0 place-items-center rounded-full ring-1"
                                    :class="
                                        index === 0
                                            ? 'bg-success/15 text-success ring-success/40'
                                            : 'bg-muted text-gold ring-border'
                                    "
                                    aria-hidden="true"
                                >
                                    <component :is="step.icon" class="size-4" />
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium">{{
                                        step.title
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ step.body }}</span
                                    >
                                </span>
                            </li>
                        </ol>
                    </section>
                </template>

                <template v-else-if="state === 'failed'">
                    <p class="text-muted-foreground">
                        {{
                            payment?.failure_reason ??
                            t('The payment was not completed.')
                        }}
                        {{ t('No money was taken for this attempt.') }}
                    </p>
                    <p v-if="!canRetry" class="text-sm text-muted-foreground">
                        {{
                            t(
                                'This offer can no longer be paid. Our team will send a refreshed offer if needed.',
                            )
                        }}
                    </p>
                </template>

                <template v-else-if="state === 'needs_resolution'">
                    <p class="text-muted-foreground">
                        {{
                            t(
                                'Your payment was received, but the reserved time was no longer available. Our team has been alerted and will rebook with your consent or refund you in full. Please do not pay again.',
                            )
                        }}
                    </p>
                </template>

                <template v-else>
                    <p class="text-muted-foreground">
                        {{
                            t(
                                'We have no payment attempt for this booking yet.',
                            )
                        }}
                    </p>
                </template>

                <dl
                    v-if="payment"
                    class="grid w-full grid-cols-1 gap-2 rounded-xl bg-muted/40 p-4 text-left text-sm sm:grid-cols-2"
                >
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Payment reference') }}
                        </dt>
                        <dd class="font-mono text-xs font-medium break-all">
                            {{ payment.gateway_order_id ?? payment.id }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">{{ t('Amount') }}</dt>
                        <dd class="font-medium">{{ payment.amount }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">{{ t('Status') }}</dt>
                        <dd class="font-medium">
                            {{ t(payment.status_label) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Last checked') }}
                        </dt>
                        <dd class="font-medium">
                            {{ dateTime(checkedAt) }} {{ zoneLabel() }}
                        </dd>
                    </div>
                </dl>

                <div class="flex flex-wrap justify-center gap-3">
                    <Button
                        v-if="state === 'pending'"
                        variant="outline"
                        class="h-11"
                        :disabled="checking"
                        @click="checkNow"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="checking ? 'animate-spin' : ''"
                            aria-hidden="true"
                        />
                        {{ t('Check status') }}
                    </Button>
                    <Button
                        v-if="state === 'failed' && canRetry"
                        as-child
                        class="h-11"
                    >
                        <Link
                            :href="checkoutShow.url({ bookingId: booking.id })"
                            >{{ t('Try again') }}</Link
                        >
                    </Button>
                    <Button
                        as-child
                        :variant="state === 'success' ? 'default' : 'outline'"
                        class="h-11"
                    >
                        <Link :href="booking.account_url">{{
                            t('View your booking')
                        }}</Link>
                    </Button>
                    <Button
                        v-if="state === 'success' && booking.receipt_url"
                        as-child
                        variant="outline"
                        class="h-11"
                    >
                        <Link :href="booking.receipt_url"
                            ><Printer class="size-4" aria-hidden="true" />
                            {{ t('Receipt (print or save)') }}</Link
                        >
                    </Button>
                    <Button
                        v-if="state === 'success' && booking.calendar_url"
                        as-child
                        variant="outline"
                        class="h-11"
                    >
                        <a :href="booking.calendar_url" download
                            ><CalendarPlus class="size-4" aria-hidden="true" />
                            {{ t('Add to calendar') }}</a
                        >
                    </Button>
                    <Button
                        v-if="
                            state === 'needs_resolution' ||
                            state === 'failed' ||
                            pollingStopped
                        "
                        as-child
                        variant="ghost"
                        class="h-11"
                    >
                        <Link :href="supportUrl"
                            ><LifeBuoy class="size-4" aria-hidden="true" />
                            {{ t('Contact support') }}</Link
                        >
                    </Button>
                </div>

                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'This page shows the status we verified on our server. Returning from the payment page alone never confirms a booking.',
                        )
                    }}
                </p>
            </div>
        </div>
    </section>
</template>
