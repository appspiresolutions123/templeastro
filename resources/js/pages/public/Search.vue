<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarHeart,
    Flame,
    Landmark,
    LifeBuoy,
    Search,
    SearchX,
    UsersRound,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import SearchSuggestList from '@/components/public/SearchSuggestList.vue';
import SeoHead from '@/components/public/SeoHead';
import EmptyState from '@/components/site/EmptyState.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import Pagination from '@/components/site/Pagination.vue';
import { useFormat } from '@/composables/useFormat';
import { useSearchSuggestions } from '@/composables/useSearchSuggestions';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { search as searchRoute } from '@/routes';
import type { Paginated } from '@/types/domain';
import type { Option, SearchResult, SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    query: string;
    type: string;
    counts: Record<string, number> | null;
    results: Paginated<SearchResult> | null;
    suggestion: string | null;
    types: Option[];
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const q = ref(props.query);
const suggest = useSearchSuggestions(q, locale);
const showSuggestions = computed(
    () =>
        suggest.open.value &&
        q.value.trim().length >= 2 &&
        q.value.trim() !== props.query,
);
const suggestAllUrl = computed(
    () =>
        `${searchRoute.url({ locale: locale.value })}?q=${encodeURIComponent(q.value.trim())}`,
);

function closeSuggestionsOnBlur(event: FocusEvent) {
    const next = event.relatedTarget as Node | null;

    if (!next || !(event.currentTarget as HTMLElement).contains(next)) {
        suggest.open.value = false;
    }
}

const icons: Record<string, unknown> = {
    services: Flame,
    providers: UsersRound,
    temples: Landmark,
    festivals: CalendarHeart,
    articles: BookOpen,
    help: LifeBuoy,
};

const tabs = computed(() => [
    { value: 'all', label: t('All') },
    ...props.types,
]);

function go(params: { q?: string; type?: string }) {
    suggest.open.value = false;
    const nextQuery = (params.q ?? q.value).trim();
    const nextType = params.type ?? props.type;

    router.get(
        searchRoute.url({ locale: locale.value }),
        {
            q: nextQuery || undefined,
            type: nextType === 'all' ? undefined : nextType,
        },
        { preserveScroll: params.type !== undefined },
    );
}

function clear() {
    q.value = '';
    router.get(searchRoute.url({ locale: locale.value }));
}
</script>

<template>
    <SeoHead :seo="seo" />

    <PageHeader
        :title="
            query
                ? t('Results for “:query”', { query })
                : t('Search Temple Astro')
        "
        :subtitle="
            t(
                'Search published poojas, priests and experts, temples, festivals, library articles and help.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Search') },
        ]"
        compact
    >
        <form
            class="mt-6 max-w-2xl"
            role="search"
            @submit.prevent="go({ type: 'all' })"
        >
            <label for="search-q" class="mb-1.5 block text-sm font-medium">{{
                t('Search for')
            }}</label>
            <div
                class="relative flex items-center gap-2 rounded-2xl border border-border bg-card/80 p-1.5 pl-4 focus-within:border-primary/60 focus-within:ring-4 focus-within:ring-primary/15"
                @focusout="closeSuggestionsOnBlur"
            >
                <Search
                    class="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    id="search-q"
                    v-model="q"
                    type="search"
                    name="q"
                    maxlength="120"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-controls="page-search-suggestions"
                    :aria-expanded="showSuggestions"
                    :aria-activedescendant="
                        showSuggestions && suggest.active.value >= 0
                            ? `page-search-suggestions-option-${suggest.active.value}`
                            : undefined
                    "
                    class="h-10 min-w-0 flex-1 bg-transparent text-base outline-none"
                    :placeholder="t('e.g. puja, vasthu, anjaneya, Ugadi')"
                    :autofocus="!query"
                    @input="suggest.open.value = true"
                    @keydown="suggest.onKeydown"
                />
                <button
                    v-if="q"
                    type="button"
                    class="grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted"
                    :aria-label="t('Clear search')"
                    @click="clear"
                >
                    <X class="size-4" />
                </button>
                <button
                    type="submit"
                    class="h-10 shrink-0 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                >
                    {{ t('Search') }}
                </button>
                <SearchSuggestList
                    v-if="showSuggestions"
                    id="page-search-suggestions"
                    :items="suggest.items.value"
                    :total="suggest.total.value"
                    :loading="suggest.loading.value"
                    :query="q.trim()"
                    :active="suggest.active.value"
                    :all-url="suggestAllUrl"
                    @select="suggest.select"
                    @hover="(index) => (suggest.active.value = index)"
                />
            </div>
            <p class="mt-2 text-xs text-muted-foreground">
                {{
                    t(
                        'Common spellings are matched — pooja/puja, vastu/vasthu, Hanuman/Anjaneya.',
                    )
                }}
            </p>
        </form>
    </PageHeader>

    <div class="container-page py-8 sm:py-10">
        <template v-if="query && counts && results">
            <nav
                class="-mx-4 scrollbar-none overflow-x-auto px-4"
                :aria-label="t('Result types')"
            >
                <ul class="flex min-w-max gap-2">
                    <li v-for="tab in tabs" :key="tab.value">
                        <button
                            type="button"
                            class="inline-flex min-h-10 items-center gap-2 rounded-full border px-4 text-sm font-medium transition"
                            :class="
                                type === tab.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card hover:border-primary/50'
                            "
                            :aria-current="
                                type === tab.value ? 'page' : undefined
                            "
                            @click="go({ type: tab.value })"
                        >
                            {{ tab.label }}
                            <span
                                class="rounded-full px-1.5 text-xs"
                                :class="
                                    type === tab.value
                                        ? 'bg-white/20'
                                        : 'bg-muted text-muted-foreground'
                                "
                                >{{ counts[tab.value] ?? 0 }}</span
                            >
                        </button>
                    </li>
                </ul>
            </nav>

            <p class="mt-5 text-sm text-muted-foreground" role="status">
                {{ t(':count results', { count: results.total }) }}
                <template v-if="suggestion">
                    ·
                    {{
                        t('Including matches for “:suggestion”', { suggestion })
                    }}</template
                >
            </p>

            <ul v-if="results.data.length" class="mt-4 grid gap-3">
                <li v-for="result in results.data" :key="result.url">
                    <Link
                        :href="result.url"
                        class="group flex card-hover gap-4 rounded-2xl border border-border bg-card p-4 transition sm:p-5"
                    >
                        <span
                            class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary/12 text-gold"
                        >
                            <component
                                :is="icons[result.type]"
                                class="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                                    >{{ result.type_label }}</span
                                >
                                <span
                                    v-if="result.meta"
                                    class="text-xs text-muted-foreground"
                                    >{{
                                        /^\d{4}-\d{2}-\d{2}$/.test(result.meta)
                                            ? date(result.meta)
                                            : result.meta
                                    }}</span
                                >
                            </span>
                            <span
                                class="mt-1 block font-semibold group-hover:underline"
                                >{{ result.title }}</span
                            >
                            <span
                                v-if="result.summary"
                                class="mt-1 line-clamp-2 block text-sm text-muted-foreground"
                                >{{ result.summary }}</span
                            >
                        </span>
                    </Link>
                </li>
            </ul>

            <EmptyState
                v-else-if="counts.all > 0"
                class="mt-6"
                :title="t('No results in this section')"
                :description="
                    t('Other sections have matches — switch tabs to see them.')
                "
            >
                <button
                    type="button"
                    class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                    @click="go({ type: 'all' })"
                >
                    {{ t('Show all results') }}
                </button>
            </EmptyState>

            <div v-else class="mt-6 grid gap-4">
                <EmptyState
                    :icon="SearchX"
                    :title="
                        t('No published content matches “:query”', { query })
                    "
                    :description="
                        t(
                            'We only search published, public information — never bookings or private records.',
                        )
                    "
                >
                    <Link
                        :href="lp('/poojas')"
                        class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                        >{{ t('Poojas') }}</Link
                    >
                    <Link
                        :href="lp('/temples')"
                        class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                        >{{ t('Temples') }}</Link
                    >
                    <Link
                        :href="lp('/dharma')"
                        class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                        >{{ t('Dharma Library') }}</Link
                    >
                    <Link
                        :href="lp('/contact')"
                        class="rounded-full border border-border px-4 py-2 text-sm font-medium hover:border-primary/50"
                        >{{ t('Ask our team') }}</Link
                    >
                </EmptyState>
                <div
                    class="rounded-2xl border border-border bg-card p-5 text-sm text-muted-foreground"
                >
                    <p class="font-medium text-foreground">
                        {{ t('Try this:') }}
                    </p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li>
                            {{
                                t(
                                    'Check the spelling, or try a shorter word such as a deity or city name.',
                                )
                            }}
                        </li>
                        <li>{{ t('Search in English or Telugu script.') }}</li>
                        <li>{{ t('Browse a section directly instead.') }}</li>
                    </ul>
                </div>
            </div>

            <div class="mt-8">
                <Pagination
                    :links="results.links"
                    :from="results.from"
                    :to="results.to"
                    :total="results.total"
                />
            </div>
        </template>

        <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="tab in types"
                :key="tab.value"
                :href="
                    lp(
                        {
                            services: '/poojas',
                            providers: '/priests',
                            temples: '/temples',
                            festivals: '/festivals',
                            articles: '/dharma',
                            help: '/help',
                        }[tab.value] ?? '',
                    )
                "
                class="flex card-hover items-center gap-3 rounded-2xl border border-border bg-card p-4"
            >
                <component
                    :is="icons[tab.value]"
                    class="size-5 text-gold"
                    aria-hidden="true"
                />
                <span class="font-medium">{{
                    t('Browse :section', { section: tab.label })
                }}</span>
            </Link>
        </div>
    </div>
</template>
