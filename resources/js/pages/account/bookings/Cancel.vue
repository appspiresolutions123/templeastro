<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { CircleDollarSign, ScrollText } from '@lucide/vue';
import { computed, watch } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import AppointmentTime from '@/components/account/AppointmentTime.vue';
import FieldError from '@/components/account/FieldError.vue';
import NativeSelect from '@/components/account/NativeSelect.vue';
import TextArea from '@/components/account/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { bookings, dashboard, support as supportRoute } from '@/routes/account';
import { show } from '@/routes/account/bookings';
import { store } from '@/routes/account/bookings/cancel';
import type {
    AccountBookingItem,
    CancellationEstimate,
    Option,
    PolicySnapshot,
} from '@/types/account';

const props = defineProps<{
    booking: AccountBookingItem;
    version: number;
    estimate: CancellationEstimate;
    policy: PolicySnapshot | null;
    reasons: Option[];
}>();

const { t, locale } = useTrans();
const { money } = useFormat();
const page = usePage();

const form = useForm({
    reason: '',
    note: '',
    confirm: false,
    version: props.version,
    expected_refund_minor: props.estimate.refund_minor,
    expected_mode: props.estimate.mode,
});

watch(
    () =>
        [
            props.version,
            props.estimate.refund_minor,
            props.estimate.mode,
        ] as const,
    ([version, refund, mode]) => {
        form.version = version;
        form.expected_refund_minor = refund;
        form.expected_mode = mode;
        form.confirm = false;
    },
);

const isWithdraw = computed(() => props.estimate.mode === 'withdraw');
const domainError = computed(
    () => (page.props.errors as Record<string, string>)?.domain,
);
const detailUrl = computed(() => show.url({ booking: props.booking.id }));

const submit = () =>
    form.post(store.url({ booking: props.booking.id }), {
        preserveScroll: true,
    });
</script>

<template>
    <Head :title="isWithdraw ? t('Withdraw request') : t('Cancel booking')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="
            isWithdraw ? t('Withdraw this request') : t('Cancel this booking')
        "
        :description="booking.service.title"
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('My bookings'), href: bookings.url() },
            { label: booking.reference, href: detailUrl },
            { label: isWithdraw ? t('Withdraw') : t('Cancel') },
        ]"
    />

    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-5">
            <InfoCallout
                v-if="domainError"
                tone="warning"
                :title="t('Please review again')"
            >
                {{ domainError }}
            </InfoCallout>

            <template v-if="estimate.eligible">
                <section
                    aria-labelledby="estimate-heading"
                    class="rounded-2xl border border-border bg-card p-5 sm:p-6"
                    aria-live="polite"
                >
                    <div class="mb-4 flex items-center gap-2">
                        <CircleDollarSign
                            class="size-5 text-gold"
                            aria-hidden="true"
                        />
                        <h2 id="estimate-heading" class="font-semibold">
                            {{
                                isWithdraw
                                    ? t('What withdrawing means')
                                    : t('Your refund estimate')
                            }}
                        </h2>
                    </div>
                    <dl v-if="!isWithdraw" class="grid gap-3 sm:grid-cols-3">
                        <div
                            class="rounded-xl border border-border bg-background/50 p-3"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ t('You paid') }}
                            </dt>
                            <dd class="text-lg font-semibold tabular-nums">
                                {{ money(estimate.captured_minor) }}
                            </dd>
                        </div>
                        <div
                            class="rounded-xl border border-border bg-background/50 p-3"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Refund under policy') }}
                            </dt>
                            <dd class="text-lg font-semibold tabular-nums">
                                {{ estimate.percent }}%
                            </dd>
                        </div>
                        <div
                            class="rounded-xl border border-gold/40 bg-gold/8 p-3"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Estimated refund') }}
                            </dt>
                            <dd class="text-lg font-bold tabular-nums">
                                {{ estimate.refund }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-4 text-sm text-muted-foreground">
                        {{ estimate.reason }}
                    </p>
                    <p
                        v-if="(estimate.already_refunded_minor ?? 0) > 0"
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                ':amount was already refunded to you, so the estimate covers only the remaining balance.',
                                {
                                    amount: money(
                                        estimate.already_refunded_minor ?? 0,
                                    ),
                                },
                            )
                        }}
                    </p>
                    <p
                        v-if="!isWithdraw && estimate.hours_before !== null"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{
                            t(
                                'Calculated :hours hours before the start. The amount is checked again when you confirm.',
                                { hours: estimate.hours_before },
                            )
                        }}
                    </p>
                    <p
                        v-if="!isWithdraw && estimate.refund_minor > 0"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{
                            t(
                                'Refunds go back to the original payment method after finance approval. You can follow the status on your booking.',
                            )
                        }}
                    </p>
                </section>

                <form
                    class="space-y-5 rounded-2xl border border-vermilion/30 bg-card p-5 sm:p-6"
                    novalidate
                    @submit.prevent="submit"
                >
                    <div>
                        <Label for="reason" class="mb-1.5">{{
                            t('Reason')
                        }}</Label>
                        <NativeSelect
                            id="reason"
                            v-model="form.reason"
                            :invalid="!!form.errors.reason"
                            aria-describedby="reason-error"
                        >
                            <option value="" disabled>
                                {{ t('Choose a reason') }}
                            </option>
                            <option
                                v-for="reason in reasons"
                                :key="reason.value"
                                :value="reason.value"
                            >
                                {{ reason.label }}
                            </option>
                        </NativeSelect>
                        <FieldError
                            id="reason-error"
                            :message="form.errors.reason"
                        />
                    </div>
                    <div>
                        <Label for="note" class="mb-1.5">{{
                            form.reason === 'other'
                                ? t('Tell us more')
                                : t('Anything else? (optional)')
                        }}</Label>
                        <TextArea
                            id="note"
                            v-model="form.note"
                            rows="3"
                            maxlength="500"
                            :invalid="!!form.errors.note"
                            aria-describedby="note-error"
                        />
                        <FieldError
                            id="note-error"
                            :message="form.errors.note"
                        />
                    </div>
                    <div
                        class="rounded-xl border border-vermilion/30 bg-vermilion/6 p-4"
                    >
                        <label class="flex items-start gap-3 text-sm">
                            <input
                                id="confirm"
                                v-model="form.confirm"
                                type="checkbox"
                                class="mt-0.5 size-5 shrink-0 accent-primary"
                                :aria-invalid="
                                    !!form.errors.confirm || undefined
                                "
                                aria-describedby="confirm-error"
                            />
                            <span v-if="isWithdraw">
                                {{
                                    t(
                                        'Withdraw request :reference. This cannot be undone; you would need to submit a new request.',
                                        { reference: booking.reference },
                                    )
                                }}
                            </span>
                            <span v-else>
                                {{
                                    t(
                                        'Cancel booking :reference with an estimated refund of :amount. This cannot be undone and the time will be released.',
                                        {
                                            reference: booking.reference,
                                            amount: estimate.refund,
                                        },
                                    )
                                }}
                            </span>
                        </label>
                        <FieldError
                            id="confirm-error"
                            :message="form.errors.confirm"
                        />
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            variant="destructive"
                            class="h-11 rounded-xl"
                            :disabled="form.processing || !form.confirm"
                        >
                            <Spinner v-if="form.processing" />
                            {{
                                isWithdraw
                                    ? t('Withdraw request')
                                    : t('Cancel booking')
                            }}
                        </Button>
                        <Button
                            as-child
                            variant="outline"
                            class="h-11 rounded-xl"
                        >
                            <Link :href="detailUrl">{{
                                t('Keep my booking')
                            }}</Link>
                        </Button>
                    </div>
                </form>
            </template>

            <InfoCallout
                v-else
                tone="warning"
                :title="t('This booking cannot be cancelled online')"
            >
                <p>{{ estimate.reason }}</p>
                <p class="mt-2">
                    <Link
                        :href="
                            supportRoute.url(
                                {},
                                { query: { booking: booking.id } },
                            )
                        "
                        >{{ t('Open a support case') }}</Link
                    >
                </p>
            </InfoCallout>
        </div>

        <aside class="space-y-4">
            <section
                class="rounded-2xl border border-border bg-card p-5 text-sm"
            >
                <h2 class="mb-2 font-semibold">{{ booking.reference }}</h2>
                <AppointmentTime
                    :start="booking.scheduled_start"
                    :timezone="booking.timezone"
                    :preferred-date="booking.preferred_date"
                    :preferred-window="booking.preferred_window"
                />
                <p class="mt-2 text-muted-foreground">
                    {{ booking.status_label }}
                </p>
            </section>
            <section
                v-if="policy"
                class="rounded-2xl border border-border bg-card p-5 text-sm"
            >
                <div class="mb-2 flex items-center gap-2">
                    <ScrollText class="size-5 text-gold" aria-hidden="true" />
                    <h2 class="font-semibold">
                        {{ t('Policy you accepted') }}
                    </h2>
                </div>
                <p class="text-muted-foreground">
                    {{ policy.title }} ·
                    {{ t('version :version', { version: policy.version }) }}
                </p>
                <ul v-if="policy.tiers.length" class="mt-3 space-y-1.5">
                    <li
                        v-for="tier in policy.tiers"
                        :key="tier.hours_before"
                        class="flex justify-between gap-3"
                    >
                        <span class="text-muted-foreground">{{
                            t(':hours+ hours before', {
                                hours: tier.hours_before,
                            })
                        }}</span>
                        <span class="font-medium">{{
                            t(':percent% refund', {
                                percent: tier.refund_percent,
                            })
                        }}</span>
                    </li>
                    <li class="flex justify-between gap-3">
                        <span class="text-muted-foreground">{{
                            t('Later')
                        }}</span>
                        <span class="font-medium">{{ t('No refund') }}</span>
                    </li>
                </ul>
                <Link
                    :href="localePath(locale, `/policies/${policy.slug}`)"
                    class="mt-3 inline-block text-sm font-medium text-primary hover:underline"
                    >{{ t('Read the full policy') }}</Link
                >
            </section>
        </aside>
    </div>
</template>
