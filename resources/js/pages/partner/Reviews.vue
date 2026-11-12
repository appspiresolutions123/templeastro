<script setup lang="ts">
/*
 * The partner's published reviews with a rating summary and the replies the Temple Astro team
 * posted. Read-only: partners cannot edit, hide or reply to reviews from the portal.
 */
import { Head } from '@inertiajs/vue3';
import { MessageSquareQuote, SearchX, Star } from '@lucide/vue';
import { computed } from 'vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import FilterField from '@/components/partner/FilterField.vue';
import ListSkeleton from '@/components/partner/ListSkeleton.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import PartnerPagination from '@/components/partner/PartnerPagination.vue';
import PartnerToolbar from '@/components/partner/PartnerToolbar.vue';
import { usePartnerFilters } from '@/components/partner/usePartnerFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { Pagination } from '@/types/partner';

type ReviewRow = {
    id: number;
    rating: number;
    title: string;
    body: string;
    language: string;
    author: string;
    service: string | null;
    created_at: string | null;
    reply: string | null;
    replied_at: string | null;
};

const props = defineProps<{
    filters: { rating: string; reply: string; sort: string };
    summary: {
        count: number;
        average: number | null;
        minimum: number;
        replied: number;
        distribution: { rating: number; count: number }[];
    };
    reviews: ReviewRow[];
    pagination: Pagination;
}>();

const { t } = useTrans();
const { date } = useFormat();
const { filters, apply, clear, activeCount, loading } = usePartnerFilters(
    '/partner/reviews',
    { ...props.filters },
    ['sort'],
);

const ratingOptions = computed(() =>
    [5, 4, 3, 2, 1].map((stars) => ({
        value: String(stars),
        label: t(':count stars', { count: stars }),
    })),
);
const replyOptions = computed(() => [
    { value: 'with', label: t('With a team reply') },
    { value: 'without', label: t('Without a reply') },
]);
const sortOptions = computed(() => [
    { value: 'highest', label: t('Highest rating first') },
    { value: 'lowest', label: t('Lowest rating first') },
]);

const widest = computed(() =>
    Math.max(1, ...props.summary.distribution.map((row) => row.count)),
);
</script>

<template>
    <Head :title="t('Reviews')" />

    <div class="flex flex-col gap-5">
        <PartnerPageHeader
            :title="t('Reviews')"
            :description="
                t(
                    'Published reviews from devotees after a completed booking. The Temple Astro team checks every review before it is shown and posts any replies.',
                )
            "
        />

        <section
            class="grid gap-4 rounded-2xl border border-border bg-card p-5 md:grid-cols-[14rem_minmax(0,1fr)]"
            :aria-label="t('Rating summary')"
        >
            <div class="flex flex-col justify-center">
                <template v-if="summary.average !== null">
                    <p class="flex items-baseline gap-2">
                        <span class="text-4xl font-bold tabular-nums">{{
                            summary.average.toFixed(1)
                        }}</span>
                        <span class="text-sm text-muted-foreground">/ 5</span>
                    </p>
                    <p
                        class="mt-1 flex gap-0.5"
                        :aria-label="
                            t('Average rating :rating out of 5', {
                                rating: summary.average.toFixed(1),
                            })
                        "
                    >
                        <Star
                            v-for="i in 5"
                            :key="i"
                            class="size-4"
                            :class="
                                i <= Math.round(summary.average)
                                    ? 'fill-gold text-gold'
                                    : 'text-muted-foreground/40'
                            "
                            aria-hidden="true"
                        />
                    </p>
                </template>
                <p v-else class="text-sm text-muted-foreground">
                    {{
                        t(
                            'An average rating appears once you have :count published reviews.',
                            { count: summary.minimum },
                        )
                    }}
                </p>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{
                        summary.count === 1
                            ? t('1 published review')
                            : t(':count published reviews', {
                                  count: summary.count,
                              })
                    }}
                    ·
                    {{ t(':count with a reply', { count: summary.replied }) }}
                </p>
            </div>
            <ul class="grid gap-1.5" :aria-label="t('Reviews by rating')">
                <li
                    v-for="row in summary.distribution"
                    :key="row.rating"
                    class="flex items-center gap-3 text-sm"
                >
                    <span
                        class="inline-flex w-10 shrink-0 items-center gap-1 tabular-nums"
                        >{{ row.rating }}
                        <Star
                            class="size-3.5 fill-gold text-gold"
                            aria-hidden="true"
                    /></span>
                    <span
                        class="h-2 flex-1 overflow-hidden rounded-full bg-muted"
                        aria-hidden="true"
                    >
                        <span
                            class="block h-full rounded-full bg-gold/80"
                            :style="{
                                width: `${(row.count / widest) * 100}%`,
                            }"
                        />
                    </span>
                    <span
                        class="w-8 text-right text-xs text-muted-foreground tabular-nums"
                        >{{ row.count }}</span
                    >
                </li>
            </ul>
        </section>

        <PartnerToolbar
            v-if="summary.count"
            :label="t('Filter reviews')"
            :active="activeCount"
            @clear="clear"
        >
            <FilterField id="review-rating" :label="t('Rating')">
                <NativeSelect
                    id="review-rating"
                    v-model="filters.rating"
                    :options="ratingOptions"
                    :placeholder="t('All ratings')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="review-reply" :label="t('Reply')" wide>
                <NativeSelect
                    id="review-reply"
                    v-model="filters.reply"
                    :options="replyOptions"
                    :placeholder="t('All reviews')"
                    @change="apply()"
                />
            </FilterField>
            <FilterField id="review-sort" :label="t('Sort')" wide>
                <NativeSelect
                    id="review-sort"
                    v-model="filters.sort"
                    :options="sortOptions"
                    :placeholder="t('Newest first')"
                    @change="apply()"
                />
            </FilterField>
        </PartnerToolbar>

        <ListSkeleton v-if="loading" />

        <template v-else>
            <EmptyState
                v-if="!reviews.length"
                :icon="activeCount ? SearchX : MessageSquareQuote"
                :title="
                    activeCount
                        ? t('No reviews match')
                        : t('No published reviews yet')
                "
                :description="
                    activeCount
                        ? t('Try another rating or clear the filters.')
                        : t(
                              'Devotees can review a booking after it is completed. Reviews appear here once the team publishes them.',
                          )
                "
            >
                <Button v-if="activeCount" variant="outline" @click="clear">{{
                    t('Clear filters')
                }}</Button>
            </EmptyState>

            <ul v-else class="grid gap-3">
                <li
                    v-for="review in reviews"
                    :key="review.id"
                    class="rounded-2xl border border-border bg-card p-5"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p
                            class="flex gap-0.5"
                            :aria-label="
                                t(':rating out of 5 stars', {
                                    rating: review.rating,
                                })
                            "
                        >
                            <Star
                                v-for="i in 5"
                                :key="i"
                                class="size-4"
                                :class="
                                    i <= review.rating
                                        ? 'fill-gold text-gold'
                                        : 'text-muted-foreground/40'
                                "
                                aria-hidden="true"
                            />
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ review.author }} ·
                            {{ date(review.created_at) }}
                        </p>
                    </div>
                    <h2 class="mt-2 font-semibold">{{ review.title }}</h2>
                    <p
                        v-if="review.service"
                        class="text-xs text-muted-foreground"
                    >
                        {{ review.service }}
                    </p>
                    <p
                        class="mt-2 text-sm whitespace-pre-line"
                        :lang="review.language"
                    >
                        {{ review.body }}
                    </p>
                    <div
                        v-if="review.reply"
                        class="mt-4 rounded-xl border-l-2 border-gold/60 bg-muted/30 px-4 py-3 text-sm"
                    >
                        <p class="text-xs font-semibold text-gold">
                            {{ t('Reply posted by the Temple Astro team') }}
                            <span
                                v-if="review.replied_at"
                                class="font-normal text-muted-foreground"
                                >· {{ date(review.replied_at) }}</span
                            >
                        </p>
                        <p class="mt-1 whitespace-pre-line">
                            {{ review.reply }}
                        </p>
                    </div>
                </li>
            </ul>

            <PartnerPagination :pagination="pagination" />
        </template>
    </div>
</template>
