<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BellRing,
    CalendarClock,
    CalendarDays,
    CalendarPlus,
    CheckCircle2,
    ClipboardList,
    PartyPopper,
    Plus,
    Star,
    Ticket,
} from '@lucide/vue';
import { computed } from 'vue';
import Panel from '@/components/admin/ops/Panel.vue';
import BookingItem from '@/components/partner/BookingItem.vue';
import CompletenessMeter from '@/components/partner/CompletenessMeter.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import RequestCard from '@/components/partner/RequestCard.vue';
import StatTile from '@/components/partner/StatTile.vue';
import { usePartner } from '@/components/partner/usePartner';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type {
    ChecklistItem,
    PartnerBookingRow,
    SubmissionRow,
} from '@/types/partner';

const props = defineProps<{
    today: string;
    timezone: string;
    upcoming: PartnerBookingRow[];
    attention: PartnerBookingRow[];
    requests: SubmissionRow[];
    checklist: ChecklistItem[];
    stats: {
        today: number;
        upcoming: number;
        unacknowledged: number;
        open_slots: number;
        pending_requests: number;
    };
    performance: {
        month: string;
        bookings: number;
        bookings_last_month: number;
        completed: number;
        booking_value_minor: number;
        acknowledgement_minutes: number | null;
        acknowledgement_sample: number;
        reviews: { count: number; average: number | null; minimum: number };
    };
}>();

const { t } = useTrans();
const { date, money, duration } = useFormat();
const { partner, typeLabel } = usePartner();

const done = computed(() => props.checklist.filter((item) => item.done).length);
const todo = computed(() => props.checklist.filter((item) => !item.done));

const monthName = computed(() =>
    date(props.performance.month, { month: 'long', year: 'numeric' }),
);

/** Change against last month, shown only when there was something to compare with. */
const trend = computed(() => {
    const { bookings, bookings_last_month: last } = props.performance;

    if (!last) {
        return '';
    }

    const diff = bookings - last;

    return diff === 0
        ? t('Same as last month')
        : diff > 0
          ? t(':count more than last month', { count: diff })
          : t(':count fewer than last month', { count: Math.abs(diff) });
});

const acknowledgement = computed(() => {
    const minutes = props.performance.acknowledgement_minutes;

    if (minutes === null) {
        return null;
    }

    return minutes < 1 ? t('Under a minute') : duration(minutes);
});
const returned = computed(() =>
    props.requests.filter((request) => request.status === 'rejected'),
);
const pending = computed(() =>
    props.requests.filter((request) => request.status === 'pending'),
);

const tiles = computed(() => [
    {
        label: t('Bookings today'),
        value: props.stats.today,
        href: '/partner/bookings',
        icon: CalendarDays,
    },
    {
        label: t('To acknowledge'),
        value: props.stats.unacknowledged,
        href: '/partner/bookings?tab=action',
        icon: BellRing,
        urgent: true,
    },
    {
        label: t('Bookings in the next 7 days'),
        value: props.stats.upcoming,
        href: '/partner/bookings',
        icon: Ticket,
    },
    {
        label: t('Open slots this week'),
        value: props.stats.open_slots,
        href: '/partner/availability?status=open',
        icon: CalendarClock,
    },
]);

/** Next-7-days bookings grouped by local day, labelled Today / Tomorrow. */
const schedule = computed(() => {
    const groups = new Map<string, PartnerBookingRow[]>();

    for (const booking of props.upcoming) {
        const start = booking.scheduled_start ?? booking.offer_start;
        const key = start
            ? new Intl.DateTimeFormat('en-CA', {
                  timeZone: booking.timezone,
              }).format(new Date(start))
            : props.today;
        groups.set(key, [...(groups.get(key) ?? []), booking]);
    }

    const tomorrow = new Date(`${props.today}T12:00:00+05:30`);
    tomorrow.setDate(tomorrow.getDate() + 1);
    const tomorrowKey = tomorrow.toISOString().slice(0, 10);

    return [...groups.entries()].map(([day, bookings]) => ({
        day,
        label:
            day === props.today
                ? t('Today')
                : day === tomorrowKey
                  ? t('Tomorrow')
                  : date(day, { weekday: 'long' }),
        sub: date(day, { day: 'numeric', month: 'long' }),
        bookings,
    }));
});
</script>

<template>
    <Head :title="t('Partner dashboard')" />

    <div class="flex flex-col gap-6">
        <PartnerPageHeader
            :eyebrow="typeLabel"
            :title="t('Namaskaram, :name', { name: partner?.name ?? '' })"
        >
            <template #actions>
                <Button as-child>
                    <Link href="/partner/availability"
                        ><CalendarPlus aria-hidden="true" />
                        {{ t('Open time slots') }}</Link
                    >
                </Button>
                <Button variant="outline" as-child>
                    <Link href="/partner/services/create"
                        ><Plus aria-hidden="true" />
                        {{ t('Add a service') }}</Link
                    >
                </Button>
            </template>
        </PartnerPageHeader>

        <section
            v-if="attention.length || returned.length"
            class="overflow-hidden rounded-2xl border border-gold/35 bg-gradient-to-br from-gold/10 via-card to-card"
            aria-labelledby="attention-title"
        >
            <header
                class="flex flex-wrap items-center justify-between gap-2 border-b border-gold/20 px-5 py-3"
            >
                <h2
                    id="attention-title"
                    class="flex items-center gap-2 text-base font-semibold"
                >
                    <BellRing class="size-4 text-gold" aria-hidden="true" />
                    {{ t('Needs your attention') }}
                </h2>
                <Button
                    v-if="stats.unacknowledged > attention.length"
                    variant="ghost"
                    size="sm"
                    as-child
                >
                    <Link href="/partner/bookings?tab=action"
                        >{{ t('See all') }} <ArrowRight aria-hidden="true"
                    /></Link>
                </Button>
            </header>
            <ul class="divide-y divide-border/60">
                <li v-for="booking in attention" :key="booking.id">
                    <BookingItem :booking="booking" compact />
                </li>
                <li v-for="request in returned" :key="`r${request.id}`">
                    <RequestCard :request="request" />
                </li>
            </ul>
        </section>
        <p
            v-else
            class="flex items-center gap-2 rounded-2xl border border-success/25 bg-success/8 px-4 py-3 text-sm"
        >
            <PartyPopper class="size-4 text-success" aria-hidden="true" />
            {{
                t('You are all caught up. Nothing needs your action right now.')
            }}
        </p>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <StatTile v-for="tile in tiles" :key="tile.label" v-bind="tile" />
        </div>

        <section
            class="rounded-2xl border border-border bg-card"
            aria-labelledby="performance-title"
        >
            <header
                class="flex flex-wrap items-baseline justify-between gap-2 border-b border-border/70 px-5 py-3"
            >
                <h2 id="performance-title" class="text-base font-semibold">
                    {{ t('Your month so far') }}
                    <span class="font-normal text-muted-foreground">
                        · {{ monthName }}</span
                    >
                </h2>
                <Link
                    href="/partner/calendar"
                    class="text-sm text-info hover:underline"
                    >{{ t('Open calendar') }}</Link
                >
            </header>
            <dl
                class="grid grid-cols-2 divide-border/60 sm:grid-cols-3 lg:grid-cols-5 lg:divide-x"
            >
                <div class="px-5 py-4">
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Bookings this month') }}
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums">
                        {{ performance.bookings }}
                    </dd>
                    <dd v-if="trend" class="text-[11px] text-muted-foreground">
                        {{ trend }}
                    </dd>
                </div>
                <div class="px-5 py-4">
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Completed') }}
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums">
                        {{ performance.completed }}
                    </dd>
                </div>
                <div class="px-5 py-4">
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Typical time to acknowledge') }}
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums">
                        {{ acknowledgement ?? '—' }}
                    </dd>
                    <dd class="text-[11px] text-muted-foreground">
                        {{
                            performance.acknowledgement_sample
                                ? t(
                                      'Median of :count booking(s), last 90 days',
                                      {
                                          count: performance.acknowledgement_sample,
                                      },
                                  )
                                : t('Shown after your first acknowledgement')
                        }}
                    </dd>
                </div>
                <div class="px-5 py-4">
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Review rating') }}
                    </dt>
                    <dd
                        class="mt-1 flex items-center gap-1 text-2xl font-bold tabular-nums"
                    >
                        <template v-if="performance.reviews.average !== null">
                            {{ performance.reviews.average.toFixed(1) }}
                            <Star
                                class="size-4 fill-gold text-gold"
                                aria-hidden="true"
                            />
                        </template>
                        <template v-else>—</template>
                    </dd>
                    <dd class="text-[11px] text-muted-foreground">
                        <Link href="/partner/reviews" class="hover:underline">{{
                            performance.reviews.average !== null
                                ? t(':count published reviews', {
                                      count: performance.reviews.count,
                                  })
                                : t('Shown from :count published reviews', {
                                      count: performance.reviews.minimum,
                                  })
                        }}</Link>
                    </dd>
                </div>
                <div class="col-span-2 px-5 py-4 sm:col-span-1">
                    <dt class="text-xs text-muted-foreground">
                        {{ t('Booking value this month') }}
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums">
                        {{ money(performance.booking_value_minor) }}
                    </dd>
                    <dd class="text-[11px] text-muted-foreground">
                        {{
                            t(
                                'What devotees pay for these bookings, incl. fees and taxes. Not a payout figure.',
                            )
                        }}
                    </dd>
                </div>
            </dl>
        </section>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <Panel
                id="schedule"
                :title="t('Next 7 days')"
                :description="t('Times are in IST.')"
                flush
            >
                <template #actions>
                    <Button variant="ghost" size="sm" as-child>
                        <Link href="/partner/bookings"
                            >{{ t('All bookings') }}
                            <ArrowRight aria-hidden="true"
                        /></Link>
                    </Button>
                </template>
                <div
                    v-if="!schedule.length"
                    class="grid place-items-center gap-3 px-5 py-10 text-center"
                >
                    <CalendarDays
                        class="size-8 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <p class="text-sm text-muted-foreground">
                        {{ t('No bookings in the next 7 days.') }}
                    </p>
                    <Button variant="outline" size="sm" as-child>
                        <Link href="/partner/availability">{{
                            t('Open time slots')
                        }}</Link>
                    </Button>
                </div>
                <div v-else class="divide-y divide-border/70">
                    <section
                        v-for="group in schedule"
                        :key="group.day"
                        :aria-label="`${group.label} ${group.sub}`"
                    >
                        <h3
                            class="flex items-baseline gap-2 bg-muted/25 px-5 py-2 text-xs font-semibold tracking-wide uppercase"
                        >
                            <span
                                :class="group.day === today ? 'text-gold' : ''"
                                >{{ group.label }}</span
                            >
                            <span
                                class="font-normal tracking-normal text-muted-foreground normal-case"
                                >{{ group.sub }}</span
                            >
                        </h3>
                        <ul class="divide-y divide-border/50">
                            <li
                                v-for="booking in group.bookings"
                                :key="booking.id"
                            >
                                <BookingItem :booking="booking" compact />
                            </li>
                        </ul>
                    </section>
                </div>
            </Panel>

            <div class="flex flex-col gap-6">
                <Panel
                    v-if="todo.length"
                    id="checklist"
                    :title="t('Finish your profile')"
                    :description="
                        t(':done of :total done', {
                            done,
                            total: checklist.length,
                        })
                    "
                >
                    <CompletenessMeter :checklist="checklist" />
                </Panel>
                <p
                    v-else
                    class="flex items-center gap-2 rounded-2xl border border-border bg-card px-4 py-3 text-sm"
                >
                    <CheckCircle2
                        class="size-4 text-success"
                        aria-hidden="true"
                    />
                    {{ t('Your profile is complete.') }}
                </p>

                <Panel id="requests" :title="t('Awaiting approval')" flush>
                    <template #actions>
                        <Button variant="ghost" size="sm" as-child>
                            <Link href="/partner/requests"
                                >{{ t('See all') }}
                                <ArrowRight aria-hidden="true"
                            /></Link>
                        </Button>
                    </template>
                    <div
                        v-if="!pending.length"
                        class="flex items-center gap-2 px-5 py-6 text-sm text-muted-foreground"
                    >
                        <ClipboardList class="size-4" aria-hidden="true" />
                        {{ t('Nothing is waiting for review.') }}
                    </div>
                    <ul v-else class="divide-y divide-border/70">
                        <li v-for="request in pending" :key="request.id">
                            <RequestCard :request="request" />
                        </li>
                    </ul>
                </Panel>
            </div>
        </div>
    </div>
</template>
