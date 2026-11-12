<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarClock,
    CheckCircle2,
    CircleAlert,
    Hourglass,
    MessageSquareText,
    RotateCcw,
    Sparkles,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { support as supportRoute } from '@/routes/account';
import { bookAgain, cancel, clarification } from '@/routes/account/bookings';
import { accept as acceptReschedule } from '@/routes/account/bookings/reschedule';
import type { BookingDetailProps } from '@/types/account';
import FieldError from './FieldError.vue';
import QuoteLines from './QuoteLines.vue';
import TextArea from './TextArea.vue';

const props =
    defineProps<
        Pick<
            BookingDetailProps,
            'booking' | 'offer' | 'rescheduleProposal' | 'actions'
        >
    >();

const { t, locale } = useTrans();
const { appointment, dateTime, relative } = useFormat();

const status = computed(() => props.booking.status);
const checkoutUrl = computed(() =>
    localePath(locale.value, `/checkout/${props.booking.id}`),
);
const supportUrl = computed(() =>
    supportRoute.url({}, { query: { booking: props.booking.id } }),
);

const reply = useForm({ message: '', version: props.booking.version });

const sendReply = () => {
    reply.version = props.booking.version;
    reply.post(clarification.url({ booking: props.booking.id }), {
        preserveScroll: true,
        onSuccess: () => reply.reset('message'),
    });
};

const accepting = ref(false);

const acceptProposal = () => {
    if (!props.rescheduleProposal) {
        return;
    }

    accepting.value = true;
    router.post(
        acceptReschedule.url({ booking: props.booking.id }),
        { quote_id: props.rescheduleProposal.id },
        { preserveScroll: true, onFinish: () => (accepting.value = false) },
    );
};

const terminalCopy = computed(
    () =>
        (
            {
                completed: t(
                    'This service is complete. If anything was not as promised, open a support case and we will review it.',
                ),
                cancelled: t(
                    'This booking was cancelled. Any refund and its status are shown under Payments and refunds.',
                ),
                withdrawn: t(
                    'You withdrew this request. You were not charged.',
                ),
                rejected: t(
                    'We could not offer this service for your request. You were not charged.',
                ),
                expired: t(
                    'The offer expired before payment, so nothing was charged. You can request the service again.',
                ),
                no_show: t(
                    'A no-show was recorded. If you think this is wrong, open a support case.',
                ),
            } as Record<string, string>
        )[status.value] ?? null,
);
</script>

<template>
    <section
        id="next-step"
        aria-labelledby="next-step-heading"
        class="scroll-mt-24"
    >
        <!-- Offer ready / payment due -->
        <div
            v-if="
                offer &&
                (status === 'offer_issued' || status === 'awaiting_payment')
            "
            class="rounded-2xl border border-gold/40 bg-card p-5 ring-1 ring-gold/20 sm:p-6"
        >
            <div class="mb-4 flex items-start gap-3">
                <Sparkles
                    class="mt-0.5 size-5 shrink-0 text-gold"
                    aria-hidden="true"
                />
                <div>
                    <h2 id="next-step-heading" class="text-lg font-semibold">
                        {{
                            status === 'awaiting_payment'
                                ? t('Payment due to confirm your booking')
                                : t('Your exact offer is ready')
                        }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t('Proposed time: :time', {
                                time: appointment(offer.starts_at),
                            })
                        }}
                        <template v-if="offer.provider">
                            · {{ offer.provider.name }}</template
                        >
                    </p>
                </div>
            </div>
            <QuoteLines :quote="offer" />
            <p v-if="offer.notes" class="mt-3 text-sm text-muted-foreground">
                {{ offer.notes }}
            </p>
            <div class="mt-4 space-y-3">
                <p
                    class="text-xs"
                    :class="
                        offer.is_expired
                            ? 'text-vermilion'
                            : 'text-muted-foreground'
                    "
                >
                    <template v-if="offer.is_expired">{{
                        t(
                            'This offer has expired. Our team can issue a fresh one — open a support case.',
                        )
                    }}</template>
                    <template v-else>{{
                        t('Offer valid until :time (:relative).', {
                            time: dateTime(offer.expires_at),
                            relative: relative(offer.expires_at),
                        })
                    }}</template>
                </p>
                <div
                    class="flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end"
                >
                    <Link
                        v-if="
                            actions.can_cancel &&
                            actions.cancel_mode === 'withdraw'
                        "
                        :href="cancel.url({ booking: booking.id })"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl px-3 text-sm font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        >{{ t('Decline offer') }}</Link
                    >
                    <Button
                        v-if="actions.can_pay"
                        as-child
                        class="h-11 rounded-xl bg-gold text-gold-foreground hover:bg-gold/90"
                    >
                        <Link :href="checkoutUrl">
                            {{
                                status === 'awaiting_payment'
                                    ? t('Complete payment')
                                    : t('Review offer and pay')
                            }}
                            <ArrowRight class="size-4" aria-hidden="true" />
                        </Link>
                    </Button>
                </div>
            </div>
        </div>

        <!-- Clarification -->
        <div
            v-else-if="status === 'awaiting_clarification'"
            class="rounded-2xl border border-gold/40 bg-card p-5 ring-1 ring-gold/20 sm:p-6"
        >
            <div class="mb-3 flex items-start gap-3">
                <MessageSquareText
                    class="mt-0.5 size-5 shrink-0 text-gold"
                    aria-hidden="true"
                />
                <div>
                    <h2 id="next-step-heading" class="text-lg font-semibold">
                        {{ t('Our team needs a detail from you') }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                'Reply below and your request goes straight back to review.',
                            )
                        }}
                    </p>
                </div>
            </div>
            <blockquote
                v-if="booking.clarification_request"
                class="mb-4 rounded-xl border-l-4 border-gold bg-gold/8 p-3 text-sm whitespace-pre-line"
            >
                {{ booking.clarification_request }}
            </blockquote>
            <form class="space-y-3" novalidate @submit.prevent="sendReply">
                <div>
                    <Label for="clarification" class="mb-1.5">{{
                        t('Your reply')
                    }}</Label>
                    <TextArea
                        id="clarification"
                        v-model="reply.message"
                        rows="4"
                        maxlength="2000"
                        :invalid="!!reply.errors.message"
                        :aria-describedby="
                            reply.errors.message
                                ? 'clarification-error clarification-help'
                                : 'clarification-help'
                        "
                    />
                    <p
                        id="clarification-help"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{
                            t(
                                'Please do not include payment card details. Your reply is visible to you and our booking team.',
                            )
                        }}
                    </p>
                    <FieldError
                        id="clarification-error"
                        :message="reply.errors.message"
                    />
                </div>
                <Button
                    type="submit"
                    class="h-11 rounded-xl"
                    :disabled="
                        reply.processing || reply.message.trim().length < 2
                    "
                >
                    <Spinner v-if="reply.processing" />
                    {{ t('Send details') }}
                </Button>
            </form>
        </div>

        <!-- Paid but needs resolution -->
        <InfoCallout
            v-else-if="status === 'paid_needs_resolution'"
            tone="danger"
            :title="t('Your payment arrived, but the time could not be held')"
        >
            <span id="next-step-heading" class="sr-only">{{
                t('Next step')
            }}</span>
            <p>
                {{
                    t(
                        'This booking is not confirmed yet. Your payment is safe and recorded. Our team will contact you to offer another time or a full refund — you will not be charged again.',
                    )
                }}
            </p>
            <p v-if="booking.exception_reason" class="mt-1">
                {{ booking.exception_reason }}
            </p>
            <p class="mt-2">
                <Link :href="supportUrl">{{
                    t('Message our team about this booking')
                }}</Link>
            </p>
        </InfoCallout>

        <!-- Reschedule -->
        <div
            v-else-if="status === 'reschedule_requested'"
            class="rounded-2xl border border-border bg-card p-5 sm:p-6"
        >
            <div class="mb-3 flex items-start gap-3">
                <CalendarClock
                    class="mt-0.5 size-5 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <div>
                    <h2 id="next-step-heading" class="text-lg font-semibold">
                        {{
                            rescheduleProposal
                                ? t('A new time is proposed')
                                : t('We are finding a new time')
                        }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                'Your original appointment stays reserved until you accept a replacement.',
                            )
                        }}
                    </p>
                </div>
            </div>
            <div v-if="rescheduleProposal" class="space-y-3">
                <dl
                    class="grid gap-3 rounded-xl border border-border bg-background/50 p-4 text-sm sm:grid-cols-2"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Current time') }}
                        </dt>
                        <dd class="font-medium">
                            {{
                                appointment(
                                    booking.scheduled_start,
                                    booking.timezone,
                                )
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Proposed time') }}
                        </dt>
                        <dd class="font-semibold text-gold">
                            {{
                                appointment(
                                    rescheduleProposal.starts_at,
                                    booking.timezone,
                                )
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="rescheduleProposal.provider"
                        class="sm:col-span-2"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Provider') }}
                        </dt>
                        <dd>{{ rescheduleProposal.provider.name }}</dd>
                    </div>
                </dl>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Same accepted price — no extra charge. Accept before :time.',
                            { time: dateTime(rescheduleProposal.expires_at) },
                        )
                    }}
                </p>
                <Button
                    class="h-11 rounded-xl"
                    :disabled="accepting || rescheduleProposal.is_expired"
                    @click="acceptProposal"
                >
                    <Spinner v-if="accepting" />
                    <CheckCircle2 v-else class="size-4" aria-hidden="true" />
                    {{ t('Accept the new time') }}
                </Button>
                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'If the new time is taken before you accept, your original booking is kept and we will tell you.',
                        )
                    }}
                </p>
            </div>
        </div>

        <!-- Under review -->
        <div
            v-else-if="status === 'submitted' || status === 'under_review'"
            class="flex items-start gap-3 rounded-2xl border border-border bg-card p-5"
        >
            <Hourglass
                class="mt-0.5 size-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div>
                <h2 id="next-step-heading" class="font-semibold">
                    {{ t('Our team is reviewing your request') }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'We confirm the provider, time and total price, then send you an exact offer — usually within 24 staffed hours. You pay nothing until you accept it.',
                        )
                    }}
                </p>
            </div>
        </div>

        <!-- Confirmed -->
        <div
            v-else-if="status === 'confirmed' || status === 'in_progress'"
            class="flex items-start gap-3 rounded-2xl border border-success/35 bg-success/8 p-5"
        >
            <CheckCircle2
                class="mt-0.5 size-5 shrink-0 text-success"
                aria-hidden="true"
            />
            <div>
                <h2 id="next-step-heading" class="font-semibold">
                    {{ t('You are all set') }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'Your booking is confirmed for :time. Check the preparation list below.',
                            {
                                time: appointment(
                                    booking.scheduled_start,
                                    booking.timezone,
                                ),
                            },
                        )
                    }}
                </p>
            </div>
        </div>

        <div
            v-else-if="terminalCopy"
            class="flex items-start gap-3 rounded-2xl border border-border bg-card p-5"
        >
            <CircleAlert
                class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <div>
                <h2 id="next-step-heading" class="font-semibold">
                    {{ booking.status_label }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ terminalCopy }}
                </p>
                <p
                    v-if="booking.cancellation_reason"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{
                        t('Reason: :reason', {
                            reason: booking.cancellation_reason,
                        })
                    }}
                </p>
                <Button
                    v-if="actions.can_rebook"
                    as-child
                    class="mt-4 h-11 rounded-xl"
                    :variant="status === 'completed' ? 'default' : 'outline'"
                >
                    <Link
                        :href="bookAgain.url({ booking: booking.id })"
                        method="post"
                        as="button"
                    >
                        <RotateCcw class="size-4" aria-hidden="true" />
                        {{ t('Book this service again') }}
                    </Link>
                </Button>
            </div>
        </div>

        <div
            v-else
            class="flex items-start gap-3 rounded-2xl border border-border bg-card p-5"
        >
            <CircleAlert
                class="mt-0.5 size-5 shrink-0 text-warning"
                aria-hidden="true"
            />
            <div>
                <h2 id="next-step-heading" class="font-semibold">
                    {{ booking.status_label }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'Our team is looking into this booking and will update you here.',
                        )
                    }}
                    <Link
                        :href="supportUrl"
                        class="font-medium text-foreground underline"
                        >{{ t('Contact support') }}</Link
                    >
                </p>
            </div>
        </div>
    </section>
</template>
