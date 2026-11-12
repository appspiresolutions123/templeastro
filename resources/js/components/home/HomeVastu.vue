<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Compass,
    FileUp,
    Home,
    LayoutGrid,
    MapPinned,
    Scale,
    ScanSearch,
} from '@lucide/vue';
import { computed } from 'vue';
import VastuCompass from '@/components/home/VastuCompass.vue';
import { useTrans } from '@/composables/useTrans';
import { stock } from '@/lib/imagery';
import { bookUrl, localePath, serviceUrl } from '@/lib/links';
import type { ServiceCard } from '@/types/domain';
import type { HomeSection } from '@/types/home';

const props = defineProps<{
    services: ServiceCard[];
    content?: HomeSection | null;
}>();
const isDefaultTitle = computed(
    () =>
        !props.content?.title ||
        props.content.title === 'Where space, direction and energy',
);

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const online = computed(
    () =>
        props.services.find((s) => s.slug.includes('online')) ??
        props.services[0],
);

const principles = computed(() => [
    {
        icon: Compass,
        title: t('Direction'),
        text: t('How each room relates to the eight directions'),
    },
    {
        icon: LayoutGrid,
        title: t('Space'),
        text: t('Placement of entrance, kitchen, bedrooms and water'),
    },
    {
        icon: Scale,
        title: t('Balance'),
        text: t('Zones that may need attention — explained calmly'),
    },
    {
        icon: Home,
        title: t('Guidance'),
        text: t('Practical, non-structural suggestions you can act on'),
    },
]);

const zones = computed(() => [
    {
        zone: 'NE',
        label: t('Puja room'),
        tone: 'bg-success/15 text-success ring-success/30',
        ok: t('Aligned'),
    },
    {
        zone: 'SE',
        label: t('Kitchen'),
        tone: 'bg-success/15 text-success ring-success/30',
        ok: t('Aligned'),
    },
    {
        zone: 'SW',
        label: t('Master bedroom'),
        tone: 'bg-success/15 text-success ring-success/30',
        ok: t('Aligned'),
    },
    {
        zone: 'NW',
        label: t('Water tank'),
        tone: 'bg-warning/15 text-warning ring-warning/30',
        ok: t('Review'),
    },
]);

const process = computed(() => [
    t('Share property details'),
    t('Upload your floor plan'),
    t('Expert studies the plan'),
    t('Video consultation or site visit'),
    t('Written summary in your account'),
]);
</script>

<template>
    <section
        class="relative isolate overflow-hidden bg-[#070c1c] py-16 text-white sm:py-24"
        aria-labelledby="vastu-title"
    >
        <div
            class="absolute inset-0 -z-10 bg-grid opacity-30"
            aria-hidden="true"
        />
        <div
            class="absolute -top-40 -right-40 -z-10 size-[36rem] rounded-full bg-vermilion/20 blur-3xl"
            aria-hidden="true"
        />
        <div
            class="absolute -bottom-40 -left-40 -z-10 size-[30rem] rounded-full bg-primary/25 blur-3xl"
            aria-hidden="true"
        />

        <div class="container-page grid items-center gap-14 lg:grid-cols-2">
            <div>
                <p
                    v-reveal
                    class="mb-3 inline-flex items-center gap-2 text-xs font-semibold tracking-[0.2em] text-gold uppercase"
                >
                    <span class="h-px w-8 bg-gold" aria-hidden="true" />
                    {{ t(content?.eyebrow ?? 'Vastu Shastra') }}
                </p>
                <h2
                    id="vastu-title"
                    v-reveal="60"
                    class="text-3xl font-bold tracking-tight sm:text-4xl"
                >
                    {{
                        t(content?.title ?? 'Where space, direction and energy')
                    }}
                    <span v-if="isDefaultTitle" class="text-vermilion">{{
                        t('come together')
                    }}</span>
                </h2>
                <p v-reveal="120" class="mt-4 max-w-xl text-white/70">
                    {{
                        t(
                            content?.subtitle ??
                                'A careful, human study of your home, plot or office — with clear guidance you can act on. No automated scores, no structural claims, no remedy products.',
                        )
                    }}
                </p>

                <div class="mt-8 grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="(p, i) in principles"
                        :key="p.title"
                        v-reveal="160 + i * 70"
                        class="flex gap-3 rounded-2xl bg-white/5 p-4 ring-1 ring-white/10"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-vermilion/15 text-vermilion ring-1 ring-vermilion/30"
                        >
                            <component
                                :is="p.icon"
                                class="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <div>
                            <p class="font-semibold">{{ p.title }}</p>
                            <p class="text-sm text-white/60">{{ p.text }}</p>
                        </div>
                    </div>
                </div>

                <div v-reveal="420" class="mt-8 flex flex-wrap gap-3">
                    <Link
                        v-if="online"
                        :href="bookUrl(locale, online.id)"
                        class="inline-flex h-12 items-center gap-2 rounded-full bg-vermilion px-6 font-semibold text-white shadow-[0_10px_40px_-10px_var(--glow-red)] transition hover:-translate-y-0.5 hover:bg-vermilion/90"
                    >
                        <FileUp class="size-5" aria-hidden="true" />
                        {{ t('Upload your floor plan') }}
                    </Link>
                    <Link
                        :href="lp('/vastu')"
                        class="inline-flex h-12 items-center gap-2 rounded-full border border-white/20 px-6 font-semibold transition hover:bg-white/10"
                    >
                        {{ t('See what you receive') }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </div>
            </div>

            <div v-reveal="150" class="relative mx-auto w-full max-w-lg">
                <div class="mx-auto w-[85%]"><VastuCompass /></div>
                <!-- Sample summary card over the compass -->
                <div
                    class="absolute -bottom-6 -left-2 w-64 overflow-hidden rounded-2xl bg-[#0d1530]/95 shadow-2xl ring-1 ring-white/15 backdrop-blur sm:-left-8 sm:w-72"
                >
                    <div class="relative h-32 overflow-hidden">
                        <img
                            :src="content?.image ?? stock.floorPlan"
                            :alt="t('Sample residential floor plan')"
                            class="size-full object-cover"
                            loading="lazy"
                        />
                        <span
                            class="absolute inset-x-0 h-0.5 animate-scan bg-gradient-to-r from-transparent via-gold to-transparent shadow-[0_0_12px_var(--gold)]"
                            aria-hidden="true"
                        />
                        <span
                            class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-full bg-black/60 px-2 py-0.5 text-[10px] font-semibold"
                            ><ScanSearch class="size-3 text-gold" />
                            {{ t('Sample summary') }}</span
                        >
                    </div>
                    <ul class="space-y-1.5 p-3">
                        <li
                            v-for="z in zones"
                            :key="z.zone"
                            class="flex items-center justify-between gap-2 text-xs"
                        >
                            <span class="flex items-center gap-2"
                                ><b class="w-6 text-gold">{{ z.zone }}</b>
                                {{ z.label }}</span
                            >
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1"
                                :class="z.tone"
                                >{{ z.ok }}</span
                            >
                        </li>
                    </ul>
                </div>
                <div
                    class="absolute -top-2 right-0 hidden w-44 animate-float overflow-hidden rounded-2xl shadow-2xl ring-1 ring-white/15 sm:block"
                >
                    <img
                        :src="stock.livingRoom"
                        :alt="t('Living room of a family home')"
                        class="h-28 w-full object-cover"
                        loading="lazy"
                    />
                    <p
                        class="flex items-center gap-1.5 bg-[#0d1530] px-3 py-2 text-[11px]"
                    >
                        <MapPinned class="size-3.5 text-vermilion" />
                        {{ t('Online or on-site') }}
                    </p>
                </div>
            </div>
        </div>

        <div class="container-page mt-20">
            <ol class="relative grid gap-4 sm:grid-cols-5">
                <li
                    v-for="(step, i) in process"
                    :key="step"
                    v-reveal="i * 90"
                    class="relative rounded-2xl bg-white/5 p-4 ring-1 ring-white/10"
                >
                    <span class="text-3xl font-extrabold text-white/15"
                        >0{{ i + 1 }}</span
                    >
                    <p class="mt-1 text-sm font-semibold">{{ step }}</p>
                </li>
            </ol>
            <div v-if="services.length" class="mt-6 flex flex-wrap gap-2">
                <Link
                    v-for="s in services"
                    :key="s.id"
                    :href="serviceUrl(locale, s)"
                    class="rounded-full bg-white/5 px-3.5 py-1.5 text-xs font-medium ring-1 ring-white/15 transition hover:ring-gold/60"
                >
                    {{ s.title }} ·
                    <span class="text-gold">{{
                        s.pricing_type === 'fixed'
                            ? s.price_label
                            : t('Quote after review')
                    }}</span>
                </Link>
            </div>
        </div>
    </section>
</template>
