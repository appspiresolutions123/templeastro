<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, Clock, Languages, ScrollText } from '@lucide/vue';
import { computed } from 'vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import { useTrans } from '@/composables/useTrans';
import { show as articleShow } from '@/routes/dharma';
import type { ArticleCard } from '@/types/domain';

const props = defineProps<{ article: ArticleCard }>();

const page = usePage();
const { t, locale } = useTrans();

const href = computed(() =>
    articleShow.url({ locale: page.props.locale, slug: props.article.slug }),
);
const accent = computed(() => props.article.category?.accent ?? '#A855F7');
</script>

<template>
    <article
        class="group relative flex card-hover flex-col overflow-hidden rounded-2xl border border-border bg-card p-5"
    >
        <div
            class="pointer-events-none absolute -top-16 -right-16 size-40 rounded-full opacity-40 blur-2xl transition group-hover:opacity-70"
            :style="{ background: accent }"
            aria-hidden="true"
        />
        <SaveButton
            class="absolute top-4 right-4 z-10"
            type="article"
            :id="article.id"
            :name="article.title"
        />
        <div
            class="relative flex items-center gap-2 pr-10 text-xs font-medium text-muted-foreground"
        >
            <component
                :is="article.type === 'verse' ? ScrollText : BookOpen"
                class="size-4 text-gold"
                aria-hidden="true"
            />
            <span>{{
                article.type === 'verse' ? t('Verse') : article.category?.name
            }}</span>
        </div>
        <h3 class="relative mt-3 text-lg leading-snug font-semibold">
            <Link
                :href="href"
                class="after:absolute after:inset-0 focus:outline-none"
                >{{ article.title }}</Link
            >
        </h3>
        <p
            v-if="article.summary"
            class="relative mt-2 line-clamp-3 text-sm text-muted-foreground"
        >
            {{ article.summary }}
        </p>
        <div
            class="relative mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 pt-4 text-xs text-muted-foreground"
        >
            <span class="inline-flex items-center gap-1"
                ><Clock class="size-3.5" aria-hidden="true" />
                {{
                    t(':minutes min read', { minutes: article.reading_minutes })
                }}</span
            >
            <span
                v-if="locale !== 'en' && !article.has_translation"
                class="inline-flex items-center gap-1"
            >
                <Languages class="size-3.5" aria-hidden="true" />
                {{ t('English only') }}
            </span>
        </div>
    </article>
</template>
