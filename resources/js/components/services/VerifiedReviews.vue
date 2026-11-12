<script setup lang="ts">
import { BadgeCheck, MessageSquareQuote, Star } from '@lucide/vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PublicReviewSummary } from '@/types/engagement';

/*
 * Approved reviews from completed bookings only. The average appears only once enough
 * approved reviews exist; there is no rating anywhere else on listings or cards.
 */
defineProps<{ reviews: PublicReviewSummary }>();

const { t } = useTrans();
const { date } = useFormat();
</script>

<template>
    <section
        id="reviews"
        class="flex scroll-mt-32 flex-col gap-4 lg:scroll-mt-44"
        :aria-label="t('Verified reviews')"
    >
        <SectionHeading :title="t('Verified reviews')" />

        <div
            class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl border border-border bg-card p-5 text-sm"
        >
            <template v-if="reviews.average !== null">
                <span
                    class="inline-flex items-center gap-1.5 text-lg font-bold"
                >
                    <Star
                        class="size-5 fill-gold text-gold"
                        aria-hidden="true"
                    />
                    {{
                        t(':average out of 5', {
                            average: reviews.average.toFixed(1),
                        })
                    }}
                </span>
                <span class="text-muted-foreground">{{
                    t('from :count verified reviews', { count: reviews.count })
                }}</span>
            </template>
            <template v-else>
                <span class="font-semibold">{{
                    t('Not enough reviews yet')
                }}</span>
                <span class="text-muted-foreground">{{
                    reviews.count === 1
                        ? t('1 verified review')
                        : t(':count verified reviews', { count: reviews.count })
                }}</span>
            </template>
            <p class="w-full text-xs text-muted-foreground">
                {{
                    t(
                        'Only devotees with a completed booking can write a review, and our team checks each one before it is published. An average is shown once there are at least :minimum reviews.',
                        { minimum: reviews.minimum_for_average },
                    )
                }}
            </p>
        </div>

        <ul v-if="reviews.items.length" class="grid gap-3">
            <li
                v-for="review in reviews.items"
                :key="review.id"
                class="rounded-2xl border border-border bg-card p-5"
            >
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span
                        class="inline-flex items-center gap-0.5"
                        role="img"
                        :aria-label="
                            t(':rating out of 5', { rating: review.rating })
                        "
                    >
                        <Star
                            v-for="n in 5"
                            :key="n"
                            class="size-3.5"
                            :class="
                                n <= review.rating
                                    ? 'fill-gold text-gold'
                                    : 'text-muted-foreground/40'
                            "
                            aria-hidden="true"
                        />
                    </span>
                    <span
                        v-if="review.verified"
                        class="inline-flex items-center gap-1 rounded-full bg-success/12 px-2 py-0.5 text-xs font-medium text-success"
                    >
                        <BadgeCheck class="size-3.5" aria-hidden="true" />
                        {{ t('Verified booking') }}
                    </span>
                </div>
                <p class="mt-2 font-semibold">{{ review.title }}</p>
                <p
                    class="mt-1 text-sm whitespace-pre-line text-muted-foreground"
                >
                    {{ review.body }}
                </p>
                <p class="mt-3 text-xs text-muted-foreground">
                    {{ review.author }}
                    <template v-if="review.service_title">
                        · {{ review.service_title }}</template
                    >
                    <template v-if="review.date">
                        · {{ date(review.date) }}</template
                    >
                </p>
                <div
                    v-if="review.provider_reply"
                    class="mt-3 border-l-2 border-gold/50 pl-3 text-sm"
                >
                    <p
                        class="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground"
                    >
                        <MessageSquareQuote
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        {{ t('Reply from the provider') }}
                        <template v-if="review.provider_replied_at">
                            · {{ date(review.provider_replied_at) }}</template
                        >
                    </p>
                    <p class="mt-1 whitespace-pre-line">
                        {{ review.provider_reply }}
                    </p>
                </div>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('No reviews have been published yet.') }}
        </p>
    </section>
</template>
