<script setup lang="ts">
import { Deferred, Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BellRing,
    CalendarDays,
    CalendarPlus,
    CalendarRange,
    ChevronRight,
    Flower2,
    Heart,
    LifeBuoy,
    MapPinned,
    MessageSquarePlus,
    Moon,
    Ruler,
    Sparkles,
    Ticket,
    UserRound,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import AppointmentTime from '@/components/account/AppointmentTime.vue';
import BookingListItem from '@/components/account/BookingListItem.vue';
import { caseTone } from '@/components/account/helpers';
import TodayPanel from '@/components/ecosystem/TodayPanel.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { bookings, family, profile, support } from '@/routes/account';
import {
    calendar as bookingCalendar,
    show as bookingShow,
} from '@/routes/account/bookings';
import { show as caseShow } from '@/routes/account/support';
import type { AccountBookingItem, CaseStatusValue } from '@/types/account';
import type {
    FamilyDateKind,
    TodayPanel as TodayPanelData,
} from '@/types/ecosystem';

const props = defineProps<{
    firstName: string;
    nextBooking: (AccountBookingItem & { calendar: boolean }) | null;
    actionRequired: AccountBookingItem[];
    upcoming: AccountBookingItem[];
    upcomingTotal: number;
    familyDates: {
        date: string;
        kind: FamilyDateKind;
        kind_label: string;
        label: string;
        tithi_note: string | null;
    }[];
    openCases: {
        id: string;
        reference: string;
        subject: string;
        status: CaseStatusValue;
        status_label: string;
        updated_at: string | null;
    }[];
    counts: {
        bookings: number;
        upcoming: number;
        action: number;
        family: number;
        openCases: number;
        participants: number;
    };
    profileIncomplete: boolean;
    todayPanel?: TodayPanelData;
}>();

const { t, locale } = useTrans();
const { date, relative } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const isFirstTime = computed(() => props.counts.bookings === 0);

const greeting = computed(() => {
    const hour = Number(
        new Intl.DateTimeFormat('en-GB', {
            hour: 'numeric',
            hour12: false,
            timeZone: 'Asia/Kolkata',
        }).format(new Date()),
    );

    return hour < 12
        ? t('Good morning')
        : hour < 17
          ? t('Good afternoon')
          : t('Good evening');
});

const summary = computed(() => {
    if (props.counts.action > 0) {
        return props.counts.action === 1
            ? t('1 booking needs your attention.')
            : t(':count bookings need your attention.', {
                  count: props.counts.action,
              });
    }

    if (props.nextBooking) {
        return t('You are all set. Your next service is :when.', {
            when: relative(props.nextBooking.scheduled_start),
        });
    }

    return isFirstTime.value
        ? t('Book a pooja, astrology or Vastu service in a few steps.')
        : t('Nothing needs your attention right now.');
});

type Stat = {
    label: string;
    value: number;
    href: string;
    icon: Component;
    attention?: boolean;
};

const stats = computed<Stat[]>(() => [
    {
        label: t('Needs action'),
        value: props.counts.action,
        href: bookings.url({}, { query: { tab: 'action' } }),
        icon: BellRing,
        attention: props.counts.action > 0,
    },
    {
        label: t('Upcoming'),
        value: props.counts.upcoming,
        href: bookings.url(),
        icon: Ticket,
    },
    {
        label: t('Family dates'),
        value: props.counts.family,
        href: family.url({}, { query: { tab: 'dates' } }),
        icon: Heart,
    },
    {
        label: t('Open cases'),
        value: props.counts.openCases,
        href: support.url({}, { query: { status: 'open' } }),
        icon: LifeBuoy,
    },
]);

const quickActions = computed(() => [
    { icon: Flower2, label: t('Poojas'), href: lp('/poojas') },
    { icon: Moon, label: t('Astrology'), href: lp('/astrology') },
    { icon: Ruler, label: t('Vastu'), href: lp('/vastu') },
    { icon: MapPinned, label: t('Pilgrimages'), href: lp('/pilgrimages') },
]);

const explore = computed(() => [
    {
        icon: Flower2,
        title: t('Book a pooja'),
        body: t('Priests for home, temple-style and online rituals.'),
        href: lp('/poojas'),
    },
    {
        icon: Moon,
        title: t('Astrology appointment'),
        body: t('Fixed-price sessions with verified astrologers.'),
        href: lp('/astrology'),
    },
    {
        icon: Ruler,
        title: t('Vastu consultation'),
        body: t('Online plan reviews or on-site visits.'),
        href: lp('/vastu'),
    },
]);

const kindDot: Record<FamilyDateKind, string> = {
    birthday: 'bg-gold',
    wedding_anniversary: 'bg-vermilion',
    death_anniversary: 'bg-muted-foreground',
    other: 'bg-primary',
};

const daysUntil = (value: string) => {
    const today = new Date(
        new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(
            new Date(),
        ),
    );
    const diff = Math.round(
        (new Date(value).getTime() - today.getTime()) / 86_400_000,
    );

    if (diff <= 0) {
        return t('Today');
    }

    return diff === 1 ? t('Tomorrow') : t('In :days days', { days: diff });
};
</script>

<template>
    <Head :title="t('My account')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        hero
        :eyebrow="greeting"
        :title="t('Namaste, :name', { name: firstName })"
        :description="summary"
    >
        <template #actions>
            <Link
                :href="lp('/poojas')"
                class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                <Sparkles class="size-4" aria-hidden="true" />
                {{ t('Book a service') }}
            </Link>
            <Link
                :href="support.url({}, { query: { new: '1' } })"
                class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-background/60 px-4 text-sm font-medium transition hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                <MessageSquarePlus class="size-4" aria-hidden="true" />
                {{ t('Get help') }}
            </Link>
        </template>
    </AccountHeader>

    <div class="space-y-8">
        <!-- At a glance: each tile opens the matching filtered list. -->
        <nav
            v-if="!isFirstTime"
            :aria-label="t('At a glance')"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        >
            <Link
                v-for="stat in stats"
                :key="stat.label"
                :href="stat.href"
                class="group flex items-center gap-3 rounded-2xl border bg-card p-3.5 transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none sm:p-4"
                :class="
                    stat.attention
                        ? 'border-gold/40 hover:border-gold/70'
                        : 'border-border hover:border-primary/40'
                "
            >
                <span
                    class="grid size-10 shrink-0 place-items-center rounded-xl ring-1"
                    :class="
                        stat.attention
                            ? 'bg-gold/15 text-gold ring-gold/30'
                            : 'bg-primary/10 text-info ring-primary/25'
                    "
                    aria-hidden="true"
                >
                    <component :is="stat.icon" class="size-5" />
                </span>
                <span class="min-w-0">
                    <span
                        class="block text-xl leading-tight font-bold tabular-nums"
                        >{{ stat.value }}</span
                    >
                    <span
                        class="block truncate text-xs text-muted-foreground"
                        >{{ stat.label }}</span
                    >
                </span>
            </Link>
        </nav>

        <!-- Next confirmed appointment -->
        <section
            v-if="nextBooking"
            aria-labelledby="next-heading"
            class="relative overflow-hidden rounded-3xl border border-primary/30 bg-gradient-to-br from-primary/12 via-card to-card p-5 sm:p-6"
        >
            <div
                class="flex flex-col gap-5 md:flex-row md:items-center md:justify-between"
            >
                <div class="flex min-w-0 items-start gap-4">
                    <div
                        class="grid w-16 shrink-0 place-items-center rounded-2xl border border-gold/30 bg-background/70 py-2 text-center"
                        aria-hidden="true"
                    >
                        <span
                            class="text-[11px] font-semibold tracking-wider text-gold uppercase"
                            >{{
                                date(nextBooking.scheduled_start, {
                                    month: 'short',
                                })
                            }}</span
                        >
                        <span class="text-2xl leading-none font-bold">{{
                            date(nextBooking.scheduled_start, {
                                day: 'numeric',
                            })
                        }}</span>
                        <span class="text-[11px] text-muted-foreground">{{
                            date(nextBooking.scheduled_start, {
                                weekday: 'short',
                            })
                        }}</span>
                    </div>
                    <div class="min-w-0">
                        <p
                            class="flex flex-wrap items-center gap-2 text-xs font-semibold tracking-wide text-gold uppercase"
                        >
                            <span id="next-heading">{{ t('Next up') }}</span>
                            <span
                                class="rounded-full bg-gold/15 px-2 py-0.5 tracking-normal normal-case"
                                >{{
                                    relative(nextBooking.scheduled_start)
                                }}</span
                            >
                        </p>
                        <h2 class="mt-1.5 text-lg font-semibold sm:text-xl">
                            {{ nextBooking.service.title }}
                        </h2>
                        <div
                            class="mt-1 flex flex-wrap gap-x-2 gap-y-0.5 text-sm text-muted-foreground"
                        >
                            <AppointmentTime
                                :start="nextBooking.scheduled_start"
                                :timezone="nextBooking.timezone"
                            />
                            <span v-if="nextBooking.mode_label"
                                >· {{ nextBooking.mode_label }}</span
                            >
                            <span v-if="nextBooking.provider_name"
                                >· {{ nextBooking.provider_name }}</span
                            >
                        </div>
                        <div class="mt-2">
                            <StatusBadge
                                :tone="nextBooking.tone"
                                :label="nextBooking.status_label"
                            />
                        </div>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <Link
                        :href="bookingShow.url({ booking: nextBooking.id })"
                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none md:flex-none"
                    >
                        {{ t('View details') }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                    <a
                        v-if="nextBooking.calendar"
                        :href="bookingCalendar.url({ booking: nextBooking.id })"
                        download
                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl border border-border bg-background/60 px-4 text-sm font-medium transition hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none md:flex-none"
                    >
                        <CalendarPlus
                            class="size-4 text-primary"
                            aria-hidden="true"
                        />
                        {{ t('Add to calendar') }}
                    </a>
                </div>
            </div>
        </section>

        <!-- Waiting on the devotee -->
        <section v-if="actionRequired.length" aria-labelledby="action-heading">
            <div class="mb-3 flex items-center gap-2">
                <BellRing class="size-5 text-gold" aria-hidden="true" />
                <h2 id="action-heading" class="text-base font-semibold">
                    {{ t('Needs your attention') }}
                </h2>
                <span
                    class="rounded-full bg-gold/15 px-2 py-0.5 text-xs font-semibold text-gold"
                    >{{ actionRequired.length }}</span
                >
            </div>
            <div class="space-y-3">
                <BookingListItem
                    v-for="booking in actionRequired"
                    :key="booking.id"
                    :booking="booking"
                    highlight
                    compact
                />
            </div>
        </section>

        <!-- First visit: show where to start instead of empty panels. -->
        <section v-if="isFirstTime" aria-labelledby="start-heading">
            <h2 id="start-heading" class="mb-3 text-base font-semibold">
                {{ t('Your first booking starts here') }}
            </h2>
            <p class="mb-4 max-w-2xl text-sm text-muted-foreground">
                {{
                    t(
                        'Choose a service, tell us your preferred time and we will send an exact offer before you pay anything.',
                    )
                }}
            </p>
            <div class="grid gap-4 sm:grid-cols-3">
                <Link
                    v-for="item in explore"
                    :key="item.href"
                    :href="item.href"
                    class="group card-hover rounded-2xl border border-border bg-card p-5 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <component
                        :is="item.icon"
                        class="mb-3 size-6 text-gold"
                        aria-hidden="true"
                    />
                    <p class="font-semibold">{{ item.title }}</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ item.body }}
                    </p>
                    <span
                        class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-primary"
                    >
                        {{ t('Explore') }}
                        <ArrowRight
                            class="size-4 transition group-hover:translate-x-0.5"
                            aria-hidden="true"
                        />
                    </span>
                </Link>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="min-w-0 space-y-8">
                <section v-if="!isFirstTime" aria-labelledby="upcoming-heading">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <CalendarDays
                                class="size-5 text-primary"
                                aria-hidden="true"
                            />
                            <h2
                                id="upcoming-heading"
                                class="text-base font-semibold"
                            >
                                {{
                                    nextBooking
                                        ? t('Also coming up')
                                        : t('Upcoming services')
                                }}
                            </h2>
                        </div>
                        <Link
                            :href="bookings.url()"
                            class="inline-flex min-h-9 items-center gap-1 rounded-lg text-sm font-medium text-primary hover:underline"
                            >{{ t('All bookings') }}
                            <ChevronRight class="size-4" aria-hidden="true"
                        /></Link>
                    </div>
                    <div v-if="upcoming.length" class="space-y-2.5">
                        <BookingListItem
                            v-for="booking in upcoming"
                            :key="booking.id"
                            :booking="booking"
                            compact
                        />
                        <Link
                            v-if="
                                upcomingTotal >
                                upcoming.length + (nextBooking ? 1 : 0)
                            "
                            :href="bookings.url()"
                            class="flex min-h-11 items-center justify-center rounded-xl border border-dashed border-border text-sm text-muted-foreground transition hover:border-primary/40 hover:text-foreground"
                        >
                            {{
                                t(':count more in My bookings', {
                                    count:
                                        upcomingTotal -
                                        upcoming.length -
                                        (nextBooking ? 1 : 0),
                                })
                            }}
                        </Link>
                    </div>
                    <div
                        v-else
                        class="flex flex-col gap-3 rounded-2xl border border-dashed border-border p-5 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p>
                            {{
                                nextBooking
                                    ? t('No other services scheduled.')
                                    : t('Nothing scheduled right now.')
                            }}
                        </p>
                        <Link
                            :href="bookings.url({}, { query: { tab: 'past' } })"
                            class="font-medium text-primary hover:underline"
                            >{{ t('Past bookings and receipts') }}</Link
                        >
                    </div>
                </section>

                <Deferred data="todayPanel">
                    <template #fallback>
                        <div
                            class="grid gap-4 md:grid-cols-2"
                            role="status"
                            :aria-label="t('Loading today’s Panchangam')"
                            aria-busy="true"
                        >
                            <div
                                v-for="n in 2"
                                :key="n"
                                class="h-36 animate-pulse rounded-2xl border border-border bg-card p-5"
                            >
                                <div class="h-3 w-1/3 rounded bg-muted" />
                                <div class="mt-4 h-4 w-2/3 rounded bg-muted" />
                                <div class="mt-2 h-3 w-1/2 rounded bg-muted" />
                            </div>
                        </div>
                    </template>
                    <TodayPanel v-if="todayPanel" :today="todayPanel" />
                </Deferred>
            </div>

            <aside class="min-w-0 space-y-6">
                <section
                    aria-labelledby="family-heading"
                    class="rounded-2xl border border-border bg-card p-5"
                >
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h2
                            id="family-heading"
                            class="flex items-center gap-2 text-sm font-semibold"
                        >
                            <CalendarRange
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            {{ t('Family dates') }}
                        </h2>
                        <Link
                            :href="family.url({}, { query: { tab: 'dates' } })"
                            class="text-xs font-medium text-primary hover:underline"
                            >{{ t('Manage') }}</Link
                        >
                    </div>
                    <ul v-if="familyDates.length" class="space-y-1">
                        <li
                            v-for="(item, index) in familyDates"
                            :key="index"
                            class="flex items-center gap-3 rounded-lg py-1.5"
                        >
                            <span
                                class="size-2 shrink-0 rounded-full"
                                :class="kindDot[item.kind]"
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ item.label }}</span
                                >
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                    >{{ item.kind_label }}</span
                                >
                            </span>
                            <span class="shrink-0 text-right text-xs">
                                <span class="block font-medium">{{
                                    date(item.date, {
                                        day: 'numeric',
                                        month: 'short',
                                    })
                                }}</span>
                                <span class="block text-muted-foreground">{{
                                    daysUntil(item.date)
                                }}</span>
                            </span>
                        </li>
                    </ul>
                    <div v-else class="text-sm text-muted-foreground">
                        <p>{{ t('No family dates in the next 30 days.') }}</p>
                        <Link
                            :href="family.url({}, { query: { tab: 'dates' } })"
                            class="mt-2 inline-flex font-medium text-primary hover:underline"
                            >{{ t('Add birthdays and anniversaries') }}</Link
                        >
                    </div>
                </section>

                <section
                    v-if="openCases.length"
                    aria-labelledby="cases-heading"
                    class="rounded-2xl border border-border bg-card p-5"
                >
                    <div class="mb-2 flex items-center justify-between gap-3">
                        <h2
                            id="cases-heading"
                            class="flex items-center gap-2 text-sm font-semibold"
                        >
                            <LifeBuoy
                                class="size-4 text-primary"
                                aria-hidden="true"
                            />
                            {{ t('Open support cases') }}
                        </h2>
                        <Link
                            :href="support.url()"
                            class="text-xs font-medium text-primary hover:underline"
                            >{{ t('View all') }}</Link
                        >
                    </div>
                    <ul class="divide-y divide-border">
                        <li v-for="item in openCases" :key="item.id">
                            <Link
                                :href="caseShow.url({ case: item.id })"
                                class="block py-2.5 transition hover:text-primary"
                            >
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ item.subject }}</span
                                >
                                <span
                                    class="mt-1 flex items-center justify-between gap-2"
                                >
                                    <span
                                        class="truncate text-xs text-muted-foreground"
                                        >{{ item.reference }} ·
                                        {{ relative(item.updated_at) }}</span
                                    >
                                    <StatusBadge
                                        :tone="caseTone(item.status)"
                                        :label="item.status_label"
                                    />
                                </span>
                            </Link>
                        </li>
                    </ul>
                </section>

                <Link
                    v-if="profileIncomplete"
                    :href="profile.url()"
                    class="group flex items-start gap-3 rounded-2xl border border-primary/30 bg-primary/8 p-4 transition hover:border-primary/60"
                >
                    <UserRound
                        class="mt-0.5 size-5 shrink-0 text-info"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 text-sm">
                        <span class="block font-semibold">{{
                            t('Add a phone number and city')
                        }}</span>
                        <span class="mt-0.5 block text-muted-foreground">{{
                            t(
                                'Helps us coordinate appointments and show services near you.',
                            )
                        }}</span>
                    </span>
                    <ChevronRight
                        class="mt-0.5 size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-0.5"
                        aria-hidden="true"
                    />
                </Link>

                <section
                    v-if="!isFirstTime"
                    aria-labelledby="quick-heading"
                    class="rounded-2xl border border-border bg-card p-5"
                >
                    <h2 id="quick-heading" class="mb-3 text-sm font-semibold">
                        {{ t('Explore services') }}
                    </h2>
                    <div class="grid grid-cols-2 gap-2">
                        <Link
                            v-for="action in quickActions"
                            :key="action.href"
                            :href="action.href"
                            class="flex min-h-11 items-center gap-2 rounded-xl border border-border px-3 text-sm font-medium transition hover:border-primary/40 hover:bg-muted/50"
                        >
                            <component
                                :is="action.icon"
                                class="size-4 shrink-0 text-gold"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{ action.label }}</span>
                        </Link>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>
