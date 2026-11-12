<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarClock,
    Clock,
    History,
    PauseCircle,
    ShieldCheck,
    UserCheck,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import ModeChip from '@/components/site/ModeChip.vue';
import CoverageNote from '@/components/services/CoverageNote.vue';
import NextAvailable from '@/components/services/NextAvailable.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { AvailabilityHint, Coverage, SavedDraft } from '@/types/services';
import type { DeliveryMode } from '@/types/domain';

const props = defineProps<{
    priceLabel: string;
    pricingType: 'fixed' | 'quote';
    durationMinutes: number;
    leadTimeHours: number;
    modes: DeliveryMode[];
    acceptingRequests: boolean;
    coverage?: Coverage | null;
    href: string;
    ctaLabel: string;
    assignmentNote?: string | null;
    nextAvailable?: AvailabilityHint | null;
    savedDraft?: SavedDraft | null;
    /** Hint shown for services that can be booked for someone else. */
    familyHint?: string | null;
}>();

const { t } = useTrans();
const { duration, dateTime } = useFormat();

const leadLabel = computed(() => {
    const days = Math.ceil(props.leadTimeHours / 24);

    if (props.leadTimeHours >= 48) {
        return t('Book at least :days days ahead', { days });
    }

    return props.leadTimeHours >= 24
        ? t('Book at least a day ahead')
        : t('Book at least :hours hours ahead', { hours: props.leadTimeHours });
});
</script>

<template>
    <aside
        class="ring-gradient relative overflow-hidden rounded-2xl border border-border bg-card p-6"
    >
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-24 bg-gradient-to-b from-primary/10 to-transparent"
            aria-hidden="true"
        />
        <div class="relative flex flex-col gap-5">
            <div>
                <p
                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{
                        pricingType === 'fixed'
                            ? t('Total price')
                            : t('Pricing')
                    }}
                </p>
                <p
                    class="mt-1 text-3xl font-bold"
                    :class="pricingType === 'fixed' ? '' : 'text-gold'"
                >
                    {{
                        pricingType === 'fixed'
                            ? priceLabel
                            : t('Quote after review')
                    }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{
                        pricingType === 'fixed'
                            ? t(
                                  'All-inclusive for the listed scope. You pay only after we confirm the provider and time.',
                              )
                            : t(
                                  'Operations reviews your details and sends one exact, itemised offer. Nothing is charged before you accept it.',
                              )
                    }}
                </p>
            </div>

            <ul class="flex flex-col gap-2.5 text-sm">
                <li class="flex items-center gap-2.5">
                    <Clock class="size-4 text-gold" aria-hidden="true" />
                    {{
                        t('About :duration', {
                            duration: duration(durationMinutes),
                        })
                    }}
                </li>
                <li class="flex items-center gap-2.5">
                    <CalendarClock
                        class="size-4 text-gold"
                        aria-hidden="true"
                    />
                    {{ leadLabel }}
                </li>
                <li v-if="assignmentNote" class="flex items-start gap-2.5">
                    <UserCheck
                        class="mt-0.5 size-4 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    {{ assignmentNote }}
                </li>
            </ul>

            <div class="flex flex-wrap gap-1.5">
                <ModeChip v-for="mode in modes" :key="mode" :mode="mode" />
            </div>

            <CoverageNote v-if="coverage" :coverage="coverage" />

            <NextAvailable
                v-if="acceptingRequests && nextAvailable !== undefined"
                :hint="nextAvailable"
                size="md"
            />

            <div
                v-if="acceptingRequests && savedDraft"
                class="flex flex-col gap-2 rounded-xl border border-gold/40 bg-gold/8 p-3 text-sm"
                role="status"
            >
                <p class="flex items-start gap-2 font-semibold">
                    <History
                        class="mt-0.5 size-4 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    {{ t('You have an unfinished request') }}
                </p>
                <p
                    v-if="savedDraft.expires_at"
                    class="text-xs text-muted-foreground"
                >
                    {{
                        t('Saved on this device until :time.', {
                            time: dateTime(savedDraft.expires_at),
                        })
                    }}
                </p>
                <Button as-child variant="outline" class="h-10 w-full">
                    <Link :href="savedDraft.resume_url">
                        {{ t('Continue where you left off') }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </Button>
            </div>

            <template v-if="acceptingRequests">
                <Button as-child size="lg" class="h-12 w-full text-base">
                    <Link :href="href">
                        {{ ctaLabel }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </Button>
                <p
                    v-if="familyHint"
                    class="flex items-start gap-2 text-xs text-muted-foreground"
                >
                    <Users
                        class="mt-0.5 size-3.5 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    {{ familyHint }}
                </p>
                <p class="flex items-start gap-2 text-xs text-muted-foreground">
                    <ShieldCheck
                        class="mt-0.5 size-3.5 shrink-0 text-success"
                        aria-hidden="true"
                    />
                    {{
                        t(
                            'Requesting is free. No payment until you accept an exact offer.',
                        )
                    }}
                </p>
            </template>
            <div
                v-else
                class="flex items-start gap-2.5 rounded-xl border border-warning/35 bg-warning/8 p-3 text-sm"
                role="status"
            >
                <PauseCircle
                    class="mt-0.5 size-4 shrink-0 text-warning"
                    aria-hidden="true"
                />
                <div>
                    <p class="font-semibold">
                        {{ t('Not taking new requests') }}
                    </p>
                    <p class="text-muted-foreground">
                        {{
                            t(
                                'This offer is paused. Please check back later or explore similar services.',
                            )
                        }}
                    </p>
                </div>
            </div>
        </div>
    </aside>
</template>
