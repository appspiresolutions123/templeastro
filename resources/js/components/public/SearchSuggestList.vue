<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    CalendarHeart,
    Flame,
    Landmark,
    LifeBuoy,
    Loader2,
    UsersRound,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { SearchSuggestion } from '@/composables/useSearchSuggestions';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';

/**
 * The suggestions listbox shown under a search field (header and search page).
 */
defineProps<{
    id: string;
    items: SearchSuggestion[];
    total: number;
    loading: boolean;
    query: string;
    active: number;
    allUrl: string;
}>();

const emit = defineEmits<{
    select: [item: SearchSuggestion];
    hover: [index: number];
}>();

const { t } = useTrans();
const { date } = useFormat();

/** Festival results carry an ISO date; show it the way people read dates. */
const metaLabel = (meta: string | null) =>
    meta && /^\d{4}-\d{2}-\d{2}$/.test(meta) ? date(meta) : meta;

const icons: Record<string, Component> = {
    services: Flame,
    providers: UsersRound,
    temples: Landmark,
    festivals: CalendarHeart,
    articles: BookOpen,
    help: LifeBuoy,
};
</script>

<template>
    <div
        class="absolute inset-x-0 top-full z-50 mt-2 overflow-hidden rounded-2xl border border-border bg-card text-left text-foreground shadow-2xl shadow-black/40"
    >
        <ul
            v-if="items.length"
            :id="id"
            role="listbox"
            :aria-label="t('Suggestions')"
            class="max-h-[60vh] overflow-y-auto py-1.5"
        >
            <li
                v-for="(item, index) in items"
                :id="`${id}-option-${index}`"
                :key="item.url"
                role="option"
                :aria-selected="index === active"
            >
                <Link
                    :href="item.url"
                    tabindex="-1"
                    class="flex items-center gap-3 px-4 py-2.5 transition"
                    :class="
                        index === active ? 'bg-primary/15' : 'hover:bg-muted/60'
                    "
                    @mouseenter="emit('hover', index)"
                    @click.prevent="emit('select', item)"
                >
                    <span
                        class="grid size-8 shrink-0 place-items-center rounded-lg bg-muted text-gold"
                        aria-hidden="true"
                    >
                        <component
                            :is="icons[item.type] ?? Flame"
                            class="size-4"
                        />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">{{
                            item.title
                        }}</span>
                        <span
                            class="block truncate text-xs text-muted-foreground"
                        >
                            {{ item.type_label
                            }}<template v-if="item.meta">
                                · {{ metaLabel(item.meta) }}</template
                            >
                        </span>
                    </span>
                </Link>
            </li>
        </ul>
        <p
            v-else-if="loading"
            class="flex items-center gap-2 px-4 py-3 text-sm text-muted-foreground"
            role="status"
        >
            <Loader2 class="size-4 animate-spin" aria-hidden="true" />
            {{ t('Searching…') }}
        </p>
        <p v-else class="px-4 py-3 text-sm text-muted-foreground" role="status">
            {{ t('No quick matches. Press Enter to search everything.') }}
        </p>
        <Link
            :href="allUrl"
            tabindex="-1"
            class="flex items-center justify-between gap-2 border-t border-border px-4 py-2.5 text-sm font-medium text-gold transition hover:bg-muted/60"
        >
            {{
                total > items.length
                    ? t('See all :count results for “:query”', {
                          count: total,
                          query,
                      })
                    : t('Search all content for “:query”', { query })
            }}
            <ArrowRight class="size-4" aria-hidden="true" />
        </Link>
    </div>
</template>
