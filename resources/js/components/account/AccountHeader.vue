<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';

export type AccountCrumb = { label: string; href?: string };

/**
 * Page header for account screens. Top-level sections rely on the account navigation, so
 * breadcrumbs only show on nested pages (a booking, a case); `hero` adds the aurora card.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        eyebrow?: string;
        breadcrumbs?: AccountCrumb[];
        hero?: boolean;
    }>(),
    { description: '', eyebrow: '', breadcrumbs: () => [], hero: false },
);

const { t } = useTrans();

const trail = computed(() =>
    props.breadcrumbs.length > 2 ? props.breadcrumbs : [],
);
const parent = computed(() =>
    trail.value.length ? trail.value[trail.value.length - 2] : null,
);
</script>

<template>
    <header
        class="relative mb-6"
        :class="
            hero
                ? 'overflow-hidden rounded-3xl border border-border bg-card p-5 sm:p-7'
                : ''
        "
    >
        <div
            v-if="hero"
            class="pointer-events-none absolute inset-0 opacity-70 bg-aurora"
            aria-hidden="true"
        />
        <div class="relative">
            <nav v-if="trail.length" :aria-label="t('Breadcrumb')" class="mb-2">
                <Link
                    v-if="parent?.href"
                    :href="parent.href"
                    class="inline-flex min-h-9 items-center gap-1 rounded-lg text-sm text-muted-foreground transition hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:hidden"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                    {{ parent.label }}
                </Link>
                <ol
                    class="hidden flex-wrap items-center gap-1 text-sm text-muted-foreground sm:flex"
                >
                    <li
                        v-for="(crumb, index) in trail"
                        :key="index"
                        class="flex items-center gap-1"
                    >
                        <Link
                            v-if="crumb.href && index < trail.length - 1"
                            :href="crumb.href"
                            class="rounded transition hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >{{ crumb.label }}</Link
                        >
                        <span
                            v-else
                            aria-current="page"
                            class="text-foreground/80"
                            >{{ crumb.label }}</span
                        >
                        <ChevronRight
                            v-if="index < trail.length - 1"
                            class="size-3.5 opacity-60"
                            aria-hidden="true"
                        />
                    </li>
                </ol>
            </nav>
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
            >
                <div class="min-w-0">
                    <p
                        v-if="eyebrow"
                        class="mb-2 inline-flex items-center gap-2 rounded-full border border-gold/30 bg-gold/10 px-3 py-1 text-xs font-semibold tracking-wide text-gold"
                    >
                        {{ eyebrow }}
                    </p>
                    <h1
                        class="text-2xl font-bold tracking-tight text-balance sm:text-[1.75rem]"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="mt-1.5 max-w-2xl text-sm text-pretty text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                    <slot name="meta" />
                </div>
                <div
                    v-if="$slots.actions"
                    class="flex shrink-0 flex-wrap gap-2"
                >
                    <slot name="actions" />
                </div>
            </div>
        </div>
    </header>
</template>
