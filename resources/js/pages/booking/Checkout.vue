<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertOctagon,
    CalendarClock,
    CheckCircle2,
    Clock4,
    CreditCard,
    Hourglass,
    Languages,
    Lock,
    MonitorSmartphone,
    PauseCircle,
    ShieldCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import ProviderCard from '@/components/cards/ProviderCard.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import ModeChip from '@/components/site/ModeChip.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import PolicyTiers from '@/components/services/PolicyTiers.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    returnMethod as checkoutReturn,
    store as checkoutStore,
} from '@/routes/checkout';
import type { PaymentSummary, QuoteSummary } from '@/types/domain';
import type {
    CheckoutBooking,
    CheckoutState,
    PolicySummary,
} from '@/types/services';

const props = defineProps<{
    booking: CheckoutBooking;
    quote: QuoteSummary | null;
    policy: PolicySummary | null;
    payment: PaymentSummary | null;
    state: CheckoutState;
    paidCheckoutEnabled: boolean;
    localeCheckoutEnabled: boolean;
    englishCheckoutUrl: string;
}>();

const page = usePage();
const { t } = useTrans();
const { appointment, dateTime, zoneLabel } = useFormat();

const form = useForm({
    quote_id: props.quote?.id ?? 0,
    accept: props.state === 'awaiting_payment' || props.state === 'pending',
});

const domainError = computed(
    () => (form.errors as Record<string, string | undefined>).domain,
);

const canPay = computed(
    () =>
        ['offer', 'awaiting_payment', 'pending'].includes(props.state) &&
        props.paidCheckoutEnabled &&
        props.localeCheckoutEnabled,
);

function pay() {
    form.post(checkoutStore.url({ bookingId: props.booking.id }), {
        preserveScroll: 'errors',
    });
}

const supportUrl = computed(() =>
    localePath(page.props.locale, '/account/support'),
);
const returnUrl = computed(() =>
    checkoutReturn.url({ bookingId: props.booking.id }),
);
</script>

<template>
    <Head
        :title="
            t('Review and pay · :reference', { reference: booking.reference })
        "
    >
        <meta name="robots" content="noindex" />
    </Head>

    <section class="relative overflow-hidden border-b border-border/60">
        <div
            class="pointer-events-none absolute inset-0 opacity-70 bg-aurora"
            aria-hidden="true"
        />
        <div class="relative container-page flex flex-col gap-3 py-8">
            <Link
                :href="booking.account_url"
                class="text-sm text-muted-foreground hover:text-foreground"
                >←
                {{
                    t('Back to booking :reference', {
                        reference: booking.reference,
                    })
                }}</Link
            >
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                    {{ t('Review your offer and pay') }}
                </h1>
                <StatusBadge
                    :tone="booking.tone"
                    :label="booking.status_label"
                />
            </div>
            <p class="text-muted-foreground">
                {{ booking.service.title }} ·
                {{
                    t('Reference :reference', { reference: booking.reference })
                }}
            </p>
        </div>
    </section>

    <div class="container-page py-8">
        <div class="mx-auto flex max-w-5xl flex-col gap-6">
            <InfoCallout
                v-if="state === 'paid'"
                tone="success"
                :title="t('Payment received')"
            >
                {{ t('This booking is paid. Please do not pay again.') }}
                <Link :href="booking.account_url">{{
                    t('View your booking')
                }}</Link>
            </InfoCallout>
            <InfoCallout
                v-else-if="state === 'needs_resolution'"
                tone="danger"
                :title="t('Payment received — we are resolving your booking')"
            >
                {{
                    t(
                        'Your payment was captured but the reserved time was no longer available. Our team will contact you to rebook or refund in full. Please do not pay again.',
                    )
                }}
                <Link :href="supportUrl">{{ t('Contact support') }}</Link>
            </InfoCallout>
            <InfoCallout
                v-else-if="state === 'expired'"
                tone="warning"
                :title="t('This offer has expired')"
            >
                {{
                    t(
                        'No charge was made. Our team will send a refreshed offer — you will see it in your booking.',
                    )
                }}
                <Link :href="booking.account_url">{{
                    t('View your booking')
                }}</Link>
            </InfoCallout>
            <InfoCallout
                v-else-if="state === 'not_due'"
                tone="info"
                :title="t('No payment is due right now')"
            >
                {{ t('Payment opens only after you receive an exact offer.') }}
                <Link :href="booking.account_url">{{
                    t('View your booking')
                }}</Link>
            </InfoCallout>
            <InfoCallout
                v-else-if="state === 'pending'"
                tone="warning"
                :title="t('A payment is already in progress')"
            >
                {{
                    t(
                        'We are waiting for the payment provider to confirm. Please do not pay twice. You can resume the same payment or check its status.',
                    )
                }}
                <Link :href="returnUrl">{{ t('Check payment status') }}</Link>
            </InfoCallout>
            <InfoCallout
                v-if="
                    payment?.status === 'failed' && state === 'awaiting_payment'
                "
                tone="danger"
                :title="t('Your last payment attempt failed')"
            >
                {{ payment.failure_reason ?? t('Payment was declined.') }}
                {{ t('No money was taken. You can try again.') }}
            </InfoCallout>
            <InfoCallout
                v-if="
                    !paidCheckoutEnabled &&
                    ['offer', 'awaiting_payment', 'pending'].includes(state)
                "
                tone="warning"
                :title="t('Online payment is paused')"
            >
                <span class="inline-flex items-start gap-2"
                    ><PauseCircle
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />{{
                        t(
                            'Payments are temporarily switched off while our finance team completes checks. Your offer is safe and you have not been charged. We will notify you when you can pay.',
                        )
                    }}</span
                >
            </InfoCallout>
            <InfoCallout
                v-else-if="
                    !localeCheckoutEnabled &&
                    ['offer', 'awaiting_payment', 'pending'].includes(state)
                "
                tone="info"
                :title="t('Checkout is available in English')"
            >
                <span class="inline-flex items-start gap-2"
                    ><Languages
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />{{
                        t(
                            'The payment and consent text in this language is still being reviewed.',
                        )
                    }}</span
                >
                <a :href="englishCheckoutUrl">{{ t('Continue in English') }}</a>
            </InfoCallout>

            <div
                v-if="quote"
                class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_340px]"
            >
                <div class="flex min-w-0 flex-col gap-5">
                    <section
                        class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-5"
                    >
                        <h2 class="font-semibold">
                            {{
                                t('Exact offer v:version', {
                                    version: quote.version,
                                })
                            }}
                        </h2>
                        <dl
                            class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2"
                        >
                            <div class="flex items-start gap-3">
                                <CalendarClock
                                    class="mt-0.5 size-4 text-gold"
                                    aria-hidden="true"
                                />
                                <div>
                                    <dt class="text-muted-foreground">
                                        {{ t('Appointment') }}
                                    </dt>
                                    <dd class="font-medium">
                                        {{
                                            appointment(
                                                quote.starts_at,
                                                booking.timezone,
                                            )
                                        }}
                                    </dd>
                                </div>
                            </div>
                            <div
                                v-if="quote.mode ?? booking.mode"
                                class="flex items-start gap-3"
                            >
                                <MonitorSmartphone
                                    class="mt-0.5 size-4 text-gold"
                                    aria-hidden="true"
                                />
                                <div>
                                    <dt class="text-muted-foreground">
                                        {{ t('Mode') }}
                                    </dt>
                                    <dd class="mt-0.5">
                                        <ModeChip
                                            :mode="
                                                (quote.mode ?? booking.mode)!
                                            "
                                        />
                                    </dd>
                                </div>
                            </div>
                            <div class="flex items-start gap-3 sm:col-span-2">
                                <Hourglass
                                    class="mt-0.5 size-4 text-gold"
                                    aria-hidden="true"
                                />
                                <div>
                                    <dt class="text-muted-foreground">
                                        {{ t('Offer valid until') }}
                                    </dt>
                                    <dd class="font-medium">
                                        {{
                                            dateTime(
                                                quote.expires_at,
                                                booking.timezone,
                                            )
                                        }}
                                        {{ zoneLabel(booking.timezone) }}
                                    </dd>
                                </div>
                            </div>
                        </dl>
                        <ProviderCard
                            v-if="quote.provider"
                            :provider="quote.provider"
                        />
                        <p class="text-xs text-muted-foreground">
                            {{
                                t(
                                    'This is the provider confirmed by operations for your booking.',
                                )
                            }}
                        </p>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-5"
                    >
                        <h2 class="font-semibold">
                            {{ t('Price breakdown') }}
                        </h2>
                        <table class="w-full text-sm">
                            <caption class="sr-only">
                                {{
                                    t('Itemised offer')
                                }}
                            </caption>
                            <tbody class="divide-y divide-border/70">
                                <tr
                                    v-for="line in quote.lines"
                                    :key="line.label"
                                >
                                    <th
                                        scope="row"
                                        class="py-2.5 text-left font-normal text-muted-foreground"
                                    >
                                        {{ t(line.label) }}
                                    </th>
                                    <td class="py-2.5 text-right font-medium">
                                        {{ line.formatted }}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-border">
                                    <th
                                        scope="row"
                                        class="pt-3 text-left text-base font-semibold"
                                    >
                                        {{ t('Total payable') }}
                                    </th>
                                    <td
                                        class="pt-3 text-right text-xl font-bold"
                                    >
                                        {{ quote.total }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                        <p
                            v-if="quote.notes"
                            class="rounded-xl bg-muted/50 p-3 text-sm"
                        >
                            {{ quote.notes }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                t(
                                    'The amount comes from this offer and cannot change at the payment step.',
                                )
                            }}
                        </p>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-5"
                    >
                        <h2 class="font-semibold">
                            {{ t('Cancellation & refunds') }}
                        </h2>
                        <PolicyTiers :policy="policy" />
                    </section>
                </div>

                <aside class="lg:sticky lg:top-32 lg:self-start">
                    <form
                        class="ring-gradient flex flex-col gap-4 rounded-2xl border border-border bg-card p-5"
                        novalidate
                        @submit.prevent="pay"
                    >
                        <div>
                            <p
                                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                {{ t('Total payable') }}
                            </p>
                            <p class="text-3xl font-bold">{{ quote.total }}</p>
                        </div>

                        <template v-if="state === 'offer'">
                            <label
                                id="field-accept"
                                class="flex cursor-pointer items-start gap-3 text-sm"
                            >
                                <input
                                    v-model="form.accept"
                                    type="checkbox"
                                    class="mt-0.5 size-4 shrink-0 accent-primary"
                                    :disabled="!canPay"
                                    :aria-invalid="
                                        !!form.errors.accept || undefined
                                    "
                                />
                                <span>{{
                                    policy
                                        ? t(
                                              'I accept this offer and the cancellation policy v:version.',
                                              { version: policy.version },
                                          )
                                        : t(
                                              'I accept this offer and its cancellation terms.',
                                          )
                                }}</span>
                            </label>
                            <p
                                v-if="form.errors.accept"
                                class="-mt-2 text-sm font-medium text-vermilion"
                            >
                                {{ form.errors.accept }}
                            </p>
                        </template>
                        <p
                            v-else-if="
                                state === 'awaiting_payment' ||
                                state === 'pending'
                            "
                            class="flex items-start gap-2 text-sm text-muted-foreground"
                        >
                            <CheckCircle2
                                class="mt-0.5 size-4 shrink-0 text-success"
                                aria-hidden="true"
                            />
                            {{
                                t(
                                    'You accepted offer v:version and its cancellation policy.',
                                    { version: quote.version },
                                )
                            }}
                        </p>

                        <p
                            v-if="domainError"
                            class="text-sm font-medium text-vermilion"
                            role="alert"
                        >
                            {{ domainError }}
                        </p>

                        <Button
                            v-if="canPay"
                            type="submit"
                            size="lg"
                            class="h-12 w-full"
                            :disabled="
                                form.processing ||
                                (state === 'offer' && !form.accept)
                            "
                        >
                            <Lock class="size-4" aria-hidden="true" />
                            {{
                                state === 'pending'
                                    ? t('Resume secure payment')
                                    : state === 'offer'
                                      ? t('Accept & pay securely')
                                      : t('Pay securely')
                            }}
                        </Button>
                        <Button
                            v-else-if="
                                state === 'paid' ||
                                state === 'needs_resolution' ||
                                state === 'expired' ||
                                state === 'not_due'
                            "
                            as-child
                            variant="outline"
                            class="h-11"
                        >
                            <Link :href="booking.account_url">{{
                                t('View your booking')
                            }}</Link>
                        </Button>

                        <ul
                            class="flex flex-col gap-2 text-xs text-muted-foreground"
                        >
                            <li class="flex items-start gap-2">
                                <CreditCard
                                    class="mt-0.5 size-3.5 shrink-0"
                                    aria-hidden="true"
                                />{{
                                    t(
                                        'You will pay on our payment partner’s secure page. Temple Astro never sees your card number or UPI PIN.',
                                    )
                                }}
                            </li>
                            <li class="flex items-start gap-2">
                                <Clock4
                                    class="mt-0.5 size-3.5 shrink-0"
                                    aria-hidden="true"
                                />{{
                                    t(
                                        'Your time is held for 10 minutes while you pay.',
                                    )
                                }}
                            </li>
                            <li class="flex items-start gap-2">
                                <ShieldCheck
                                    class="mt-0.5 size-3.5 shrink-0"
                                    aria-hidden="true"
                                />{{
                                    t(
                                        'Your booking is confirmed only after the payment provider verifies the payment with us.',
                                    )
                                }}
                            </li>
                        </ul>
                    </form>
                </aside>
            </div>

            <div
                v-else-if="state !== 'paid' && state !== 'needs_resolution'"
                class="flex flex-col items-center gap-3 rounded-2xl border border-dashed border-border p-10 text-center"
            >
                <AlertOctagon class="size-6 text-gold" aria-hidden="true" />
                <p class="font-semibold">
                    {{ t('There is no offer to pay yet') }}
                </p>
                <p class="max-w-md text-sm text-muted-foreground">
                    {{
                        t('We will notify you when your exact offer is ready.')
                    }}
                </p>
                <Button as-child variant="outline"
                    ><Link :href="booking.account_url">{{
                        t('View your booking')
                    }}</Link></Button
                >
            </div>
        </div>
    </div>
</template>
