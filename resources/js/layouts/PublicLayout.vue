<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { setUrlDefaults } from '@/wayfinder';
import SiteFooter from '@/components/site/SiteFooter.vue';
import SiteHeader from '@/components/site/SiteHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import { useTrans } from '@/composables/useTrans';

const page = usePage();
const { t } = useTrans();

/** Pages whose first section is a full-bleed video sit under a transparent header. */
const overlay = computed(() => page.component === 'public/Home');

setUrlDefaults(() => ({ locale: (page.props.locale as string) || 'en' }));
</script>

<template>
    <div
        class="relative flex min-h-screen flex-col bg-background text-foreground"
        :lang="page.props.locale || 'en'"
    >
        <a
            href="#main"
            class="sr-only z-50 rounded-lg bg-gold px-4 py-2 font-semibold text-gold-foreground focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
            >{{ t('Skip to content') }}</a
        >
        <SiteHeader :overlay="overlay" />
        <!-- The header is fixed; pages other than the video landing reserve its height. -->
        <div
            v-if="!overlay"
            class="h-16 shrink-0 lg:h-28"
            aria-hidden="true"
            data-print="hide"
        />
        <main id="main" class="flex-1" tabindex="-1">
            <slot />
        </main>
        <SiteFooter />
        <Toaster rich-colors position="top-center" />
    </div>
</template>
