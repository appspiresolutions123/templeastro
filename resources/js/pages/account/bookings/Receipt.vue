<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Printer } from '@lucide/vue';
import { onBeforeUnmount, onMounted } from 'vue';
import BrandMark from '@/components/site/BrandMark.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { show } from '@/routes/account/bookings';
import type { AccountBookingItem } from '@/types/account';
import type {
    PaymentSummary,
    QuoteSummary,
    RefundSummary,
} from '@/types/domain';

const props = defineProps<{
    merchant: { name: string; email: string };
    customer: { name: string; email: string };
    booking: AccountBookingItem;
    policy: { title: string; version: number } | null;
    quote: QuoteSummary | null;
    payment: PaymentSummary;
    refunds: RefundSummary[];
    issuedAt: string;
}>();

const { t } = useTrans();
const { appointment, dateTime, date } = useFormat();

onMounted(() => document.documentElement.classList.add('print-receipt'));
onBeforeUnmount(() =>
    document.documentElement.classList.remove('print-receipt'),
);

const print = () => window.print();

const succeededRefunds = () =>
    props.refunds.filter((r) => r.status === 'succeeded');
</script>

<template>
    <Head :title="t('Receipt :reference', { reference: booking.reference })">
        <meta name="robots" content="noindex" />
    </Head>

    <div
        class="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden"
    >
        <Link
            :href="show.url({ booking: booking.id })"
            class="inline-flex min-h-11 items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />
            {{ t('Back to booking') }}
        </Link>
        <Button class="h-11 rounded-xl" @click="print">
            <Printer class="size-4" aria-hidden="true" />
            {{ t('Print or save as PDF') }}
        </Button>
    </div>

    <article
        id="receipt"
        class="rounded-3xl border border-border bg-card p-6 sm:p-10"
        :aria-label="t('Payment receipt')"
    >
        <header
            class="flex flex-col gap-6 border-b border-border pb-6 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="flex items-center gap-3">
                <BrandMark :size="40" />
                <div>
                    <p class="text-lg font-bold">{{ merchant.name }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ merchant.email }}
                    </p>
                </div>
            </div>
            <div class="sm:text-right">
                <h1 class="text-2xl font-bold tracking-tight">
                    {{ t('Payment receipt') }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        t('Booking :reference', {
                            reference: booking.reference,
                        })
                    }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('Generated :date', { date: dateTime(issuedAt) }) }}
                </p>
            </div>
        </header>

        <section
            class="grid gap-6 border-b border-border py-6 text-sm sm:grid-cols-2"
        >
            <div>
                <h2
                    class="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ t('Billed to') }}
                </h2>
                <p class="font-medium">{{ customer.name }}</p>
                <p class="text-muted-foreground">{{ customer.email }}</p>
            </div>
            <div>
                <h2
                    class="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ t('Service') }}
                </h2>
                <p class="font-medium">{{ booking.service.title }}</p>
                <p class="text-muted-foreground">
                    {{ booking.domain_label
                    }}<template v-if="booking.mode_label">
                        · {{ booking.mode_label }}</template
                    >
                </p>
                <p
                    v-if="booking.provider_name || quote?.provider"
                    class="text-muted-foreground"
                >
                    {{
                        t('Provider: :name', {
                            name:
                                booking.provider_name ??
                                quote?.provider?.name ??
                                '',
                        })
                    }}
                </p>
                <p v-if="booking.scheduled_start" class="text-muted-foreground">
                    {{
                        t('Appointment: :time', {
                            time: appointment(
                                booking.scheduled_start,
                                booking.timezone,
                            ),
                        })
                    }}
                </p>
            </div>
        </section>

        <section v-if="quote" class="border-b border-border py-6">
            <h2
                class="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{
                    t('Accepted offer (version :version)', {
                        version: quote.version,
                    })
                }}
            </h2>
            <table class="w-full text-sm">
                <thead class="sr-only">
                    <tr>
                        <th scope="col">{{ t('Item') }}</th>
                        <th scope="col">{{ t('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="line in quote.lines"
                        :key="line.label"
                        class="border-b border-border/60"
                    >
                        <td class="py-2 text-muted-foreground">
                            {{ t(line.label) }}
                        </td>
                        <td class="py-2 text-right tabular-nums">
                            {{ line.formatted }}
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" class="pt-3 text-left font-semibold">
                            {{ t('Total paid') }}
                        </th>
                        <td
                            class="pt-3 text-right text-lg font-bold tabular-nums"
                        >
                            {{ payment.amount }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <section
            class="grid gap-4 border-b border-border py-6 text-sm sm:grid-cols-3"
        >
            <div>
                <h2 class="text-xs text-muted-foreground">
                    {{ t('Payment reference') }}
                </h2>
                <p class="font-mono break-all">
                    {{ payment.gateway_payment_id ?? payment.gateway_order_id }}
                </p>
            </div>
            <div>
                <h2 class="text-xs text-muted-foreground">{{ t('Method') }}</h2>
                <p>
                    {{ payment.method ?? t('Online payment') }} ·
                    {{ payment.gateway }}
                </p>
            </div>
            <div>
                <h2 class="text-xs text-muted-foreground">
                    {{ t('Paid on') }}
                </h2>
                <p>{{ dateTime(payment.captured_at) }} IST</p>
            </div>
        </section>

        <section
            v-if="refunds.length"
            class="border-b border-border py-6 text-sm"
        >
            <h2
                class="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ t('Refunds') }}
            </h2>
            <ul class="space-y-1.5">
                <li
                    v-for="refund in refunds"
                    :key="refund.id"
                    class="flex flex-wrap justify-between gap-2"
                >
                    <span
                        >{{ refund.reference }} · {{ t(refund.status_label) }} ·
                        {{
                            date(refund.processed_at ?? refund.created_at)
                        }}</span
                    >
                    <span class="tabular-nums">− {{ refund.amount }}</span>
                </li>
            </ul>
            <p
                v-if="succeededRefunds().length !== refunds.length"
                class="mt-2 text-xs text-muted-foreground"
            >
                {{
                    t(
                        'Refunds still in progress are listed for information and are not final.',
                    )
                }}
            </p>
        </section>

        <footer class="pt-6 text-xs text-muted-foreground">
            <p>{{ t('This is a payment receipt, not a tax invoice.') }}</p>
            <p v-if="policy">
                {{
                    t('Cancellation policy: :title, version :version.', {
                        title: policy.title,
                        version: policy.version,
                    })
                }}
            </p>
            <p v-if="payment.gateway === 'sandbox'">
                {{ t('Demo environment — no real money was charged.') }}
            </p>
        </footer>
    </article>
</template>

<style>
@media print {
    html.print-receipt body * {
        visibility: hidden !important;
    }

    html.print-receipt #receipt,
    html.print-receipt #receipt * {
        visibility: visible !important;
    }

    html.print-receipt #receipt {
        position: absolute;
        inset: 0 auto auto 0;
        width: 100%;
        border: 0;
        box-shadow: none;
        background: #fff !important;
        color: #111 !important;
    }

    html.print-receipt,
    html.print-receipt body {
        background: #fff !important;
    }

    html.print-receipt #receipt * {
        color: #111 !important;
        border-color: #d4d4d8 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    html.print-receipt #receipt .text-muted-foreground {
        color: #444 !important;
    }
}

@page {
    margin: 14mm;
}
</style>
