<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    ChevronDown,
    Clock,
    CreditCard,
    LifeBuoy,
    RotateCcw,
} from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import type { WizardService } from '@/types/services';

export type SummaryRow = { label: string; value: string | null | undefined };

/**
 * Booking summary kept in view through the wizard: sticky on large screens and a
 * collapsible panel above the form on small screens. Trust cues come from the
 * service's own policy and pricing — nothing here is invented.
 */
const props = withDefaults(
    defineProps<{ service: WizardService; rows?: SummaryRow[] }>(),
    { rows: () => [] },
);

const page = usePage();
const { t } = useTrans();
const { duration } = useFormat();

const isFixed = computed(() => props.service.pricing_type === 'fixed');
const filledRows = computed(() => props.rows.filter((row) => !!row.value));

const providerNoun = computed(
    () =>
        ({
            pooja: t('Verified priests only'),
            astrology: t('Verified astrologers only'),
            vastu: t('Verified Vastu experts only'),
        })[props.service.domain] ?? t('Verified providers only'),
);

/** Longest window with a full refund, read from the published policy tiers. */
const fullRefund = computed(() => {
    const tiers = props.service.policy?.tiers ?? [];
    const full = tiers
        .filter((tier) => tier.refund_percent >= 100)
        .sort((a, b) => a.hours_before - b.hours_before)[0];

    return full ?? null;
});

const cues = computed(() => [
    { icon: BadgeCheck, text: providerNoun.value },
    {
        icon: CreditCard,
        text: t(
            'Nothing is charged now — you pay only after accepting the exact offer',
        ),
    },
    ...(fullRefund.value
        ? [
              {
                  icon: RotateCcw,
                  text:
                      fullRefund.value.hours_before > 0
                          ? t(
                                'Full refund if you cancel :hours+ hours before',
                                {
                                    hours: fullRefund.value.hours_before,
                                },
                            )
                          : t('Full refund on cancellation'),
              },
          ]
        : []),
]);
</script>

<template>
    <div class="contents">
        <!-- Small screens: collapsible summary above the form -->
        <details
            class="group rounded-2xl border border-border bg-card/80 lg:hidden"
        >
            <summary
                class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 [&::-webkit-details-marker]:hidden"
            >
                <span class="min-w-0">
                    <span
                        class="block text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >{{ t('Booking summary') }}</span
                    >
                    <span class="block truncate font-semibold">{{
                        service.title
                    }}</span>
                </span>
                <span class="flex shrink-0 items-center gap-2">
                    <span
                        class="font-bold"
                        :class="isFixed ? '' : 'text-sm text-gold'"
                        >{{
                            isFixed
                                ? service.price_label
                                : t('Quote after review')
                        }}</span
                    >
                    <ChevronDown
                        class="size-4 text-muted-foreground transition group-open:rotate-180"
                        aria-hidden="true"
                    />
                </span>
            </summary>
            <div class="border-t border-border px-4 pt-3 pb-4">
                <dl v-if="filledRows.length" class="grid gap-2 text-sm">
                    <div
                        v-for="row in filledRows"
                        :key="row.label"
                        class="flex justify-between gap-3"
                    >
                        <dt class="text-muted-foreground">{{ row.label }}</dt>
                        <dd class="text-right font-medium">{{ row.value }}</dd>
                    </div>
                </dl>
                <ul class="mt-3 grid gap-2 text-xs text-muted-foreground">
                    <li
                        v-for="cue in cues"
                        :key="cue.text"
                        class="flex items-start gap-2"
                    >
                        <component
                            :is="cue.icon"
                            class="mt-px size-3.5 shrink-0 text-success"
                            aria-hidden="true"
                        />
                        {{ cue.text }}
                    </li>
                </ul>
            </div>
        </details>

        <!-- Large screens: sticky summary card -->
        <aside
            class="hidden flex-col gap-4 lg:sticky lg:top-32 lg:col-start-2 lg:row-start-1 lg:flex lg:self-start"
            :aria-label="t('Booking summary')"
        >
            <section
                class="ring-gradient overflow-hidden rounded-2xl border border-border bg-card"
            >
                <div
                    class="relative h-24 overflow-hidden"
                    :style="{
                        background: `linear-gradient(135deg, ${service.accent ?? '#2f5bff'}55, transparent 70%)`,
                    }"
                >
                    <img
                        v-if="service.image_url"
                        :src="service.image_url"
                        alt=""
                        class="absolute inset-0 size-full object-cover opacity-40"
                    />
                    <div
                        class="absolute inset-0 bg-gradient-to-t from-card to-transparent"
                        aria-hidden="true"
                    />
                    <p
                        v-if="service.category"
                        class="absolute bottom-3 left-5 rounded-full border border-border/70 bg-background/70 px-2.5 py-0.5 text-xs font-medium backdrop-blur"
                    >
                        {{ service.category.name }}
                    </p>
                </div>
                <div class="flex flex-col gap-4 p-5 pt-3">
                    <div>
                        <h2 class="text-lg leading-snug font-semibold">
                            {{ service.title }}
                        </h2>
                        <p
                            class="mt-1 inline-flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <Clock class="size-3.5" aria-hidden="true" />
                            {{ duration(service.duration_minutes) }}
                        </p>
                    </div>

                    <dl
                        v-if="filledRows.length"
                        class="grid gap-2 border-t border-border pt-4 text-sm"
                    >
                        <div
                            v-for="row in filledRows"
                            :key="row.label"
                            class="flex justify-between gap-3"
                        >
                            <dt class="text-muted-foreground">
                                {{ row.label }}
                            </dt>
                            <dd class="text-right font-medium">
                                {{ row.value }}
                            </dd>
                        </div>
                    </dl>

                    <div class="border-t border-border pt-4">
                        <p
                            class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ isFixed ? t('Total price') : t('Pricing') }}
                        </p>
                        <p
                            class="text-2xl font-bold"
                            :class="isFixed ? '' : 'text-gold'"
                        >
                            {{
                                isFixed
                                    ? service.price_label
                                    : t('Exact quote after review')
                            }}
                        </p>
                    </div>

                    <ul class="grid gap-2.5 text-sm text-muted-foreground">
                        <li
                            v-for="cue in cues"
                            :key="cue.text"
                            class="flex items-start gap-2.5"
                        >
                            <component
                                :is="cue.icon"
                                class="mt-0.5 size-4 shrink-0 text-success"
                                aria-hidden="true"
                            />
                            {{ cue.text }}
                        </li>
                    </ul>
                </div>
            </section>
            <Link
                :href="localePath(page.props.locale, '/help')"
                class="inline-flex items-center gap-2 self-start rounded-full px-3 py-1.5 text-sm text-muted-foreground transition hover:bg-muted hover:text-foreground"
            >
                <LifeBuoy class="size-4 text-gold" aria-hidden="true" />
                {{ t('Questions? Visit the help centre') }}
            </Link>
        </aside>
    </div>
</template>
