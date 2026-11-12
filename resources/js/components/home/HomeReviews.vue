<script setup lang="ts">
import { BadgeCheck, MessageSquareQuote, Quote, Star } from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PublicReview } from '@/types/engagement';
import type { HomeSection } from '@/types/home';

/*
 * Approved reviews from completed bookings (first name and initial only). The server sends
 * none until at least three are approved, so this section is then hidden. No rating schema.
 */
const props = defineProps<{
    reviews: PublicReview[];
    content?: HomeSection | null;
}>();

const { t } = useTrans();
const { date } = useFormat();

/** Full rows only: three cards, or six once there are enough. */
const shown = computed(() =>
    props.reviews.slice(0, props.reviews.length >= 6 ? 6 : 3),
);
</script>

<template>
    <section
        class="relative isolate overflow-hidden py-16 sm:py-24"
        aria-labelledby="reviews-title"
        data-testid="home-reviews"
    >
        <div
            class="absolute inset-x-0 top-0 -z-10 h-full bg-[radial-gradient(ellipse_at_top,var(--glow-gold),transparent_60%)]"
            aria-hidden="true"
        />
        <div class="container-page">
            <div v-reveal class="max-w-2xl">
                <p
                    class="mb-3 inline-flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                >
                    <span class="h-px w-6 bg-gold/60" aria-hidden="true" />
                    {{ t(content?.eyebrow ?? 'Verified devotee reviews') }}
                </p>
                <h2
                    id="reviews-title"
                    class="text-3xl font-bold tracking-tight text-balance sm:text-4xl"
                >
                    {{
                        t(
                            content?.title ??
                                'In the words of the families we serve',
                        )
                    }}
                </h2>
                <p class="mt-3 text-muted-foreground">
                    {{
                        t(
                            content?.subtitle ??
                                'Only devotees with a completed booking can write a review, and our team checks each one before it is published.',
                        )
                    }}
                </p>
            </div>

            <ul class="mt-10 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="(review, i) in shown"
                    :key="review.id"
                    v-reveal="(i % 3) * 80"
                    class="h-full"
                >
                    <figure
                        class="relative h-full rounded-3xl border border-border bg-card/80 p-6 backdrop-blur"
                    >
                        <Quote
                            class="absolute top-5 right-5 size-8 text-gold/15"
                            aria-hidden="true"
                        />
                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-1"
                        >
                            <span
                                class="inline-flex items-center gap-0.5"
                                role="img"
                                :aria-label="
                                    t(':rating out of 5', {
                                        rating: review.rating,
                                    })
                                "
                            >
                                <Star
                                    v-for="n in 5"
                                    :key="n"
                                    class="size-4"
                                    :class="
                                        n <= review.rating
                                            ? 'fill-gold text-gold'
                                            : 'text-muted-foreground/40'
                                    "
                                    aria-hidden="true"
                                />
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-success/12 px-2 py-0.5 text-xs font-medium text-success"
                            >
                                <BadgeCheck
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ t('Verified booking') }}
                            </span>
                        </div>
                        <blockquote class="mt-4">
                            <p class="font-semibold">{{ review.title }}</p>
                            <p
                                class="mt-1.5 line-clamp-6 text-sm whitespace-pre-line text-muted-foreground"
                            >
                                {{ review.body }}
                            </p>
                        </blockquote>
                        <figcaption
                            class="mt-5 flex items-center gap-3 border-t border-border/70 pt-4"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-full bg-gradient-to-br from-gold to-vermilion text-sm font-bold text-gold-foreground"
                                aria-hidden="true"
                                >{{ review.author.charAt(0) }}</span
                            >
                            <span class="min-w-0 text-sm">
                                <span class="block font-semibold">{{
                                    review.author
                                }}</span>
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                >
                                    <template v-if="review.service_title">{{
                                        review.service_title
                                    }}</template>
                                    <template v-if="review.date">
                                        · {{ date(review.date) }}</template
                                    >
                                </span>
                            </span>
                        </figcaption>
                        <div
                            v-if="review.provider_reply"
                            class="mt-4 rounded-2xl bg-muted/60 p-3 text-sm"
                        >
                            <p
                                class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground"
                            >
                                <MessageSquareQuote
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ t('Reply from the provider') }}
                            </p>
                            <p class="mt-1 line-clamp-4 whitespace-pre-line">
                                {{ review.provider_reply }}
                            </p>
                        </div>
                    </figure>
                </li>
            </ul>
        </div>
    </section>
</template>
