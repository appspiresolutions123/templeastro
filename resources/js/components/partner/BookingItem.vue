<script setup lang="ts">
/*
 * One assigned booking as a row: a date tile, the service and where/how, its status and,
 * when the booking is confirmed but not yet acknowledged, an inline Acknowledge button.
 */
import { Link, router } from '@inertiajs/vue3';
import { CheckCircle2, ChevronRight, Clock, MapPin } from '@lucide/vue';
import { computed, ref } from 'vue';
import { acknowledge } from '@/actions/App/Http/Controllers/Partner/BookingController';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { usePartner } from '@/components/partner/usePartner';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PartnerBookingRow } from '@/types/partner';

const props = withDefaults(
    defineProps<{ booking: PartnerBookingRow; compact?: boolean }>(),
    { compact: false },
);

const { t } = useTrans();
const { date, time, zoneLabel } = useFormat();
const busy = ref(false);

const { timeStateLabel } = usePartner();

/** Firm time, else the offered time, else the requested day. */
const start = computed(
    () => props.booking.scheduled_start ?? props.booking.offer_start,
);
const day = computed(() => start.value ?? props.booking.preferred_date);

const acknowledgeBooking = () =>
    router.post(
        acknowledge.url(props.booking.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
</script>

<template>
    <div
        class="group relative flex items-center gap-3 px-4 py-3 transition hover:bg-muted/30 sm:gap-4 sm:px-5"
    >
        <div
            class="grid w-12 shrink-0 place-items-center rounded-xl border border-border bg-background/60 py-1.5 text-center leading-none"
            aria-hidden="true"
        >
            <template v-if="day">
                <span
                    class="text-[10px] font-semibold tracking-wide text-gold uppercase"
                    >{{
                        date(day, { weekday: 'short' }, booking.timezone)
                    }}</span
                >
                <span class="mt-1 text-lg font-bold tabular-nums">{{
                    date(day, { day: 'numeric' }, booking.timezone)
                }}</span>
                <span class="mt-0.5 text-[10px] text-muted-foreground">{{
                    date(day, { month: 'short' }, booking.timezone)
                }}</span>
            </template>
            <span v-else class="py-2 text-xs text-muted-foreground">—</span>
        </div>

        <div class="min-w-0 flex-1">
            <Link
                :href="`/partner/bookings/${booking.id}`"
                class="block truncate font-medium after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:rounded-xl focus-visible:after:ring-2 focus-visible:after:ring-ring"
                >{{ booking.service ?? t('Booking') }}</Link
            >
            <p
                class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground"
            >
                <span class="inline-flex items-center gap-1 whitespace-nowrap">
                    <Clock class="size-3.5" aria-hidden="true" />
                    <template v-if="start"
                        >{{ time(start, booking.timezone) }}
                        {{ zoneLabel(booking.timezone) }}</template
                    >
                    <template v-else>{{ t('Time not fixed yet') }}</template>
                </span>
                <span
                    v-if="start && booking.time_state !== 'scheduled'"
                    class="text-gold"
                    >{{ timeStateLabel(booking.time_state) }}</span
                >
                <span
                    v-if="booking.mode_label || booking.city"
                    class="inline-flex min-w-0 items-center gap-1"
                >
                    <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{
                        [booking.mode_label, booking.city]
                            .filter(Boolean)
                            .join(' · ')
                    }}</span>
                </span>
                <span v-if="!compact" class="font-mono text-[11px]">{{
                    booking.reference
                }}</span>
            </p>
            <div class="mt-2 flex flex-wrap gap-1.5 sm:hidden">
                <StatusBadge
                    :tone="booking.tone"
                    :label="booking.status_label"
                />
            </div>
        </div>

        <div class="relative z-10 flex shrink-0 items-center gap-2">
            <StatusBadge
                class="hidden sm:inline-flex"
                :tone="booking.tone"
                :label="booking.status_label"
            />
            <Button
                v-if="booking.can_acknowledge"
                size="sm"
                :disabled="busy"
                @click="acknowledgeBooking"
            >
                <Spinner v-if="busy" />
                <CheckCircle2 v-else aria-hidden="true" />
                <span class="hidden sm:inline">{{ t('Acknowledge') }}</span>
                <span class="sr-only sm:hidden">{{ t('Acknowledge') }}</span>
            </Button>
            <ChevronRight
                v-else
                class="size-4 text-muted-foreground transition group-hover:translate-x-0.5"
                aria-hidden="true"
            />
        </div>
    </div>
</template>
