<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    Flame,
    Home,
    Landmark,
    Music,
    Search,
    Sparkles,
} from '@lucide/vue';
import { ref } from 'vue';
import ArticleCard from '@/components/cards/ArticleCard.vue';
import SeoHead from '@/components/public/SeoHead';
import PageHeader from '@/components/site/PageHeader.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { search as searchRoute } from '@/routes';
import { category as categoryRoute } from '@/routes/dharma';
import type { ArticleCard as ArticleCardType } from '@/types/domain';
import type { LibraryCategoryCard, SeoMeta } from '@/types/public';

defineProps<{
    seo: SeoMeta;
    categories: LibraryCategoryCard[];
    recent: ArticleCardType[];
    verses: ArticleCardType[];
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);
const q = ref('');

const icons: Record<string, unknown> = {
    landmark: Landmark,
    sparkles: Sparkles,
    flame: Flame,
    'book-open': BookOpen,
    music: Music,
    home: Home,
};

function submit() {
    if (q.value.trim()) {
        router.get(searchRoute.url({ locale: locale.value }), {
            q: q.value.trim(),
            type: 'articles',
        });
    }
}
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :image="stock.rangoli"
        :eyebrow="t('Dharma Library')"
        :title="t('Read, reflect, understand')"
        :subtitle="
            t(
                'Curated introductions and selected verses, written and reviewed with sources. A starting point — not a claim to cover the whole tradition.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Dharma Library') },
        ]"
    >
        <form class="mt-6 max-w-xl" role="search" @submit.prevent="submit">
            <label for="library-q" class="sr-only">{{
                t('Search the library')
            }}</label>
            <div
                class="flex items-center gap-2 rounded-2xl border border-border bg-card/80 p-1.5 pl-4 focus-within:border-primary/60 focus-within:ring-4 focus-within:ring-primary/15"
            >
                <Search
                    class="size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    id="library-q"
                    v-model="q"
                    type="search"
                    class="h-10 min-w-0 flex-1 bg-transparent outline-none"
                    :placeholder="t('e.g. Gita, Ganesha, sankalpam')"
                />
                <button
                    type="submit"
                    class="h-10 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                >
                    {{ t('Search') }}
                </button>
            </div>
        </form>
    </PageHeader>

    <div class="container-page grid gap-16 py-12">
        <section>
            <SectionHeading
                :eyebrow="t('Categories')"
                :title="t('Six ways in')"
            />
            <ul class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="category in categories" :key="category.id">
                    <Link
                        :href="
                            categoryRoute.url({ locale, slug: category.slug })
                        "
                        class="group relative flex h-full card-hover flex-col overflow-hidden rounded-2xl border border-border bg-card p-6"
                    >
                        <span
                            class="pointer-events-none absolute -top-12 -right-12 size-36 rounded-full opacity-30 blur-2xl"
                            :style="{
                                background: category.accent ?? '#3D6DFF',
                            }"
                            aria-hidden="true"
                        />
                        <span
                            class="relative grid size-12 place-items-center rounded-2xl bg-background/70 ring-1 ring-border"
                        >
                            <component
                                :is="icons[category.icon ?? ''] ?? BookOpen"
                                class="size-6 text-gold"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="relative mt-4 text-lg font-semibold">{{
                            category.name
                        }}</span>
                        <span
                            class="relative mt-1.5 text-sm text-muted-foreground"
                            >{{ category.description }}</span
                        >
                        <span
                            class="relative mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary"
                        >
                            {{
                                t(':count articles', {
                                    count: category.article_count ?? 0,
                                })
                            }}
                            <ArrowRight
                                class="size-4 transition group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </span>
                    </Link>
                </li>
            </ul>
        </section>

        <section v-if="verses.length">
            <SectionHeading
                :eyebrow="t('Slokas & stotras')"
                :title="t('Verses with meaning')"
                :description="
                    t(
                        'Original script, transliteration and a plain meaning — kept clearly separate.',
                    )
                "
            />
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <ArticleCard
                    v-for="article in verses"
                    :key="article.id"
                    :article="article"
                />
            </div>
        </section>

        <section v-if="recent.length">
            <SectionHeading
                :eyebrow="t('Recently reviewed')"
                :title="t('New in the library')"
            />
            <div class="mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                <ArticleCard
                    v-for="article in recent"
                    :key="article.id"
                    :article="article"
                />
            </div>
        </section>
    </div>
</template>
