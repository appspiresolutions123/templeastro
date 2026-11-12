<script setup lang="ts">
/*
 * Split variant of the staff auth shell: brand panel on large screens, form on the right.
 */
import { Head, Link } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import BrandLogo from '@/components/site/BrandLogo.vue';
import { root as home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <Head>
        <meta name="robots" content="noindex, nofollow" />
    </Head>
    <div class="relative grid min-h-svh bg-background lg:grid-cols-2">
        <aside
            class="relative hidden overflow-hidden border-r border-border lg:flex lg:flex-col lg:justify-between lg:p-10"
        >
            <div
                class="pointer-events-none absolute inset-0 bg-aurora"
                aria-hidden="true"
            />
            <Link :href="home()" class="relative"
                ><BrandLogo subtitle="Staff & partners"
            /></Link>
            <div class="relative max-w-sm space-y-3">
                <ShieldCheck class="size-8 text-gold" aria-hidden="true" />
                <p class="text-2xl font-semibold tracking-tight">
                    Every action here is
                    <span class="text-gradient">authorised and audited</span>.
                </p>
                <p class="text-sm text-muted-foreground">
                    Staff access requires an active role and two-factor
                    authentication.
                </p>
            </div>
        </aside>
        <main class="flex items-center justify-center px-4 py-10 sm:px-8">
            <div class="w-full max-w-sm space-y-6">
                <div class="space-y-2 text-center">
                    <h1 v-if="title" class="text-2xl font-bold tracking-tight">
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
                <p class="text-center text-xs text-muted-foreground">
                    Devotees sign in on the
                    <Link
                        :href="home()"
                        class="font-medium text-foreground underline"
                        >main site</Link
                    >.
                </p>
            </div>
        </main>
    </div>
</template>
