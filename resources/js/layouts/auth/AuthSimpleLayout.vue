<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { LockKeyhole } from '@lucide/vue';
import BrandLogo from '@/components/site/BrandLogo.vue';
import { Toaster } from '@/components/ui/sonner';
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
    <div
        class="relative isolate flex min-h-svh flex-col items-center justify-center overflow-hidden bg-background px-4 py-10 sm:px-6"
    >
        <div
            class="pointer-events-none absolute inset-0 -z-10 bg-aurora"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute inset-0 -z-10 bg-grid [mask-image:radial-gradient(ellipse_at_center,black_30%,transparent_75%)] opacity-40"
            aria-hidden="true"
        />

        <main class="w-full max-w-md">
            <div class="mb-8 flex justify-center">
                <Link
                    :href="home()"
                    class="rounded-xl focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <BrandLogo subtitle="Staff & partners" />
                    <span class="sr-only">Temple Astro home</span>
                </Link>
            </div>

            <div
                class="rounded-3xl border border-border/80 p-6 shadow-2xl shadow-primary/10 glass sm:p-8"
            >
                <div class="mb-6 space-y-2 text-center">
                    <span
                        class="mx-auto inline-flex items-center gap-1.5 rounded-full border border-gold/30 bg-gold/10 px-3 py-1 text-[11px] font-semibold tracking-[0.16em] text-gold uppercase"
                    >
                        <LockKeyhole class="size-3.5" aria-hidden="true" />
                        Invited accounts only
                    </span>
                    <h1 v-if="title" class="text-2xl font-bold tracking-tight">
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>

            <p class="mt-6 text-center text-xs text-muted-foreground">
                Looking to book a pooja or consultation?
                <Link
                    :href="home()"
                    class="font-medium text-foreground underline underline-offset-4 hover:text-gold"
                    >Devotees sign in on the main site</Link
                >.
            </p>
        </main>
        <Toaster rich-colors position="top-right" />
    </div>
</template>
