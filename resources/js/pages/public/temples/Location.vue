<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { AlertTriangle, Bus, MapPinOff } from '@lucide/vue';
import TempleCard from '@/components/cards/TempleCard.vue';
import SeoHead from '@/components/public/SeoHead';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    index as templesIndex,
    location as templesLocation,
} from '@/routes/temples';
import type { CitySummary, TempleCard as TempleCardType } from '@/types/domain';
import type { CityWithCount, SeoMeta } from '@/types/public';

defineProps<{
    seo: SeoMeta;
    location: CitySummary;
    temples: TempleCardType[];
    nearby: CityWithCount[];
    staleCount: number;
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="location.state"
        :title="t('Temples in :city', { city: location.name })"
        :subtitle="
            t(
                'A curated list of reviewed temple listings. Visit information changes — always confirm timings with the temple before travelling.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Temples'), href: templesIndex.url({ locale }) },
            { label: location.name },
        ]"
    >
        <template #meta>
            <p class="mt-4 text-sm text-muted-foreground" role="status">
                {{ t(':count temples', { count: temples.length }) }}
            </p>
        </template>
    </PageHeader>

    <div class="container-page grid gap-8 py-10">
        <InfoCallout tone="info" :title="t('Travel information limitations')">
            <span class="inline-flex gap-1.5"
                ><Bus class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{
                    t(
                        'We do not provide travel bookings, live crowd information or official darshan schedules. Opening times and dress codes can change for festivals; confirm with the temple administration.',
                    )
                }}</span
            >
        </InfoCallout>

        <InfoCallout
            v-if="staleCount > 0"
            tone="warning"
            :title="t('Some listings are due for review')"
        >
            <span class="inline-flex gap-1.5"
                ><AlertTriangle
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />{{
                    t(
                        ':count listings were last checked more than 90 days ago.',
                        { count: staleCount },
                    )
                }}</span
            >
        </InfoCallout>

        <div
            v-if="temples.length"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
            <TempleCard
                v-for="temple in temples"
                :key="temple.id"
                :temple="temple"
            />
        </div>
        <EmptyState
            v-else
            :icon="MapPinOff"
            :title="
                t('No reviewed temple listings for :city yet', {
                    city: location.name,
                })
            "
            :description="
                t(
                    'This is a gap in our coverage, not a sign that there are no temples. Try a nearby city or tell us about a temple to add.',
                )
            "
        >
            <Link
                :href="lp('/contact?topic=content_correction')"
                class="rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                >{{ t('Suggest a temple') }}</Link
            >
            <Link
                :href="lp('/help/suggesting-a-correction')"
                class="rounded-full border border-border px-4 py-2 text-sm font-medium"
                >{{ t('How corrections work') }}</Link
            >
        </EmptyState>

        <section v-if="nearby.length" aria-labelledby="nearby-heading">
            <h2 id="nearby-heading" class="text-xl font-bold">
                {{ t('Other cities') }}
            </h2>
            <ul class="mt-4 flex flex-wrap gap-2">
                <li v-for="item in nearby" :key="item.slug">
                    <Link
                        :href="
                            templesLocation.url({
                                locale,
                                state: item.state_slug,
                                city: item.slug,
                            })
                        "
                        class="inline-flex min-h-10 items-center gap-2 rounded-full border border-border bg-card px-4 text-sm font-medium hover:border-primary/50"
                        >{{ item.name }}
                        <span class="text-xs text-muted-foreground">{{
                            item.temple_count
                        }}</span></Link
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
