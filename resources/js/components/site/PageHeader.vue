<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';

export type Crumb = { label: string; href?: string };

withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        eyebrow?: string;
        breadcrumbs?: Crumb[];
        compact?: boolean;
        image?: string | null;
    }>(),
    {
        subtitle: '',
        eyebrow: '',
        breadcrumbs: () => [],
        compact: false,
        image: null,
    },
);
</script>

<template>
    <section class="relative isolate overflow-hidden border-b border-border/60">
        <template v-if="image">
            <img
                :src="image"
                alt=""
                class="absolute inset-0 -z-20 size-full animate-kenburns object-cover opacity-50"
            />
            <div
                class="absolute inset-0 -z-10 bg-gradient-to-r from-background via-background/85 to-background/30"
                aria-hidden="true"
            />
            <div
                class="absolute inset-0 -z-10 bg-gradient-to-t from-background via-transparent to-transparent"
                aria-hidden="true"
            />
        </template>
        <div
            class="pointer-events-none absolute inset-0 bg-aurora"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute inset-0 bg-grid opacity-60"
            aria-hidden="true"
        />
        <div
            class="relative container-page"
            :class="
                compact ? 'py-8' : image ? 'py-14 sm:py-20' : 'py-10 sm:py-14'
            "
        >
            <nav v-if="breadcrumbs.length" aria-label="Breadcrumb" class="mb-4">
                <ol
                    class="flex flex-wrap items-center gap-1 text-sm text-muted-foreground"
                >
                    <li
                        v-for="(crumb, index) in breadcrumbs"
                        :key="index"
                        class="flex items-center gap-1"
                    >
                        <Link
                            v-if="crumb.href && index < breadcrumbs.length - 1"
                            :href="crumb.href"
                            class="transition hover:text-foreground"
                            >{{ crumb.label }}</Link
                        >
                        <span
                            v-else
                            aria-current="page"
                            class="text-foreground/80"
                            >{{ crumb.label }}</span
                        >
                        <ChevronRight
                            v-if="index < breadcrumbs.length - 1"
                            class="size-3.5 opacity-60"
                            aria-hidden="true"
                        />
                    </li>
                </ol>
            </nav>
            <div
                class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between"
            >
                <div class="max-w-3xl">
                    <p
                        v-if="eyebrow"
                        class="mb-3 inline-flex items-center gap-2 rounded-full border border-gold/30 bg-gold/10 px-3 py-1 text-xs font-semibold tracking-wide text-gold"
                    >
                        {{ eyebrow }}
                    </p>
                    <h1
                        class="text-3xl font-bold tracking-tight text-balance sm:text-4xl lg:text-[2.75rem] lg:leading-[1.1]"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="subtitle"
                        class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                    >
                        {{ subtitle }}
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
            <slot />
        </div>
    </section>
</template>
