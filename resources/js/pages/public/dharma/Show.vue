<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    BookMarked,
    Clock,
    FilePenLine,
    Languages,
    ListTree,
    Quote,
    ScrollText,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ArticleCard from '@/components/cards/ArticleCard.vue';
import RelatedSection from '@/components/ecosystem/RelatedSection.vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import ArticleBody from '@/components/public/ArticleBody.vue';
import ReadingSizeControl from '@/components/public/ReadingSizeControl.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath, switchLocalePath } from '@/lib/links';
import {
    category as categoryRoute,
    index as dharmaIndex,
} from '@/routes/dharma';
import type { ArticleCard as ArticleCardType } from '@/types/domain';
import type { ArticleCrossLinks } from '@/types/ecosystem';
import type { ArticleDetail, SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    article: ArticleDetail;
    related: ArticleCardType[];
    crossLinks: ArticleCrossLinks;
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const size = ref(100);

const nature = computed(() => {
    switch (props.article.content_nature) {
        case 'quotation':
            return {
                label: t('Quotation'),
                body: t(
                    'The original text is quoted from a public-domain source. The transliteration and meaning are our own editorial rendering.',
                ),
                icon: Quote,
            };
        case 'translation':
            return {
                label: t('Translation'),
                body: t(
                    'A translation of the cited source, reviewed for accuracy. Other translations may differ.',
                ),
                icon: Languages,
            };
        default:
            return {
                label: t('Editorial'),
                body: t(
                    'An editorial introduction written for Temple Astro and reviewed for accuracy. Traditions may explain this differently.',
                ),
                icon: ScrollText,
            };
    }
});

const englishHref = computed(() =>
    switchLocalePath(`/${locale.value}/dharma/${props.article.slug}`, 'en'),
);

const crumbs = computed(() => [
    { label: t('Home'), href: lp() },
    {
        label: t('Dharma Library'),
        href: dharmaIndex.url({ locale: locale.value }),
    },
    ...(props.article.category
        ? [
              {
                  label: props.article.category.name,
                  href: categoryRoute.url({
                      locale: locale.value,
                      slug: props.article.category.slug,
                  }),
              },
          ]
        : []),
    { label: props.article.title },
]);

const correctionHref = computed(() =>
    lp(
        `/contact?topic=content_correction&about=${encodeURIComponent(props.article.title)}`,
    ),
);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="
            article.type === 'verse'
                ? t('Verse')
                : (article.category?.name ?? t('Article'))
        "
        :title="article.title"
        :subtitle="article.summary ?? ''"
        :breadcrumbs="crumbs"
        :image="article.image_url"
        compact
    >
        <template #meta>
            <div class="mt-5 flex flex-wrap items-center gap-2 text-xs">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 font-medium"
                    ><Clock class="size-3.5" aria-hidden="true" />
                    {{
                        t(':minutes min read', {
                            minutes: article.reading_minutes,
                        })
                    }}</span
                >
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-gold/12 px-2.5 py-1 font-semibold text-gold ring-1 ring-gold/30"
                    ><component
                        :is="nature.icon"
                        class="size-3.5"
                        aria-hidden="true"
                    />
                    {{ nature.label }}</span
                >
                <span
                    v-if="article.tradition"
                    class="rounded-full bg-muted px-2.5 py-1 font-medium"
                    >{{ t('Tradition') }}: {{ article.tradition }}</span
                >
                <span
                    v-if="article.reviewed_at"
                    class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 font-medium"
                    ><BadgeCheck
                        class="size-3.5 text-success"
                        aria-hidden="true"
                    />
                    {{
                        t('Reviewed :date', { date: date(article.reviewed_at) })
                    }}</span
                >
                <SaveButton
                    type="article"
                    :id="article.id"
                    :name="article.title"
                    variant="pill"
                />
            </div>
        </template>
    </PageHeader>

    <div
        class="container-page grid gap-10 py-10 lg:grid-cols-[15rem_minmax(0,1fr)] xl:grid-cols-[15rem_minmax(0,1fr)_16rem]"
    >
        <!-- TOC -->
        <aside
            class="lg:sticky lg:top-32 lg:self-start"
            :class="article.toc.length ? '' : 'hidden lg:block'"
        >
            <nav
                v-if="article.toc.length"
                class="rounded-2xl border border-border bg-card p-4"
                :aria-label="t('Contents')"
            >
                <p class="flex items-center gap-2 text-sm font-semibold">
                    <ListTree class="size-4 text-gold" aria-hidden="true" />
                    {{ t('Contents') }}
                </p>
                <ol class="mt-3 grid gap-1 text-sm">
                    <li v-for="item in article.toc" :key="item.id">
                        <a
                            :href="`#${item.id}`"
                            class="block rounded-lg px-2 py-1.5 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            >{{ item.text }}</a
                        >
                    </li>
                </ol>
            </nav>
            <div class="mt-4 hidden lg:block">
                <ReadingSizeControl v-model="size" />
            </div>
        </aside>

        <article class="min-w-0">
            <div
                class="mb-6 flex flex-wrap items-center justify-between gap-3 lg:hidden"
            >
                <ReadingSizeControl v-model="size" />
            </div>

            <InfoCallout
                v-if="article.language.is_fallback"
                tone="warning"
                :title="t('Shown in English')"
                class="mb-6"
            >
                {{
                    t(
                        'A reviewed Telugu version of this article is not available yet, so the English text is shown.',
                    )
                }}
                <a :href="englishHref" lang="en">{{
                    t('Open the English page')
                }}</a>
            </InfoCallout>

            <div class="max-w-[42rem]" :style="{ fontSize: `${size}%` }">
                <ArticleBody
                    :blocks="article.body"
                    :lang="article.language.shown"
                />
            </div>

            <InfoCallout
                tone="info"
                class="mt-10 max-w-[42rem]"
                :title="nature.label"
                >{{ nature.body }}</InfoCallout
            >

            <section
                v-if="article.references.length"
                class="mt-10 max-w-[42rem]"
                aria-labelledby="references-heading"
            >
                <h2
                    id="references-heading"
                    class="flex items-center gap-2 text-lg font-bold"
                >
                    <BookMarked class="size-5 text-gold" aria-hidden="true" />
                    {{ t('References') }}
                </h2>
                <ol
                    class="mt-3 grid list-decimal gap-2 pl-6 text-sm text-muted-foreground"
                >
                    <li
                        v-for="(reference, index) in article.references"
                        :key="index"
                    >
                        <a
                            v-if="reference.url"
                            :href="reference.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-medium text-foreground underline"
                            >{{ reference.title }}</a
                        >
                        <span v-else class="font-medium text-foreground">{{
                            reference.title
                        }}</span>
                        <span v-if="reference.detail">
                            — {{ reference.detail }}</span
                        >
                    </li>
                </ol>
            </section>

            <dl
                class="mt-10 grid max-w-[42rem] gap-x-6 gap-y-3 rounded-2xl border border-border bg-card p-5 text-sm sm:grid-cols-2"
            >
                <div>
                    <dt class="text-muted-foreground">{{ t('Author') }}</dt>
                    <dd class="font-medium">
                        {{ article.author_name ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">{{ t('Reviewer') }}</dt>
                    <dd class="font-medium">{{ article.reviewer ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('Last reviewed') }}
                    </dt>
                    <dd class="font-medium">
                        {{
                            article.reviewed_at
                                ? date(article.reviewed_at)
                                : '—'
                        }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('Next review due') }}
                    </dt>
                    <dd class="font-medium">
                        {{
                            article.review_due_at
                                ? date(article.review_due_at)
                                : '—'
                        }}
                    </dd>
                </div>
                <div v-if="article.rights?.original" class="sm:col-span-2">
                    <dt class="text-muted-foreground">{{ t('Rights') }}</dt>
                    <dd class="font-medium">
                        {{ article.rights.original
                        }}<template v-if="article.rights.translation">
                            {{ article.rights.translation }}</template
                        >
                    </dd>
                </div>
            </dl>

            <div
                class="mt-6 flex max-w-[42rem] flex-col gap-3 rounded-2xl border border-border bg-card p-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-sm">
                    <span class="font-semibold">{{
                        t('Found an error or a missing variant?')
                    }}</span>
                    <span class="text-muted-foreground">{{
                        t('Our editors review every report.')
                    }}</span>
                </p>
                <Link
                    :href="correctionHref"
                    class="inline-flex min-h-10 items-center gap-2 rounded-full border border-border px-4 text-sm font-semibold hover:border-primary/50"
                >
                    <FilePenLine class="size-4" aria-hidden="true" />
                    {{ t('Report a correction') }}
                </Link>
            </div>
        </article>

        <aside
            v-if="related.length"
            class="lg:col-span-2 xl:sticky xl:top-32 xl:col-span-1 xl:self-start"
        >
            <h2
                class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ t('Related reading') }}
            </h2>
            <div class="mt-3 grid gap-3 md:grid-cols-3 xl:grid-cols-1">
                <ArticleCard
                    v-for="item in related"
                    :key="item.id"
                    :article="item"
                />
            </div>
        </aside>
    </div>

    <div
        v-if="
            crossLinks.services.length ||
            crossLinks.temples.length ||
            crossLinks.festivals.length
        "
        class="container-page grid gap-10 border-t border-border/60 py-10"
    >
        <RelatedSection
            id="article-services"
            kind="services"
            :items="crossLinks.services"
            :suggested="crossLinks.suggested.services"
            :title="t('Put this into practice')"
            :description="
                t(
                    'Poojas and consultations from independent, verified providers. Nothing here is required to follow this teaching.',
                )
            "
        />
        <RelatedSection
            id="article-festivals"
            kind="festivals"
            :items="crossLinks.festivals"
            :suggested="crossLinks.suggested.festivals"
            :title="t('Related festivals')"
        />
        <RelatedSection
            id="article-temples"
            kind="temples"
            :items="crossLinks.temples"
            :suggested="crossLinks.suggested.temples"
            :title="t('Temples to visit')"
        />
    </div>
</template>
