<script setup lang="ts">
/*
 * Booking calendar: a month grid (agenda list on phones) or a week view of assigned bookings,
 * including offered times that become firm once the devotee pays. Below it, the private
 * subscription link for the partner's own calendar app.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, CalendarDays } from '@lucide/vue';
import { computed } from 'vue';
import BookingItem from '@/components/partner/BookingItem.vue';
import BookingViewSwitch from '@/components/partner/BookingViewSwitch.vue';
import CalendarFeedPanel from '@/components/partner/CalendarFeedPanel.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PartnerBookingRow } from '@/types/partner';

const props = defineProps<{
    view: 'month' | 'week';
    anchor: string;
    label_date: string;
    today: string;
    timezone: string;
    start: string;
    end: string;
    previous: string;
    next: string;
    days: string[];
    bookings: PartnerBookingRow[];
    feed: {
        enabled: boolean;
        created_at: string | null;
        last_accessed_at: string | null;
    };
}>();

const { t } = useTrans();
const { date, time } = useFormat();

const href = (view: string, day: string) =>
    `/partner/calendar?view=${view}&date=${day}`;

const startOf = (booking: PartnerBookingRow) =>
    booking.scheduled_start ?? booking.offer_start ?? '';

const localDay = (iso: string) =>
    new Intl.DateTimeFormat('en-CA', { timeZone: props.timezone }).format(
        new Date(iso),
    );

const byDay = computed(() => {
    const map = new Map<string, PartnerBookingRow[]>();

    for (const booking of props.bookings) {
        const key = localDay(startOf(booking));
        map.set(key, [...(map.get(key) ?? []), booking]);
    }

    return map;
});

const anchorMonth = computed(() => props.label_date.slice(0, 7));

const title = computed(() =>
    props.view === 'month'
        ? date(props.label_date, { month: 'long', year: 'numeric' })
        : `${date(props.start, { day: 'numeric', month: 'short' })} – ${date(props.end, { day: 'numeric', month: 'short', year: 'numeric' })}`,
);

const weekdays = computed(() =>
    props.days
        .slice(0, 7)
        .map((day) => ({ day, short: date(day, { weekday: 'short' }) })),
);

const agenda = computed(() =>
    props.days
        .filter(
            (day) =>
                byDay.value.has(day) &&
                (props.view === 'week' || day.startsWith(anchorMonth.value)),
        )
        .map((day) => ({ day, bookings: byDay.value.get(day) ?? [] })),
);

const totals = computed(() => {
    const inRange = props.bookings.filter(
        (booking) =>
            props.view === 'week' ||
            localDay(startOf(booking)).startsWith(anchorMonth.value),
    );

    return {
        confirmed: inRange.filter((booking) => booking.confirmed).length,
        offered: inRange.filter((booking) => booking.time_state !== 'scheduled')
            .length,
    };
});

const chipClass = (booking: PartnerBookingRow) => {
    if (booking.time_state !== 'scheduled') {
        return 'border-dashed border-gold/50 bg-gold/10 text-gold-strong';
    }

    return (
        {
            success: 'border-success/35 bg-success/10',
            info: 'border-primary/35 bg-primary/10',
            danger: 'border-vermilion/40 bg-vermilion/10',
            action: 'border-gold/40 bg-gold/10',
        }[booking.tone] ?? 'border-border bg-muted/40 text-muted-foreground'
    );
};

const jumpTo = (event: Event) => {
    const value = (event.target as HTMLInputElement).value;

    if (value) {
        router.get(href(props.view, value), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="t('Booking calendar')" />

    <div class="flex flex-col gap-5">
        <PartnerPageHeader
            :title="t('Booking calendar')"
            :description="
                t(
                    'Your confirmed bookings and offered times. Dashed entries are offered times that are fixed once the devotee pays.',
                )
            "
        >
            <template #actions>
                <BookingViewSwitch active="calendar" />
            </template>
        </PartnerPageHeader>

        <div
            class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-1">
                <Button variant="ghost" size="icon" as-child>
                    <Link
                        :href="href(view, previous)"
                        preserve-scroll
                        :aria-label="
                            view === 'month'
                                ? t('Previous month')
                                : t('Previous week')
                        "
                        ><ChevronLeft aria-hidden="true"
                    /></Link>
                </Button>
                <h2
                    class="min-w-0 flex-1 px-1 text-center text-base font-semibold sm:min-w-44"
                    aria-live="polite"
                >
                    {{ title }}
                </h2>
                <Button variant="ghost" size="icon" as-child>
                    <Link
                        :href="href(view, next)"
                        preserve-scroll
                        :aria-label="
                            view === 'month' ? t('Next month') : t('Next week')
                        "
                        ><ChevronRight aria-hidden="true"
                    /></Link>
                </Button>
                <Button variant="outline" size="sm" class="ml-1" as-child>
                    <Link :href="href(view, today)" preserve-scroll>{{
                        t('Today')
                    }}</Link>
                </Button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <nav
                    :aria-label="t('Calendar range')"
                    class="inline-flex rounded-xl border border-border bg-background/60 p-1"
                >
                    <Link
                        v-for="option in [
                            { key: 'month', label: t('Month') },
                            { key: 'week', label: t('Week') },
                        ]"
                        :key="option.key"
                        :href="href(option.key, anchor)"
                        preserve-scroll
                        class="inline-flex min-h-8 items-center rounded-lg px-3 text-sm font-medium transition"
                        :class="
                            view === option.key
                                ? 'bg-primary/20 text-foreground ring-1 ring-primary/40'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-current="view === option.key ? 'page' : undefined"
                        >{{ option.label }}</Link
                    >
                </nav>
                <label class="sr-only" for="calendar-jump">{{
                    t('Go to date')
                }}</label>
                <input
                    id="calendar-jump"
                    type="date"
                    :value="anchor"
                    :title="t('Go to date')"
                    class="h-9 rounded-lg border border-input bg-background px-2 text-sm [color-scheme:dark]"
                    @change="jumpTo"
                />
            </div>
        </div>

        <p class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            <span>{{
                t(':count confirmed', { count: totals.confirmed })
            }}</span>
            <span v-if="totals.offered">{{
                t(':count offered, awaiting the devotee', {
                    count: totals.offered,
                })
            }}</span>
            <span>{{ t('Times are in IST.') }}</span>
        </p>

        <!-- Month grid (tablet and up) -->
        <section
            v-if="view === 'month'"
            class="hidden overflow-hidden rounded-2xl border border-border bg-card md:block"
            :aria-label="title"
        >
            <div
                class="grid grid-cols-7 border-b border-border bg-muted/25 text-center text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                <span
                    v-for="weekday in weekdays"
                    :key="weekday.day"
                    class="py-2"
                    >{{ weekday.short }}</span
                >
            </div>
            <div class="grid grid-cols-7">
                <div
                    v-for="day in days"
                    :key="day"
                    class="min-h-28 border-r border-b border-border/60 p-1.5 [&:nth-child(7n)]:border-r-0"
                    :class="day.startsWith(anchorMonth) ? '' : 'bg-muted/15'"
                >
                    <Link
                        :href="href('week', day)"
                        class="mb-1 inline-grid size-7 place-items-center rounded-full text-xs font-semibold tabular-nums hover:bg-muted/50"
                        :class="[
                            day === today
                                ? 'bg-primary text-primary-foreground hover:bg-primary'
                                : '',
                            day.startsWith(anchorMonth)
                                ? ''
                                : 'text-muted-foreground/60',
                        ]"
                        :aria-label="
                            t('Show the week of :date', { date: date(day) })
                        "
                        >{{ Number(day.slice(8)) }}</Link
                    >
                    <ul class="grid gap-1">
                        <li
                            v-for="booking in (byDay.get(day) ?? []).slice(
                                0,
                                3,
                            )"
                            :key="booking.id"
                        >
                            <Link
                                :href="`/partner/bookings/${booking.id}`"
                                class="block truncate rounded-md border px-1.5 py-0.5 text-[11px] leading-tight transition hover:brightness-125"
                                :class="chipClass(booking)"
                                :title="`${booking.service ?? ''} · ${booking.status_label}`"
                            >
                                <span class="font-semibold tabular-nums">{{
                                    time(startOf(booking), booking.timezone)
                                }}</span>
                                {{ booking.service ?? t('Booking') }}
                            </Link>
                        </li>
                        <li v-if="(byDay.get(day) ?? []).length > 3">
                            <Link
                                :href="href('week', day)"
                                class="px-1.5 text-[11px] font-medium text-info hover:underline"
                                >{{
                                    t('+:count more', {
                                        count:
                                            (byDay.get(day) ?? []).length - 3,
                                    })
                                }}</Link
                            >
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- Week columns (large screens) -->
        <section
            v-if="view === 'week'"
            class="hidden gap-2 lg:grid lg:grid-cols-7"
            :aria-label="title"
        >
            <div
                v-for="day in days"
                :key="day"
                class="flex min-h-48 flex-col rounded-2xl border bg-card"
                :class="day === today ? 'border-primary/50' : 'border-border'"
            >
                <p
                    class="border-b border-border/60 px-2.5 py-2 text-xs font-semibold"
                    :class="day === today ? 'text-gold' : ''"
                >
                    {{ date(day, { weekday: 'short' }) }}
                    <span class="font-normal text-muted-foreground">{{
                        date(day, { day: 'numeric', month: 'short' })
                    }}</span>
                </p>
                <ul class="grid gap-1.5 p-1.5">
                    <li
                        v-for="booking in byDay.get(day) ?? []"
                        :key="booking.id"
                    >
                        <Link
                            :href="`/partner/bookings/${booking.id}`"
                            class="block rounded-lg border px-2 py-1.5 text-xs transition hover:brightness-125"
                            :class="chipClass(booking)"
                        >
                            <span class="block font-semibold tabular-nums">{{
                                time(startOf(booking), booking.timezone)
                            }}</span>
                            <span class="line-clamp-2">{{
                                booking.service ?? t('Booking')
                            }}</span>
                            <span
                                class="mt-0.5 block truncate text-[11px] opacity-80"
                                >{{ booking.status_label }}</span
                            >
                        </Link>
                    </li>
                </ul>
                <p
                    v-if="!byDay.get(day)"
                    class="px-2.5 py-3 text-xs text-muted-foreground"
                >
                    {{ t('No bookings') }}
                </p>
            </div>
        </section>

        <!-- Agenda: phones for both views, tablets for the week view -->
        <section
            :class="view === 'month' ? 'md:hidden' : 'lg:hidden'"
            class="overflow-hidden rounded-2xl border border-border bg-card"
            :aria-label="title"
        >
            <div
                v-if="!agenda.length"
                class="grid place-items-center gap-2 px-5 py-10 text-center"
            >
                <CalendarDays
                    class="size-8 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="text-sm text-muted-foreground">
                    {{
                        view === 'month'
                            ? t('No bookings this month.')
                            : t('No bookings this week.')
                    }}
                </p>
            </div>
            <div v-else class="divide-y divide-border/70">
                <section
                    v-for="group in agenda"
                    :key="group.day"
                    :aria-label="date(group.day)"
                >
                    <h3
                        class="bg-muted/25 px-4 py-2 text-xs font-semibold tracking-wide uppercase"
                        :class="group.day === today ? 'text-gold' : ''"
                    >
                        {{
                            date(group.day, {
                                weekday: 'long',
                                day: 'numeric',
                                month: 'long',
                            })
                        }}
                    </h3>
                    <ul class="divide-y divide-border/50">
                        <li v-for="booking in group.bookings" :key="booking.id">
                            <BookingItem :booking="booking" compact />
                        </li>
                    </ul>
                </section>
            </div>
        </section>

        <CalendarFeedPanel :feed="feed" />
    </div>
</template>
