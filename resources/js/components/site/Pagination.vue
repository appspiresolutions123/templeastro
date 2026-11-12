<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

defineProps<{
    links: { url: string | null; label: string; active: boolean }[];
    from?: number | null;
    to?: number | null;
    total?: number;
}>();

const { t } = useTrans();

const clean = (label: string) =>
    label
        .replace('&laquo;', '')
        .replace('&raquo;', '')
        .replace('Previous', '')
        .replace('Next', '')
        .trim();
</script>

<template>
    <nav
        v-if="links.length > 3"
        class="flex flex-col items-center justify-between gap-3 sm:flex-row"
        :aria-label="t('Pagination')"
    >
        <p v-if="total" class="text-sm text-muted-foreground">
            {{
                t('Showing :from–:to of :total', {
                    from: from ?? 0,
                    to: to ?? 0,
                    total,
                })
            }}
        </p>
        <ul class="flex flex-wrap items-center gap-1">
            <li v-for="(link, index) in links" :key="index">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="grid h-9 min-w-9 place-items-center rounded-lg px-2 text-sm transition"
                    :class="
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    :aria-current="link.active ? 'page' : undefined"
                >
                    <ChevronLeft
                        v-if="index === 0"
                        class="size-4"
                        :aria-label="t('Previous')"
                    />
                    <ChevronRight
                        v-else-if="index === links.length - 1"
                        class="size-4"
                        :aria-label="t('Next')"
                    />
                    <span v-else>{{ clean(link.label) }}</span>
                </Link>
                <span
                    v-else
                    class="grid h-9 min-w-9 place-items-center px-2 text-sm text-muted-foreground/50"
                    aria-hidden="true"
                >
                    <ChevronLeft v-if="index === 0" class="size-4" />
                    <ChevronRight
                        v-else-if="index === links.length - 1"
                        class="size-4"
                    />
                    <span v-else>{{ clean(link.label) }}</span>
                </span>
            </li>
        </ul>
    </nav>
</template>
