<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { BookX } from '@lucide/vue';
import SeoHead from '@/components/public/SeoHead';
import EmptyState from '@/components/site/EmptyState.vue';
import { useTrans } from '@/composables/useTrans';
import {
    category as categoryRoute,
    index as dharmaIndex,
} from '@/routes/dharma';
import type { LibraryCategoryCard, SeoMeta } from '@/types/public';

defineProps<{ seo: SeoMeta; category: LibraryCategoryCard | null }>();

const { t, locale } = useTrans();
</script>

<template>
    <SeoHead :seo="seo" />
    <div class="container-page py-20">
        <EmptyState
            :icon="BookX"
            :title="t('This article is no longer available')"
            :description="
                t(
                    'It was withdrawn for review or correction. Related reading is still available.',
                )
            "
        >
            <Link
                v-if="category"
                :href="categoryRoute.url({ locale, slug: category.slug })"
                class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                >{{ t('More in :category', { category: category.name }) }}</Link
            >
            <Link
                :href="dharmaIndex.url({ locale })"
                class="rounded-full border border-border px-4 py-2 text-sm font-medium"
                >{{ t('Library home') }}</Link
            >
        </EmptyState>
    </div>
</template>
