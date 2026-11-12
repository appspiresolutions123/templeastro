<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Bell,
    BellOff,
    CalendarCheck2,
    CalendarClock,
    CheckCheck,
    ChevronRight,
    CircleAlert,
    CreditCard,
    MessageCircleQuestion,
    MoonStar,
    ShieldAlert,
    Sparkles,
    XCircle,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import FilterTabs from '@/components/account/FilterTabs.vue';
import { applyFilters } from '@/components/account/filters';
import type { FilterTab } from '@/components/account/filters';
import EmptyState from '@/components/site/EmptyState.vue';
import Pagination from '@/components/site/Pagination.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import {
    dashboard,
    notifications as notificationsRoute,
    preferences,
} from '@/routes/account';
import { open, read } from '@/routes/account/notifications';
import type { AccountNotice } from '@/types/account';
import type { Paginated } from '@/types/domain';

const props = defineProps<{
    notices: Paginated<AccountNotice>;
    filters: { show: 'all' | 'unread' };
    counts: { all: number; unread: number };
}>();

const { t, locale } = useTrans();
const { relative, dateTime } = useFormat();

const icons: Record<string, Component> = {
    request_received: Sparkles,
    offer_issued: CreditCard,
    booking_confirmed: CalendarCheck2,
    booking_cancelled: XCircle,
    reschedule_proposed: CalendarClock,
    clarification_requested: MessageCircleQuestion,
    booking_completed: CheckCheck,
    refund_sent: CreditCard,
    request_rejected: CircleAlert,
    reminder_24h: Bell,
    reminder_2h: Bell,
    reminder_festival: MoonStar,
    reminder_panchangam: MoonStar,
    reminder_family_date: CalendarClock,
    email_changed_notice: ShieldAlert,
};

const toneRing: Record<string, string> = {
    success: 'bg-success/12 text-success',
    action: 'bg-gold/15 text-gold',
    danger: 'bg-vermilion/12 text-vermilion',
    warning: 'bg-warning/12 text-warning',
    info: 'bg-primary/12 text-info',
};

const tabs = computed<FilterTab<'all' | 'unread'>[]>(() => [
    { value: 'all', label: t('All'), count: props.counts.all },
    { value: 'unread', label: t('Unread'), count: props.counts.unread },
]);

const select = (show: 'all' | 'unread') =>
    applyFilters(notificationsRoute.url(), {
        show: show === 'all' ? null : show,
    });

/* Today / Yesterday / Earlier this week / Older, in the reader's language. */
const groups = computed(() => {
    const startOfToday = new Date();
    startOfToday.setHours(0, 0, 0, 0);
    const day = 86_400_000;
    const buckets: { key: string; label: string; items: AccountNotice[] }[] = [
        { key: 'today', label: t('Today'), items: [] },
        { key: 'yesterday', label: t('Yesterday'), items: [] },
        { key: 'week', label: t('Earlier this week'), items: [] },
        { key: 'older', label: t('Older'), items: [] },
    ];

    for (const notice of props.notices.data) {
        const at = new Date(notice.created_at ?? 0).getTime();
        const index =
            at >= startOfToday.getTime()
                ? 0
                : at >= startOfToday.getTime() - day
                  ? 1
                  : at >= startOfToday.getTime() - 6 * day
                    ? 2
                    : 3;
        buckets[index].items.push(notice);
    }

    return buckets.filter((bucket) => bucket.items.length);
});

const marking = ref(false);
const markAll = () => {
    marking.value = true;
    router.post(
        read.url(),
        {},
        {
            preserveScroll: true,
            onFinish: () => (marking.value = false),
        },
    );
};

const markOne = (notice: AccountNotice) =>
    router.post(
        read.url(),
        { id: notice.id },
        { preserveScroll: true, only: ['notices', 'counts', 'unreadNotices'] },
    );
</script>

<template>
    <Head :title="t('Notifications')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Notifications')"
        :description="
            t(
                'Every update we sent you about bookings, reminders and your account, in one place. Open one to go straight to it.',
            )
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Notifications') },
        ]"
    >
        <template #actions>
            <Button
                v-if="counts.unread > 0"
                variant="outline"
                class="h-11 rounded-xl"
                :disabled="marking"
                @click="markAll"
            >
                <CheckCheck class="size-4" aria-hidden="true" />
                {{ t('Mark all as read') }}
            </Button>
        </template>
    </AccountHeader>

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <FilterTabs
            :items="tabs"
            :model-value="filters.show"
            :label="t('Show')"
            @select="select"
        />
        <Link
            :href="`${preferences.url()}#messages`"
            class="text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
            >{{ t('Choose SMS and WhatsApp updates') }}</Link
        >
    </div>

    <div v-if="notices.data.length" class="space-y-6">
        <section
            v-for="group in groups"
            :key="group.key"
            :aria-labelledby="`notices-${group.key}`"
        >
            <h2
                :id="`notices-${group.key}`"
                class="mb-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
            >
                {{ group.label }}
            </h2>
            <ul class="space-y-2">
                <li v-for="notice in group.items" :key="notice.id">
                    <div
                        class="group relative flex items-start gap-3 rounded-2xl border p-4 transition sm:gap-4"
                        :class="
                            notice.read
                                ? 'border-border bg-card/60'
                                : 'border-primary/35 bg-card ring-1 ring-primary/15'
                        "
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl"
                            :class="toneRing[notice.tone] ?? toneRing.info"
                            aria-hidden="true"
                        >
                            <component
                                :is="icons[notice.kind] ?? Bell"
                                class="size-5"
                            />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-2">
                                <Link
                                    :href="
                                        open.url({
                                            notice: notice.id,
                                        })
                                    "
                                    class="font-semibold group-focus-within:underline after:absolute after:inset-0 after:rounded-2xl focus-visible:outline-none"
                                    >{{ notice.title }}</Link
                                >
                                <span
                                    v-if="!notice.read"
                                    class="rounded-full bg-gold px-2 text-[11px] leading-5 font-bold text-gold-foreground"
                                    >{{ t('New') }}</span
                                >
                            </div>
                            <p
                                v-if="notice.booking"
                                class="mt-0.5 truncate text-sm text-foreground/85"
                            >
                                {{ notice.booking.service ?? t('Booking') }}
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >· {{ notice.booking.reference }}</span
                                >
                            </p>
                            <p
                                class="mt-1 line-clamp-2 text-sm text-muted-foreground"
                            >
                                {{ notice.preview }}
                            </p>
                            <p class="mt-1.5 text-xs text-muted-foreground/90">
                                <time
                                    :datetime="notice.created_at ?? undefined"
                                    :title="dateTime(notice.created_at)"
                                    >{{ relative(notice.created_at) }}</time
                                >
                            </p>
                        </div>
                        <div
                            class="relative z-10 flex shrink-0 items-center gap-1 self-center"
                        >
                            <button
                                v-if="!notice.read"
                                type="button"
                                class="hidden min-h-9 items-center rounded-lg px-2.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:inline-flex"
                                @click="markOne(notice)"
                            >
                                {{ t('Mark as read') }}
                            </button>
                            <ChevronRight
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </div>
                    </div>
                </li>
            </ul>
        </section>

        <Pagination
            :links="notices.links"
            :from="notices.from"
            :to="notices.to"
            :total="notices.total"
        />
    </div>

    <EmptyState
        v-else-if="filters.show === 'unread'"
        :icon="CheckCheck"
        :title="t('You are all caught up')"
        :description="t('New updates about your bookings will appear here.')"
    >
        <Button
            variant="outline"
            class="h-11 rounded-xl"
            @click="select('all')"
        >
            {{ t('See all notifications') }}
        </Button>
    </EmptyState>
    <EmptyState
        v-else
        :icon="BellOff"
        :title="t('No notifications yet')"
        :description="
            t(
                'When you request a service, we will keep you posted here and by email at every step.',
            )
        "
    >
        <Button as-child class="h-11 rounded-xl">
            <Link :href="`/${locale}/poojas`">{{ t('Book a pooja') }}</Link>
        </Button>
    </EmptyState>
</template>
