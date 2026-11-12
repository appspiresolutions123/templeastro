<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { History, X } from '@lucide/vue';
import { computed } from 'vue';
import { useRecentlyViewed } from '@/composables/useRecentlyViewed';
import type { RecentKind } from '@/composables/useRecentlyViewed';
import { useTrans } from '@/composables/useTrans';

/**
 * A compact strip of pages this visitor opened recently on this device. Links keep the
 * current language. Hidden when there is nothing to show.
 */
const props = withDefaults(
    defineProps<{ kinds?: RecentKind[]; limit?: number }>(),
    {
        kinds: undefined,
        limit: 6,
    },
);

const page = usePage();
const { t } = useTrans();
const { items, clear } = useRecentlyViewed(props.kinds);

const visible = computed(() =>
    items.value.slice(0, props.limit).map((item) => ({
        ...item,
        title: item.titles?.[page.props.locale as string] ?? item.title,
        href: item.url.replace(/^\/(en|te)(?=\/|$)/, `/${page.props.locale}`),
    })),
);
</script>

<template>
    <section
        v-if="visible.length"
        class="rounded-2xl border border-border bg-card/60 p-4"
        :aria-label="t('Recently viewed')"
    >
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2
                class="inline-flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                <History class="size-3.5 text-gold" aria-hidden="true" />
                {{ t('Recently viewed on this device') }}
            </h2>
            <button
                type="button"
                class="inline-flex min-h-8 items-center gap-1 rounded-full px-2.5 text-xs text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                @click="clear"
            >
                <X class="size-3.5" aria-hidden="true" />
                {{ t('Clear') }}
            </button>
        </div>
        <ul class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
            <li v-for="item in visible" :key="item.url" class="shrink-0">
                <Link
                    :href="item.href"
                    class="flex max-w-[15rem] flex-col rounded-xl border border-border bg-background/60 px-3 py-2 transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <span class="truncate text-sm font-medium">{{
                        item.title
                    }}</span>
                    <span
                        v-if="item.subtitle"
                        class="truncate text-xs text-muted-foreground"
                        >{{ item.subtitle }}</span
                    >
                </Link>
            </li>
        </ul>
    </section>
</template>
