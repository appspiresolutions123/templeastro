<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, CalendarCheck, Languages, LifeBuoy } from '@lucide/vue';
import { computed } from 'vue';
import Prose from '@/components/public/Prose.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { index as helpIndex, show as helpShow } from '@/routes/help';
import type { HelpCard, SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    article: HelpCard & {
        html: string;
        support_action: string | null;
        reviewed_at: string | null;
        is_fallback: boolean;
    };
    related: HelpCard[];
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const action = computed(() => {
    switch (props.article.support_action) {
        case 'bookings':
            return {
                label: t('Go to My bookings'),
                href: lp('/account/bookings'),
                icon: CalendarCheck,
            };
        case 'privacy':
            return {
                label: t('Open Privacy & data'),
                href: lp('/account/privacy'),
                icon: LifeBuoy,
            };
        case 'support':
            return {
                label: t('Open a support case'),
                href: lp('/account/support'),
                icon: LifeBuoy,
            };
        default:
            return {
                label: t('Contact us'),
                href: lp('/contact'),
                icon: LifeBuoy,
            };
    }
});
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="article.category_label"
        :title="article.title"
        :subtitle="article.summary ?? ''"
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Help centre'), href: helpIndex.url({ locale }) },
            { label: article.title },
        ]"
        compact
    >
        <template #meta>
            <p
                v-if="article.reviewed_at"
                class="mt-4 text-sm text-muted-foreground"
            >
                {{ t('Last reviewed') }}: {{ date(article.reviewed_at) }}
            </p>
        </template>
    </PageHeader>

    <div
        class="container-page grid grid-cols-1 gap-10 py-10 lg:grid-cols-[minmax(0,1fr)_18rem]"
    >
        <article class="max-w-3xl">
            <InfoCallout
                v-if="article.is_fallback && locale !== 'en'"
                tone="warning"
                :title="t('Shown in English')"
                class="mb-6"
            >
                <span class="inline-flex items-center gap-1.5"
                    ><Languages class="size-4" aria-hidden="true" />
                    {{
                        t(
                            'A reviewed Telugu version of this article is not yet available.',
                        )
                    }}</span
                >
            </InfoCallout>
            <Prose :html="article.html" />
            <div
                class="mt-10 flex flex-col gap-4 rounded-2xl border border-border bg-card p-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="font-medium">
                    {{ t('Did this not answer your question?') }}
                </p>
                <Link
                    :href="action.href"
                    class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground"
                >
                    <component
                        :is="action.icon"
                        class="size-4"
                        aria-hidden="true"
                    />
                    {{ action.label }}
                </Link>
            </div>
        </article>
        <aside v-if="related.length" class="lg:sticky lg:top-32 lg:self-start">
            <h2
                class="text-sm font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ t('Related articles') }}
            </h2>
            <ul class="mt-3 grid gap-2">
                <li v-for="item in related" :key="item.slug">
                    <Link
                        :href="helpShow.url({ locale, slug: item.slug })"
                        class="group flex items-start justify-between gap-3 rounded-xl border border-border bg-card p-4 text-sm font-medium hover:border-primary/50"
                    >
                        {{ item.title }}
                        <ArrowRight
                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
        </aside>
    </div>
</template>
