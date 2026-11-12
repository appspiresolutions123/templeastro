<script setup lang="ts">
/*
 * Operations reports built on real bookings, quotes, payments, refunds and pilgrimage seats
 * (App\Services\Reports\OperationsReport). Charts are plain SVG/CSS.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BadgeIndianRupee,
    CheckCircle2,
    Hourglass,
    Inbox,
    Timer,
    Wallet,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import ExportDialog from '@/components/admin/ops/payments/ExportDialog.vue';
import WeeklyBars from '@/components/admin/reports/WeeklyBars.vue';
import StatTile from '@/components/admin/StatTile.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import {
    exportMethod as reportsExport,
    index as reportsIndex,
} from '@/routes/admin/reports';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Reports', href: '/admin/reports' }] },
});

type Ranked = { id: number; name: string; requests: number; completed: number };

type Report = {
    weeks: string[];
    summary: {
        requests: number;
        completed: number;
        paid: number;
        conversion: number | null;
    };
    bookingsByWeek: {
        domain: string;
        label: string;
        counts: number[];
        total: number;
    }[];
    funnel: {
        key: string;
        label: string;
        count: number;
        rate: number | null;
    }[];
    timeToOffer: {
        sla_hours: number;
        offered: number;
        average_hours: number | null;
        median_hours: number | null;
        within_sla: number;
        late_offers: number;
        waiting_overdue: number;
        sla_rate: number | null;
        by_domain: {
            domain: string;
            label: string;
            offered: number;
            average_hours: number | null;
            breaches: number;
        }[];
    };
    revenue: {
        captured: number[];
        refunded: number[];
        total_captured: number;
        total_refunded: number;
        net: number;
        payments: number;
        refunds: number;
    } | null;
    topServices: Ranked[];
    topProviders: Ranked[];
    pilgrimage: {
        seats: number[];
        total_seats: number;
        trips: number;
        packages: { id: number; name: string; seats: number }[];
        departures: number;
        capacity: number;
        sold: number;
        fill_rate: number | null;
    };
};

const props = defineProps<{
    filters: { from: string; to: string; preset: string };
    presets: { value: string; label: string }[];
    today: string;
    report: Report;
    can: { revenue: boolean };
}>();

const { money, date } = useFormat();

const from = ref(props.filters.from);
const to = ref(props.filters.to);

const presetChips = computed(() =>
    props.presets.map((preset) => ({
        key: preset.value,
        label: preset.label,
        href: reportsIndex.url({ query: { preset: preset.value } }),
        active: props.filters.preset === preset.value,
    })),
);

const applyRange = () =>
    router.get(
        reportsIndex.url(),
        { from: from.value, to: to.value },
        { preserveScroll: true },
    );

const rangeLabel = computed(
    () => `${date(props.filters.from)} – ${date(props.filters.to)}`,
);

const exportFilters = computed(() => ({
    from: props.filters.from,
    to: props.filters.to,
}));

const domainColors: Record<string, string> = {
    pooja: 'var(--gold)',
    astrology: 'var(--primary)',
    vastu: 'var(--success)',
    pilgrimage: 'var(--vermilion)',
};

const bookingSeries = computed(() =>
    props.report.bookingsByWeek.map((series) => ({
        label: series.label,
        values: series.counts,
        color: domainColors[series.domain] ?? 'var(--info)',
    })),
);

const revenueSeries = computed(() =>
    props.report.revenue
        ? [
              {
                  label: 'Captured',
                  values: props.report.revenue.captured,
                  color: 'var(--success)',
              },
              {
                  label: 'Refunded',
                  values: props.report.revenue.refunded,
                  color: 'var(--vermilion)',
              },
          ]
        : [],
);

const seatSeries = computed(() => [
    {
        label: 'Seats committed',
        values: props.report.pilgrimage.seats,
        color: 'var(--gold)',
    },
]);

const hours = (value: number | null) => {
    if (value === null) {
        return '—';
    }

    if (value < 1) {
        return `${Math.max(1, Math.round(value * 60))} min`;
    }

    return value < 48
        ? `${Number(value.toFixed(1))} h`
        : `${Number((value / 24).toFixed(1))} d`;
};

const percent = (value: number | null) => (value === null ? '—' : `${value}%`);

const rupees = (minor: number) => money(minor) || '₹0';

const funnelMax = computed(() =>
    Math.max(1, ...props.report.funnel.map((step) => step.count)),
);

const stepDrop = (index: number) => {
    if (index === 0) {
        return null;
    }

    const previous = props.report.funnel[index - 1].count;

    return previous > 0
        ? Math.round((props.report.funnel[index].count / previous) * 100)
        : null;
};

const rankedMax = (rows: { requests?: number; seats?: number }[]) =>
    Math.max(1, ...rows.map((row) => row.requests ?? row.seats ?? 0));
</script>

<template>
    <Head title="Reports" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            title="Reports"
            :description="`Requests, conversion, time to offer, revenue and pilgrimage seats for ${rangeLabel} (IST, weeks start Monday).`"
        >
            <template #actions>
                <ExportDialog
                    :url="reportsExport.url()"
                    label="Export CSV"
                    :filters="exportFilters"
                    description="Downloads every section of this report for the selected range as CSV, one metric per row. Aggregates only — no devotee details. The export and its purpose are recorded in the audit log."
                    purpose-hint="For example: monthly operations review."
                />
            </template>
        </AdminPageHeader>

        <div
            class="flex flex-col gap-3 rounded-2xl border border-border/70 bg-card/50 p-3 xl:flex-row xl:items-center"
        >
            <FilterChips label="Date range" :options="presetChips" />
            <form
                class="flex flex-wrap items-end gap-2 xl:ml-auto"
                aria-label="Custom date range"
                @submit.prevent="applyRange"
            >
                <label class="grid gap-1 text-xs text-muted-foreground">
                    From
                    <Input
                        v-model="from"
                        type="date"
                        :max="to || today"
                        required
                        class="h-9"
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    To
                    <Input
                        v-model="to"
                        type="date"
                        :min="from"
                        :max="today"
                        required
                        class="h-9"
                    />
                </label>
                <Button type="submit" variant="outline" class="h-9"
                    >Apply</Button
                >
            </form>
        </div>

        <section
            aria-label="Summary"
            class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6"
        >
            <StatTile
                label="Requests submitted"
                :value="report.summary.requests"
                :hint="`${report.funnel[1]?.count ?? 0} received an offer`"
                :icon="Inbox"
                href="/admin/bookings"
            />
            <StatTile
                label="Paid"
                :value="report.summary.paid"
                :hint="`${percent(report.summary.conversion)} of requests`"
                :icon="Wallet"
                tone="green"
            />
            <StatTile
                label="Completed"
                :value="report.summary.completed"
                :hint="`${percent(report.funnel[3]?.rate ?? null)} of requests`"
                :icon="CheckCircle2"
                tone="green"
            />
            <StatTile
                label="Average time to offer"
                :value="hours(report.timeToOffer.average_hours)"
                :hint="`Median ${hours(report.timeToOffer.median_hours)}`"
                :icon="Timer"
                tone="gold"
            />
            <StatTile
                label="Offer SLA met"
                :value="percent(report.timeToOffer.sla_rate)"
                :hint="`${report.timeToOffer.late_offers + report.timeToOffer.waiting_overdue} breach(es) of the ${report.timeToOffer.sla_hours}-hour target`"
                :icon="Hourglass"
                :tone="
                    report.timeToOffer.late_offers +
                        report.timeToOffer.waiting_overdue >
                    0
                        ? 'red'
                        : 'green'
                "
            />
            <StatTile
                v-if="report.revenue"
                label="Net captured"
                :value="rupees(report.revenue.net)"
                :hint="`${rupees(report.revenue.total_refunded)} refunded`"
                :icon="BadgeIndianRupee"
                tone="blue"
                href="/admin/payments"
            />
        </section>

        <div class="grid gap-6 xl:grid-cols-2">
            <Panel
                id="requests"
                title="Requests per week by domain"
                description="Booking requests by the week they were submitted."
            >
                <WeeklyBars
                    :weeks="report.weeks"
                    :series="bookingSeries"
                    label="Requests per week by domain"
                />
            </Panel>

            <Panel
                id="funnel"
                title="Conversion funnel"
                description="Requests submitted in the range and how far each one has got so far."
            >
                <ol class="grid gap-3">
                    <li
                        v-for="(step, index) in report.funnel"
                        :key="step.key"
                        class="grid gap-1"
                    >
                        <div
                            class="flex flex-wrap items-baseline justify-between gap-2 text-sm"
                        >
                            <span class="font-medium">{{ step.label }}</span>
                            <span class="text-muted-foreground tabular-nums">
                                <span class="font-semibold text-foreground">{{
                                    step.count
                                }}</span>
                                · {{ percent(step.rate) }}
                                <template v-if="stepDrop(index) !== null">
                                    · {{ stepDrop(index) }}% of previous step
                                </template>
                            </span>
                        </div>
                        <div
                            class="h-3 overflow-hidden rounded-full bg-muted/60"
                            role="presentation"
                        >
                            <div
                                class="h-full rounded-full bg-primary transition-all"
                                :style="{
                                    width: `${(step.count / funnelMax) * 100}%`,
                                    opacity: 1 - index * 0.15,
                                }"
                            />
                        </div>
                    </li>
                </ol>
            </Panel>

            <Panel
                id="time-to-offer"
                title="Time to offer and SLA"
                :description="`From submission to the first offer. Target: within ${report.timeToOffer.sla_hours} hours.`"
            >
                <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div class="rounded-xl bg-muted/40 p-3">
                        <dt class="text-xs text-muted-foreground">Offers</dt>
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ report.timeToOffer.offered }}
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/40 p-3">
                        <dt class="text-xs text-muted-foreground">
                            Within target
                        </dt>
                        <dd
                            class="text-lg font-semibold text-success tabular-nums"
                        >
                            {{ report.timeToOffer.within_sla }}
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/40 p-3">
                        <dt class="text-xs text-muted-foreground">
                            Late offers
                        </dt>
                        <dd
                            class="text-lg font-semibold tabular-nums"
                            :class="
                                report.timeToOffer.late_offers
                                    ? 'text-vermilion'
                                    : ''
                            "
                        >
                            {{ report.timeToOffer.late_offers }}
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/40 p-3">
                        <dt class="text-xs text-muted-foreground">
                            Still waiting, overdue
                        </dt>
                        <dd
                            class="text-lg font-semibold tabular-nums"
                            :class="
                                report.timeToOffer.waiting_overdue
                                    ? 'text-vermilion'
                                    : ''
                            "
                        >
                            <Link
                                v-if="report.timeToOffer.waiting_overdue"
                                href="/admin/bookings"
                                class="hover:underline"
                                >{{ report.timeToOffer.waiting_overdue }}</Link
                            >
                            <template v-else>0</template>
                        </dd>
                    </div>
                </dl>
                <table
                    v-if="report.timeToOffer.by_domain.length"
                    class="mt-4 w-full text-sm"
                >
                    <caption class="sr-only">
                        Time to offer by domain
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-border text-left text-xs text-muted-foreground"
                        >
                            <th scope="col" class="py-2 font-medium">Domain</th>
                            <th scope="col" class="py-2 text-right font-medium">
                                Offers
                            </th>
                            <th scope="col" class="py-2 text-right font-medium">
                                Average
                            </th>
                            <th scope="col" class="py-2 text-right font-medium">
                                SLA breaches
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in report.timeToOffer.by_domain"
                            :key="row.domain"
                            class="border-b border-border/50 last:border-0"
                        >
                            <td class="py-2">{{ row.label }}</td>
                            <td class="py-2 text-right tabular-nums">
                                {{ row.offered }}
                            </td>
                            <td class="py-2 text-right tabular-nums">
                                {{ hours(row.average_hours) }}
                            </td>
                            <td
                                class="py-2 text-right tabular-nums"
                                :class="row.breaches ? 'text-vermilion' : ''"
                            >
                                {{ row.breaches }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </Panel>

            <Panel
                v-if="report.revenue"
                id="revenue"
                title="Revenue captured vs refunded"
                :description="`${report.revenue.payments} captured payment(s) and ${report.revenue.refunds} completed refund(s), by week.`"
            >
                <WeeklyBars
                    :weeks="report.weeks"
                    :series="revenueSeries"
                    :stacked="false"
                    :format="rupees"
                    label="Revenue captured vs refunded per week"
                />
            </Panel>

            <Panel
                id="top-services"
                title="Most requested services"
                description="Requests submitted in the range, with how many were completed."
            >
                <p
                    v-if="!report.topServices.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No requests in this range.
                </p>
                <ol v-else class="grid gap-3">
                    <li
                        v-for="row in report.topServices"
                        :key="row.id"
                        class="grid gap-1"
                    >
                        <div class="flex justify-between gap-3 text-sm">
                            <Link
                                :href="`/admin/services/${row.id}`"
                                class="min-w-0 truncate font-medium hover:underline"
                                >{{ row.name }}</Link
                            >
                            <span
                                class="shrink-0 text-muted-foreground tabular-nums"
                                >{{ row.requests }} ·
                                {{ row.completed }} done</span
                            >
                        </div>
                        <div
                            class="h-2 overflow-hidden rounded-full bg-muted/60"
                        >
                            <div
                                class="h-full rounded-full bg-gold/80"
                                :style="{
                                    width: `${(row.requests / rankedMax(report.topServices)) * 100}%`,
                                }"
                            />
                        </div>
                    </li>
                </ol>
            </Panel>

            <Panel
                id="top-providers"
                title="Busiest providers"
                description="Assigned (or requested) provider for requests in the range."
            >
                <p
                    v-if="!report.topProviders.length"
                    class="rounded-xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No provider has requests in this range.
                </p>
                <ol v-else class="grid gap-3">
                    <li
                        v-for="row in report.topProviders"
                        :key="row.id"
                        class="grid gap-1"
                    >
                        <div class="flex justify-between gap-3 text-sm">
                            <Link
                                :href="`/admin/providers/${row.id}`"
                                class="min-w-0 truncate font-medium hover:underline"
                                >{{ row.name }}</Link
                            >
                            <span
                                class="shrink-0 text-muted-foreground tabular-nums"
                                >{{ row.requests }} ·
                                {{ row.completed }} done</span
                            >
                        </div>
                        <div
                            class="h-2 overflow-hidden rounded-full bg-muted/60"
                        >
                            <div
                                class="h-full rounded-full bg-primary/80"
                                :style="{
                                    width: `${(row.requests / rankedMax(report.topProviders)) * 100}%`,
                                }"
                            />
                        </div>
                    </li>
                </ol>
            </Panel>

            <Panel
                id="pilgrimage"
                class="xl:col-span-2"
                title="Pilgrimage seats"
                :description="`${report.pilgrimage.total_seats} seat(s) committed on ${report.pilgrimage.trips} trip(s). Departures starting in the range: ${report.pilgrimage.sold} of ${report.pilgrimage.capacity} seats sold (${percent(report.pilgrimage.fill_rate)}).`"
            >
                <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
                    <WeeklyBars
                        :weeks="report.weeks"
                        :series="seatSeries"
                        label="Pilgrimage seats committed per week"
                        :height="160"
                    />
                    <div>
                        <h3 class="mb-2 text-sm font-medium">Top packages</h3>
                        <p
                            v-if="!report.pilgrimage.packages.length"
                            class="text-sm text-muted-foreground"
                        >
                            No seats committed in this range.
                        </p>
                        <ol v-else class="grid gap-3">
                            <li
                                v-for="row in report.pilgrimage.packages"
                                :key="row.id"
                                class="grid gap-1"
                            >
                                <div class="flex justify-between gap-3 text-sm">
                                    <Link
                                        :href="`/admin/pilgrimages/${row.id}`"
                                        class="min-w-0 truncate hover:underline"
                                        >{{ row.name }}</Link
                                    >
                                    <span
                                        class="shrink-0 text-muted-foreground tabular-nums"
                                        >{{ row.seats }}</span
                                    >
                                </div>
                                <div
                                    class="h-2 overflow-hidden rounded-full bg-muted/60"
                                >
                                    <div
                                        class="h-full rounded-full bg-gold/80"
                                        :style="{
                                            width: `${(row.seats / rankedMax(report.pilgrimage.packages)) * 100}%`,
                                        }"
                                    />
                                </div>
                            </li>
                        </ol>
                    </div>
                </div>
            </Panel>
        </div>
    </div>
</template>
