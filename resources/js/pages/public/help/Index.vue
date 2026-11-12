<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpenCheck,
    CalendarCheck,
    CreditCard,
    FileEdit,
    LifeBuoy,
    Search,
    ShieldCheck,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ActiveFilters from '@/components/public/ActiveFilters.vue';
import SeoHead from '@/components/public/SeoHead';
import EmptyState from '@/components/site/EmptyState.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { index as helpIndex, show as helpShow } from '@/routes/help';
import type { HelpCard, SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    categories: { value: string; label: string; count: number }[];
    articles: HelpCard[];
    filters: { q: string; category: string | null };
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);
const q = ref(props.filters.q);
watch(
    () => props.filters.q,
    (value) => (q.value = value),
);

const icons: Record<string, unknown> = {
    booking: CalendarCheck,
    preparation: BookOpenCheck,
    payments: CreditCard,
    account: ShieldCheck,
    content: FileEdit,
};

const grouped = computed(() =>
    props.categories
        .map((category) => ({
            ...category,
            articles: props.articles.filter(
                (article) => article.category === category.value,
            ),
        }))
        .filter((category) => category.articles.length > 0),
);

const chips = computed(() => {
    const list: { key: string; label: string }[] = [];

    if (props.filters.q) {
        list.push({ key: 'q', label: `“${props.filters.q}”` });
    }

    if (props.filters.category) {
        list.push({
            key: 'category',
            label:
                props.categories.find((c) => c.value === props.filters.category)
                    ?.label ?? props.filters.category,
        });
    }

    return list;
});

function remove(key: string) {
    if (key === 'q') {
        q.value = '';
        apply();
    } else {
        apply(null);
    }
}

function clearAll() {
    q.value = '';
    apply(null);
}

function apply(category: string | null = props.filters.category) {
    router.get(
        helpIndex.url({ locale: locale.value }),
        { q: q.value.trim() || undefined, category: category || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        compact
        :image="stock.templeBell"
        :eyebrow="t('Help centre')"
        :title="t('How can we help?')"
        :subtitle="
            t(
                'Answers about booking, preparation, payments, your account and content corrections.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Help centre') },
        ]"
    >
        <form class="mt-6 max-w-xl" role="search" @submit.prevent="apply()">
            <label for="help-q" class="sr-only">{{
                t('Search help articles')
            }}</label>
            <div
                class="flex items-center gap-2 rounded-2xl border border-border bg-card/80 p-1.5 pl-4 focus-within:border-primary/60 focus-within:ring-4 focus-within:ring-primary/15"
            >
                <Search
                    class="size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    id="help-q"
                    v-model="q"
                    type="search"
                    class="h-10 min-w-0 flex-1 bg-transparent outline-none"
                    :placeholder="t('Search help articles')"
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

    <div class="container-page py-8 sm:py-10">
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <li v-for="category in categories" :key="category.value">
                <button
                    type="button"
                    class="flex h-full w-full flex-col items-start gap-3 rounded-2xl border p-4 text-left transition"
                    :class="
                        filters.category === category.value
                            ? 'border-primary bg-primary/10 shadow-[0_0_0_3px_var(--glow-blue)]'
                            : 'card-hover border-border bg-card'
                    "
                    :aria-pressed="filters.category === category.value"
                    @click="
                        apply(
                            filters.category === category.value
                                ? null
                                : category.value,
                        )
                    "
                >
                    <component
                        :is="icons[category.value] ?? LifeBuoy"
                        class="size-6 text-gold"
                        aria-hidden="true"
                    />
                    <span class="font-semibold">{{ category.label }}</span>
                    <span class="text-xs text-muted-foreground">{{
                        t(':count articles', { count: category.count })
                    }}</span>
                </button>
            </li>
        </ul>

        <div v-if="chips.length" class="mt-6 flex flex-wrap items-center gap-3">
            <p class="text-sm font-medium text-muted-foreground" role="status">
                {{ t(':count articles', { count: articles.length }) }}
            </p>
            <ActiveFilters :chips="chips" @remove="remove" @clear="clearAll" />
        </div>

        <div v-if="grouped.length" class="mt-8 grid gap-10">
            <section
                v-for="group in grouped"
                :key="group.value"
                :aria-labelledby="`help-${group.value}`"
            >
                <h2 :id="`help-${group.value}`" class="text-xl font-bold">
                    {{ group.label }}
                </h2>
                <ul class="mt-4 grid gap-3 md:grid-cols-2">
                    <li v-for="article in group.articles" :key="article.slug">
                        <Link
                            :href="helpShow.url({ locale, slug: article.slug })"
                            class="group flex h-full card-hover items-start justify-between gap-4 rounded-2xl border border-border bg-card p-5"
                        >
                            <span>
                                <span
                                    class="font-semibold group-hover:underline"
                                    >{{ article.title }}</span
                                >
                                <span
                                    v-if="article.summary"
                                    class="mt-1 block text-sm text-muted-foreground"
                                    >{{ article.summary }}</span
                                >
                            </span>
                            <ArrowRight
                                class="mt-1 size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>

        <EmptyState
            v-else
            class="mt-8"
            :title="t('No help articles match')"
            :description="t('Try different words, or ask our team directly.')"
        >
            <button
                type="button"
                class="rounded-full border border-border px-4 py-2 text-sm font-medium"
                @click="clearAll"
            >
                {{ t('Clear filters') }}
            </button>
            <Link
                :href="lp('/contact')"
                class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                >{{ t('Contact us') }}</Link
            >
        </EmptyState>

        <div
            class="mt-12 flex flex-col items-start gap-4 rounded-3xl border border-border bg-card p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8"
        >
            <div>
                <h2 class="text-xl font-bold">{{ t('Still need help?') }}</h2>
                <p class="mt-1 text-muted-foreground">
                    {{
                        t(
                            'Write to us and you will receive a reference straight away.',
                        )
                    }}
                </p>
            </div>
            <Link
                :href="lp('/contact')"
                class="inline-flex min-h-11 items-center rounded-full bg-gold px-6 font-semibold text-gold-foreground"
                >{{ t('Contact us') }}</Link
            >
        </div>
    </div>
</template>
