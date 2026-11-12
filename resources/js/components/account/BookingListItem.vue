<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, ChevronRight, RotateCcw } from '@lucide/vue';
import { computed } from 'vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { bookAgain, show as bookingShow } from '@/routes/account/bookings';
import type { AccountBookingItem } from '@/types/account';
import AppointmentTime from './AppointmentTime.vue';
import { domainIcon } from './helpers';

const props = defineProps<{
    booking: AccountBookingItem;
    highlight?: boolean;
    compact?: boolean;
}>();

const { t, locale } = useTrans();

const icon = computed(() => domainIcon(props.booking.domain));

const detailUrl = computed(() =>
    bookingShow.url({ booking: props.booking.id }),
);

const actionUrl = computed(() =>
    props.booking.next_action?.kind === 'checkout'
        ? localePath(locale.value, `/checkout/${props.booking.id}`)
        : `${detailUrl.value}#next-step`,
);
</script>

<template>
    <article
        class="group relative flex flex-col gap-3 rounded-2xl border bg-card transition sm:flex-row sm:items-center sm:gap-4"
        :class="[
            compact ? 'p-3.5 sm:p-4' : 'p-4 sm:p-5',
            highlight
                ? 'border-gold/40 bg-gold/[0.03] ring-1 ring-gold/15'
                : 'border-border hover:border-primary/40 hover:bg-muted/20',
        ]"
    >
        <div class="flex min-w-0 flex-1 items-start gap-3.5 sm:items-center">
            <span
                class="grid shrink-0 place-items-center rounded-xl bg-gradient-to-br from-primary/25 to-vermilion/15 ring-1 ring-primary/25"
                :class="compact ? 'size-10' : 'size-11'"
                aria-hidden="true"
            >
                <component :is="icon" class="size-5 text-gold" />
            </span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <StatusBadge
                        :tone="booking.tone"
                        :label="booking.status_label"
                    />
                    <span class="text-xs text-muted-foreground"
                        >{{ booking.domain_label }} ·
                        <span class="font-mono">{{
                            booking.reference
                        }}</span></span
                    >
                </div>
                <h3 class="mt-1 truncate font-semibold">
                    <Link
                        :href="detailUrl"
                        class="after:absolute after:inset-0 after:rounded-2xl focus-visible:outline-none focus-visible:after:ring-[3px] focus-visible:after:ring-ring/50"
                        >{{ booking.service.title }}</Link
                    >
                </h3>
                <div
                    class="mt-0.5 flex flex-wrap gap-x-2 gap-y-0.5 text-sm text-muted-foreground"
                >
                    <AppointmentTime
                        :start="booking.scheduled_start"
                        :timezone="booking.timezone"
                        :preferred-date="booking.preferred_date"
                        :preferred-window="
                            compact ? null : booking.preferred_window
                        "
                        :hint="false"
                    />
                    <span v-if="booking.mode_label && !compact"
                        >· {{ booking.mode_label }}</span
                    >
                    <span v-if="booking.provider_name"
                        >· {{ booking.provider_name }}</span
                    >
                </div>
            </div>
        </div>
        <div class="relative z-10 flex shrink-0 items-center gap-2">
            <Link
                v-if="booking.next_action"
                :href="actionUrl"
                class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl bg-gold px-4 text-sm font-semibold text-gold-foreground transition hover:brightness-105 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none sm:w-auto"
            >
                {{ booking.next_action.label }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
            <Link
                v-else-if="booking.can_rebook && !compact"
                :href="bookAgain.url({ booking: booking.id })"
                method="post"
                as="button"
                class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl border border-border px-4 text-sm font-medium transition hover:border-primary/40 hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none sm:w-auto"
            >
                <RotateCcw class="size-4 text-primary" aria-hidden="true" />
                {{ t('Book again') }}
            </Link>
            <ChevronRight
                v-else
                class="hidden size-5 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-foreground sm:block"
                :aria-label="t('Open booking')"
            />
        </div>
    </article>
</template>
