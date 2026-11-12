<script setup lang="ts">
import {
    BadgeCheck,
    FileText,
    Lock,
    Receipt,
    RotateCcw,
    ShieldCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import StatCounter from '@/components/home/StatCounter.vue';
import { useTrans } from '@/composables/useTrans';
import { stock } from '@/lib/imagery';
import type { HomeSection, HomeStats } from '@/types/home';

defineProps<{ stats: HomeStats; content?: HomeSection | null }>();

const { t } = useTrans();

const promises = computed(() => [
    {
        icon: BadgeCheck,
        title: t('Verified providers'),
        text: t(
            'We check identity and training, and show what we verified and when.',
        ),
    },
    {
        icon: Receipt,
        title: t('Exact offer first'),
        text: t('Provider, time and itemised total are fixed before you pay.'),
    },
    {
        icon: RotateCcw,
        title: t('Clear refunds'),
        text: t(
            '100% up to 72 hours before. Provider cancellations are always refunded.',
        ),
    },
    {
        icon: Lock,
        title: t('Private by design'),
        text: t(
            'Birth details and floor plans are seen only by your assigned provider.',
        ),
    },
    {
        icon: FileText,
        title: t('Sourced information'),
        text: t(
            'Temples, festivals and Panchangam show source and review date.',
        ),
    },
    {
        icon: ShieldCheck,
        title: t('No fear-selling'),
        text: t('No guaranteed outcomes, fake counters or remedy upsells.'),
    },
]);
</script>

<template>
    <section
        class="container-page py-16 sm:py-24"
        aria-labelledby="trust-title"
    >
        <div class="grid items-center gap-12 lg:grid-cols-2">
            <div v-reveal class="relative">
                <div
                    class="overflow-hidden rounded-[2rem] shadow-2xl ring-1 ring-border"
                >
                    <img
                        :src="content?.image ?? stock.family"
                        :alt="t('A family sitting together at home')"
                        class="aspect-[5/4] w-full object-cover"
                        loading="lazy"
                    />
                </div>
                <div
                    class="absolute right-4 -bottom-8 left-4 grid grid-cols-2 gap-3 sm:right-auto sm:left-8 sm:w-[26rem]"
                >
                    <StatCounter
                        :value="stats.providers"
                        :label="t('Verified providers')"
                    />
                    <StatCounter
                        :value="stats.services"
                        :label="t('Services with fixed scope')"
                    />
                </div>
            </div>
            <div class="pt-10 lg:pt-0">
                <p
                    v-reveal
                    class="text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                >
                    {{ t(content?.eyebrow ?? 'Why families trust us') }}
                </p>
                <h2
                    id="trust-title"
                    v-reveal="60"
                    class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl"
                >
                    {{
                        t(content?.title ?? 'Honest by default, at every step')
                    }}
                </h2>
                <div v-reveal="100" class="mt-6 grid grid-cols-3 gap-3">
                    <StatCounter
                        :value="stats.temples"
                        :label="t('Temples documented')"
                    />
                    <StatCounter
                        :value="stats.cities"
                        :label="t('Cities with home services')"
                    />
                    <StatCounter
                        :value="stats.articles"
                        :label="t('Reviewed articles')"
                    />
                </div>
                <ul class="mt-8 grid gap-4 sm:grid-cols-2">
                    <li
                        v-for="(p, i) in promises"
                        :key="p.title"
                        v-reveal="i * 70"
                        class="flex gap-3"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/12 text-info ring-1 ring-primary/25"
                            ><component
                                :is="p.icon"
                                class="size-5"
                                aria-hidden="true"
                        /></span>
                        <div>
                            <p class="font-semibold">{{ p.title }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ p.text }}
                            </p>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
