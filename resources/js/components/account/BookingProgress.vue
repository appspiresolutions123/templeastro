<script setup lang="ts">
import { Check, CircleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';
import type { BookingStatusValue } from '@/types/domain';

/**
 * Where a booking is in its journey: request → offer → payment → confirmed → completed.
 * Bookings that ended early (cancelled, withdrawn, expired…) are explained by the next-step card instead.
 */
const props = defineProps<{ status: BookingStatusValue; label: string }>();

const { t } = useTrans();

const steps = computed(() => [
    t('Requested'),
    t('Offer'),
    t('Payment'),
    t('Confirmed'),
    t('Completed'),
]);

const position: Partial<Record<BookingStatusValue, number>> = {
    draft: 0,
    submitted: 0,
    under_review: 0,
    awaiting_clarification: 0,
    offer_issued: 1,
    awaiting_payment: 2,
    paid_needs_resolution: 2,
    confirmed: 3,
    reschedule_requested: 3,
    cancellation_requested: 3,
    in_progress: 4,
    completed: 5,
};

const current = computed(() => position[props.status]);
const needsAttention = computed(() =>
    [
        'awaiting_clarification',
        'offer_issued',
        'awaiting_payment',
        'paid_needs_resolution',
    ].includes(props.status),
);
</script>

<template>
    <div
        v-if="current !== undefined"
        class="rounded-2xl border border-border bg-card px-4 py-4 sm:px-6"
    >
        <p class="sr-only">
            {{ t('Booking progress: :status', { status: label }) }}
        </p>
        <ol class="grid grid-cols-5 gap-1" aria-hidden="true">
            <li
                v-for="(step, index) in steps"
                :key="step"
                class="relative flex flex-col items-center gap-1.5 text-center"
            >
                <span
                    v-if="index > 0"
                    class="absolute top-3.5 right-1/2 -z-0 h-0.5 w-full -translate-y-1/2"
                    :class="index <= current ? 'bg-success/60' : 'bg-border'"
                />
                <span
                    class="relative z-10 grid size-7 place-items-center rounded-full text-xs font-semibold ring-1 transition"
                    :class="
                        index < current
                            ? 'bg-success/20 text-success ring-success/50'
                            : index === current
                              ? needsAttention
                                  ? 'bg-gold text-gold-foreground shadow-[0_0_0_4px_rgb(255_197_61/0.18)] ring-gold'
                                  : 'bg-primary text-primary-foreground shadow-[0_0_0_4px_var(--glow-blue)] ring-primary'
                              : 'bg-background text-muted-foreground ring-border'
                    "
                >
                    <Check v-if="index < current" class="size-3.5" />
                    <CircleAlert
                        v-else-if="index === current && needsAttention"
                        class="size-3.5"
                    />
                    <span v-else>{{ index + 1 }}</span>
                </span>
                <span
                    class="max-w-full text-[10px] leading-tight tracking-tight min-[400px]:text-[11px] sm:text-xs sm:tracking-normal"
                    :class="
                        index === current
                            ? 'font-semibold text-foreground'
                            : index < current
                              ? 'text-foreground/80'
                              : 'text-muted-foreground'
                    "
                    >{{ step }}</span
                >
            </li>
        </ol>
    </div>
</template>
