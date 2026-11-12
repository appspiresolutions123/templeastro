<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarClock,
    CalendarPlus,
    CreditCard,
    LifeBuoy,
    Receipt,
    RotateCcw,
    Star,
    XCircle,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { support as supportRoute } from '@/routes/account';
import {
    bookAgain,
    calendar as bookingCalendar,
    cancel,
    receipt,
    reschedule,
} from '@/routes/account/bookings';
import type { BookingDetailProps } from '@/types/account';

/**
 * Everything the devotee can do with a booking, grouped: pay first, then plan
 * (calendar, reschedule), records (receipt, review), help, and cancel last.
 */
const props = defineProps<{
    booking: BookingDetailProps['booking'];
    actions: BookingDetailProps['actions'];
    canAddToCalendar: boolean;
    canReview: boolean;
}>();

const { t, locale } = useTrans();

type Action = {
    key: string;
    label: string;
    href: string;
    icon: Component;
    download?: boolean;
    post?: boolean;
    tone?: 'primary' | 'danger';
};

const items = computed<Action[]>(() => {
    const id = props.booking.id;
    const list: (Action | false)[] = [
        props.actions.can_pay && {
            key: 'pay',
            label:
                props.booking.status === 'awaiting_payment'
                    ? t('Complete payment')
                    : t('Review offer and pay'),
            href: localePath(locale.value, `/checkout/${id}`),
            icon: CreditCard,
            tone: 'primary',
        },
        props.actions.can_rebook && {
            key: 'rebook',
            label: t('Book again'),
            href: bookAgain.url({ booking: id }),
            icon: RotateCcw,
            post: true,
        },
        props.canAddToCalendar && {
            key: 'calendar',
            label: t('Add to calendar'),
            href: bookingCalendar.url({ booking: id }),
            icon: CalendarPlus,
            download: true,
        },
        props.actions.can_reschedule && {
            key: 'reschedule',
            label: t('Request a new time'),
            href: reschedule.url({ booking: id }),
            icon: CalendarClock,
        },
        props.actions.has_receipt && {
            key: 'receipt',
            label: t('View receipt'),
            href: receipt.url({ booking: id }),
            icon: Receipt,
        },
        props.canReview && {
            key: 'review',
            label: t('Write a review'),
            href: '#review',
            icon: Star,
        },
        {
            key: 'support',
            label: t('Get help with this booking'),
            href: supportRoute.url({}, { query: { booking: id } }),
            icon: LifeBuoy,
        },
        props.actions.can_cancel && {
            key: 'cancel',
            label:
                props.actions.cancel_mode !== 'withdraw'
                    ? t('Cancel booking')
                    : props.actions.can_pay
                      ? t('Decline offer')
                      : t('Withdraw request'),
            href: cancel.url({ booking: id }),
            icon: XCircle,
            tone: 'danger',
        },
    ];

    return list.filter((item): item is Action => item !== false);
});

const itemClass = (item: Action) =>
    item.tone === 'primary'
        ? 'border-transparent bg-gold font-semibold text-gold-foreground hover:brightness-105'
        : item.tone === 'danger'
          ? 'border-vermilion/30 text-vermilion hover:bg-vermilion/8'
          : 'border-border hover:border-primary/40 hover:bg-muted/60';
</script>

<template>
    <section
        aria-labelledby="actions-heading"
        class="rounded-2xl border border-border bg-card p-4 sm:p-5"
    >
        <h2 id="actions-heading" class="mb-3 text-sm font-semibold">
            {{ t('Manage booking') }}
        </h2>
        <ul class="grid gap-2 sm:grid-cols-2 xl:grid-cols-1">
            <li v-for="item in items" :key="item.key">
                <a
                    v-if="item.download || item.href.startsWith('#')"
                    :href="item.href"
                    :download="item.download || undefined"
                    class="flex min-h-11 items-center gap-2.5 rounded-xl border px-3 text-sm font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :class="itemClass(item)"
                >
                    <component
                        :is="item.icon"
                        class="size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    {{ item.label }}
                </a>
                <Link
                    v-else
                    :href="item.href"
                    :method="item.post ? 'post' : 'get'"
                    :as="item.post ? 'button' : 'a'"
                    class="flex min-h-11 w-full items-center gap-2.5 rounded-xl border px-3 text-sm font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :class="itemClass(item)"
                >
                    <component
                        :is="item.icon"
                        class="size-4 shrink-0"
                        :class="item.tone ? '' : 'text-primary'"
                        aria-hidden="true"
                    />
                    {{ item.label }}
                </Link>
            </li>
        </ul>
        <p v-if="actions.can_rebook" class="mt-3 text-xs text-muted-foreground">
            {{
                t(
                    'Book again copies your details from this booking. You choose a new date and review everything before sending.',
                )
            }}
        </p>
        <p
            v-if="booking.status === 'confirmed' && !actions.can_reschedule"
            class="mt-3 text-xs text-muted-foreground"
        >
            {{
                t(
                    'Online reschedule requests close 24 hours before the appointment. Contact support for urgent changes.',
                )
            }}
        </p>
    </section>
</template>
