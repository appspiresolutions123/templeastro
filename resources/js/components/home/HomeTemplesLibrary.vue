<script setup lang="ts">
import type { HomeSection } from '@/types/home';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, Info, Landmark } from '@lucide/vue';
import ArticleCard from '@/components/cards/ArticleCard.vue';
import TempleCard from '@/components/cards/TempleCard.vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import { useTrans } from '@/composables/useTrans';
import { computed } from 'vue';
import { sectionVideo, stock, videos } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type {
    ArticleCard as ArticleCardType,
    TempleCard as TempleCardType,
} from '@/types/domain';

const props = defineProps<{
    temples: TempleCardType[];
    articles: ArticleCardType[];
    part: 'temples' | 'library';
    content?: HomeSection | null;
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);
const media = computed(() => sectionVideo(props.content, videos.templeDrone));
</script>

<template>
    <div>
        <!-- Temples -->
        <section
            v-if="part === 'temples' && temples.length"
            class="container-page py-16 sm:py-24"
            aria-labelledby="temples-title"
        >
            <div
                v-reveal
                class="relative isolate overflow-hidden rounded-[2rem] border border-border"
            >
                <BackgroundVideo
                    :src="media.src"
                    :poster="media.poster ?? content?.image ?? stock.gopuram"
                    toggle
                    toggle-class="top-4 right-4"
                >
                    <div
                        class="absolute inset-0 bg-gradient-to-r from-black/90 via-black/65 to-black/25"
                    />
                </BackgroundVideo>
                <div
                    class="grid gap-8 p-6 text-white sm:p-10 lg:grid-cols-[1fr_1.4fr] lg:p-12"
                >
                    <div class="flex flex-col justify-center">
                        <span
                            class="grid size-12 place-items-center rounded-2xl bg-gold/20 text-gold ring-1 ring-gold/40"
                            ><Landmark class="size-6" aria-hidden="true"
                        /></span>
                        <h2
                            id="temples-title"
                            class="mt-5 text-3xl font-bold tracking-tight sm:text-4xl"
                        >
                            {{
                                t(
                                    content?.title ??
                                        'Plan a respectful temple visit',
                                )
                            }}
                        </h2>
                        <p class="mt-3 text-white/75">
                            {{
                                t(
                                    content?.subtitle ??
                                        'Visitor etiquette, accessibility notes and official links — each with the date we last checked it.',
                                )
                            }}
                        </p>
                        <p
                            class="mt-4 flex items-start gap-2 text-xs text-white/60"
                        >
                            <Info
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{
                                t(
                                    'Listings are informational. Temple Astro has no affiliation with listed temples and does not sell darshan or seva.',
                                )
                            }}
                        </p>
                        <Link
                            :href="lp('/temples')"
                            class="mt-6 inline-flex h-11 items-center gap-2 self-start rounded-full bg-white px-5 text-sm font-semibold text-black transition hover:bg-white/90"
                        >
                            {{ t('Explore the directory') }}
                            <ArrowRight class="size-4" aria-hidden="true" />
                        </Link>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div
                            v-for="(temple, i) in temples"
                            :key="temple.id"
                            v-reveal="i * 80"
                            class="[&_article]:bg-card/90 [&_article]:backdrop-blur"
                        >
                            <TempleCard :temple="temple" />
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Library -->
        <section
            v-if="part === 'library' && articles.length"
            class="border-t border-border/60 bg-surface py-16 sm:py-24"
            aria-labelledby="library-title"
        >
            <div
                class="container-page grid items-center gap-10 lg:grid-cols-[1fr_1.6fr]"
            >
                <div v-reveal class="relative">
                    <div
                        class="overflow-hidden rounded-[2rem] shadow-2xl ring-1 ring-border"
                    >
                        <img
                            :src="
                                (part === 'library' && content?.image) ||
                                stock.rangoli
                            "
                            :alt="t('Rangoli with the sacred Om symbol')"
                            class="aspect-[4/5] w-full object-cover"
                            loading="lazy"
                        />
                    </div>
                    <figure
                        class="absolute -right-2 -bottom-6 max-w-xs rounded-2xl p-5 shadow-2xl glass sm:-right-8"
                    >
                        <blockquote
                            class="text-lg leading-snug font-semibold"
                            lang="sa"
                        >
                            कर्मण्येवाधिकारस्ते मा फलेषु कदाचन
                        </blockquote>
                        <figcaption class="mt-2 text-xs text-muted-foreground">
                            {{
                                t(
                                    'Bhagavad Gita 2.47 — “Your right is to the action alone, never to its fruits.”',
                                )
                            }}
                        </figcaption>
                    </figure>
                </div>
                <div>
                    <p
                        v-reveal
                        class="inline-flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                    >
                        <BookOpen class="size-4" aria-hidden="true" />
                        {{ t(content?.eyebrow ?? 'Dharma Library') }}
                    </p>
                    <h2
                        id="library-title"
                        v-reveal="60"
                        class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl"
                    >
                        {{
                            t(
                                content?.title ??
                                    'Learn the why behind every ritual',
                            )
                        }}
                    </h2>
                    <p v-reveal="120" class="mt-3 text-muted-foreground">
                        {{
                            t(
                                content?.subtitle ??
                                    'Short, reviewed introductions with original verse, transliteration and meaning kept clearly apart.',
                            )
                        }}
                    </p>
                    <div class="mt-8 grid gap-4 md:grid-cols-3">
                        <div
                            v-for="(article, i) in articles"
                            :key="article.id"
                            v-reveal="i * 90"
                        >
                            <ArticleCard :article="article" />
                        </div>
                    </div>
                    <Link
                        v-reveal
                        :href="lp('/dharma')"
                        class="mt-6 inline-flex h-11 items-center gap-2 rounded-full border border-border bg-card px-5 text-sm font-semibold transition hover:border-gold/60"
                    >
                        {{ t('Open the library') }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </section>
    </div>
</template>
