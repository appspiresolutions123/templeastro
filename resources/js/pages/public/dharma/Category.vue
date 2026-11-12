<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { BookX, SearchX } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ArticleCard from '@/components/cards/ArticleCard.vue';
import ActiveFilters from '@/components/public/ActiveFilters.vue';
import ListingToolbar from '@/components/public/ListingToolbar.vue';
import SeoHead from '@/components/public/SeoHead';
import FilterChips from '@/components/services/FilterChips.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import Pagination from '@/components/site/Pagination.vue';
import SkeletonCards from '@/components/site/SkeletonCards.vue';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    category as categoryRoute,
    index as dharmaIndex,
} from '@/routes/dharma';
import type { ArticleCard as ArticleCardType, Paginated } from '@/types/domain';
import type { LibraryCategoryCard, SeoMeta } from '@/types/public';

type LibraryFilters = {
    q: string;
    type: string | null;
    tradition: string | null;
    length: string | null;
    sort: string;
};

const props = defineProps<{
    seo: SeoMeta;
    category: LibraryCategoryCard;
    articles: Paginated<ArticleCardType>;
    filters: LibraryFilters;
    facets: { types: string[]; traditions: string[] };
    publishedCount: number;
    categories: LibraryCategoryCard[];
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const state = reactive<LibraryFilters>({ ...props.filters });
watch(
    () => props.filters,
    (filters) => Object.assign(state, filters),
);
const loading = ref(false);

const hasFilters = computed(
    () =>
        state.type !== null ||
        state.tradition !== null ||
        state.length !== null ||
        state.q !== '',
);

const lengthLabels = computed<Record<string, string>>(() => ({
    quick: t('Quick read (≤ 5 min)'),
    medium: t('6–10 min'),
    long: t('Long read (10+ min)'),
}));

const lengthOptions = computed(() => [
    { value: null, label: t('Any length') },
    ...Object.entries(lengthLabels.value).map(([value, label]) => ({
        value,
        label,
    })),
]);

const sortOptions = computed(() => [
    { value: 'newest', label: t('Newest') },
    { value: 'title', label: t('A–Z') },
    { value: 'shortest', label: t('Shortest read') },
]);

const chips = computed(() => {
    const list: { key: string; label: string }[] = [];

    if (state.q) {
        list.push({ key: 'q', label: `“${state.q}”` });
    }

    if (state.type) {
        list.push({
            key: 'type',
            label: t(typeLabels[state.type] ?? state.type),
        });
    }

    if (state.tradition) {
        list.push({ key: 'tradition', label: t(state.tradition) });
    }

    if (state.length) {
        list.push({
            key: 'length',
            label: lengthLabels.value[state.length] ?? state.length,
        });
    }

    return list;
});

const typeLabels: Record<string, string> = {
    article: 'Articles',
    verse: 'Verses',
};

const typeOptions = computed(() => [
    { value: null, label: t('All types') },
    ...props.facets.types.map((value) => ({
        value,
        label: t(typeLabels[value] ?? value),
    })),
]);

const traditionOptions = computed(() => [
    { value: null, label: t('Any tradition') },
    ...props.facets.traditions.map((value) => ({ value, label: t(value) })),
]);

/** Re-request the first page with the filters mirrored in the query string. */
function apply() {
    const query: Record<string, string> = {};

    if (state.q) {
        query.q = state.q;
    }

    if (state.length) {
        query.length = state.length;
    }

    if (state.type) {
        query.type = state.type;
    }

    if (state.tradition) {
        query.tradition = state.tradition;
    }

    if (state.sort !== 'newest') {
        query.sort = state.sort;
    }

    router.get(
        categoryRoute.url({ locale: locale.value, slug: props.category.slug }),
        query,
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        },
    );
}

function set(
    key: 'type' | 'tradition' | 'length' | 'q' | 'sort',
    value: string | null,
) {
    if (key === 'q' || key === 'sort') {
        state[key] = value ?? (key === 'q' ? '' : 'newest');
    } else {
        state[key] = value;
    }

    apply();
}

function remove(key: string) {
    set(key as 'type' | 'tradition' | 'length' | 'q', null);
}

function clearAll() {
    state.q = '';
    state.type = null;
    state.tradition = null;
    state.length = null;
    apply();
}
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        compact
        :eyebrow="t('Dharma Library')"
        :title="category.name"
        :subtitle="category.description ?? ''"
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Dharma Library'), href: dharmaIndex.url({ locale }) },
            { label: category.name },
        ]"
    />

    <nav class="border-b border-border/60" :aria-label="t('Categories')">
        <ul
            class="container-page scrollbar-none flex gap-1.5 overflow-x-auto py-3"
        >
            <li v-for="item in categories" :key="item.id" class="shrink-0">
                <Link
                    :href="categoryRoute.url({ locale, slug: item.slug })"
                    class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm font-medium transition"
                    :class="
                        item.slug === category.slug
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border hover:border-primary/50'
                    "
                    :aria-current="
                        item.slug === category.slug ? 'page' : undefined
                    "
                    >{{ item.name }}</Link
                >
            </li>
        </ul>
    </nav>

    <div class="container-page flex flex-col gap-6 py-8 sm:py-10">
        <section
            v-if="publishedCount"
            :aria-label="t('Filters')"
            class="flex flex-col gap-4 rounded-2xl border border-border bg-card/70 p-4 sm:p-5"
        >
            <ListingToolbar
                id-prefix="library"
                :search="state.q"
                :search-label="t('Search this category')"
                :search-placeholder="
                    t('Search in :category', { category: category.name })
                "
                :result-label="
                    hasFilters
                        ? t(':count of :total articles match', {
                              count: articles.total,
                              total: publishedCount,
                          })
                        : t(':count articles', { count: articles.total })
                "
                :sort="state.sort"
                :sort-options="sortOptions"
                :loading="loading"
                @search="set('q', $event)"
                @sort="set('sort', $event)"
            />
            <div
                class="grid grid-cols-1 gap-4 border-t border-border/70 pt-4 lg:grid-cols-3"
            >
                <FilterChips
                    v-if="facets.types.length > 1"
                    :label="t('Type')"
                    :options="typeOptions"
                    :model-value="state.type"
                    @update:model-value="set('type', $event)"
                />
                <FilterChips
                    :label="t('Reading time')"
                    :options="lengthOptions"
                    :model-value="state.length"
                    @update:model-value="set('length', $event)"
                />
                <FilterChips
                    v-if="facets.traditions.length"
                    :label="t('Tradition')"
                    :options="traditionOptions"
                    :model-value="state.tradition"
                    @update:model-value="set('tradition', $event)"
                />
            </div>
            <ActiveFilters :chips="chips" @remove="remove" @clear="clearAll" />
        </section>

        <SkeletonCards
            v-if="loading"
            :count="6"
            :label="t('Loading articles')"
        />
        <div
            v-else-if="articles.data.length"
            class="grid gap-4 md:grid-cols-2 lg:grid-cols-3"
        >
            <ArticleCard
                v-for="article in articles.data"
                :key="article.id"
                :article="article"
            />
        </div>
        <EmptyState
            v-else-if="publishedCount"
            :icon="SearchX"
            :title="t('No articles match these filters')"
            :description="
                t('Try another search, type, reading time or tradition.')
            "
        >
            <Button variant="outline" @click="clearAll">{{
                t('Clear all filters')
            }}</Button>
        </EmptyState>
        <EmptyState
            v-else
            :icon="BookX"
            :title="t('No reviewed articles here yet')"
            :description="
                t(
                    'Articles appear only after review. Explore another category in the meantime.',
                )
            "
        >
            <Link
                :href="dharmaIndex.url({ locale })"
                class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                >{{ t('Library home') }}</Link
            >
        </EmptyState>
        <Pagination
            v-if="!loading"
            :links="articles.links"
            :from="articles.from"
            :to="articles.to"
            :total="articles.total"
        />
    </div>
</template>
