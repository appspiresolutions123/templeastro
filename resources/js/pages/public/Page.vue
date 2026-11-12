<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FileX, Languages } from '@lucide/vue';
import Prose from '@/components/public/Prose.vue';
import SeoHead from '@/components/public/SeoHead';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import type { SeoMeta } from '@/types/public';

defineProps<{
    seo: SeoMeta;
    page: {
        id: number;
        slug: string;
        title: string;
        summary: string | null;
        image_url: string | null;
        reviewed_at: string | null;
        has_translation: boolean;
        html: string;
        is_fallback: boolean;
    } | null;
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);
</script>

<template>
    <SeoHead :seo="seo" />
    <div v-if="!page" class="container-page py-20">
        <EmptyState
            :icon="FileX"
            :title="t('This page is no longer available')"
            :description="t('It was withdrawn for review or correction.')"
        >
            <Link
                :href="lp()"
                class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                >{{ t('Home') }}</Link
            >
            <Link
                :href="lp('/help')"
                class="rounded-full border border-border px-4 py-2 text-sm font-medium"
                >{{ t('Help centre') }}</Link
            >
        </EmptyState>
    </div>
    <template v-else>
        <PageHeader
            :image="page.image_url"
            :title="page.title"
            :subtitle="page.summary ?? ''"
            :breadcrumbs="[
                { label: t('Home'), href: lp() },
                { label: page.title },
            ]"
        >
            <template #meta>
                <p
                    v-if="page.reviewed_at"
                    class="mt-4 text-sm text-muted-foreground"
                >
                    {{ t('Last reviewed') }}: {{ date(page.reviewed_at) }}
                </p>
            </template>
        </PageHeader>

        <div class="container-page max-w-3xl py-12">
            <InfoCallout
                v-if="page.is_fallback"
                tone="warning"
                :title="t('Shown in English')"
                class="mb-8"
            >
                <span class="inline-flex items-center gap-1.5"
                    ><Languages class="size-4" aria-hidden="true" />
                    {{
                        t(
                            'A reviewed Telugu version of this page is not yet available.',
                        )
                    }}</span
                >
            </InfoCallout>
            <Prose :html="page.html" />
        </div>
    </template>
</template>
