<script setup lang="ts">
import type { HomeSection } from '@/types/home';
import { Link } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    BookOpen,
    CalendarDays,
    Compass,
    Flame,
    Landmark,
    Moon,
    Orbit,
    Ticket,
    UsersRound,
} from '@lucide/vue';
import { computed } from 'vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { useTrans } from '@/composables/useTrans';
import { stock } from '@/lib/imagery';
import { localePath } from '@/lib/links';

defineProps<{ content?: HomeSection | null }>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const tiles = computed(() => [
    {
        title: t('Poojas & homams'),
        text: t('Home and online rituals performed by verified priests'),
        href: lp('/poojas'),
        image: stock.havan,
        icon: Flame,
        span: 'lg:col-span-2 lg:row-span-2',
        big: true,
    },
    {
        title: t('Astrology'),
        text: t('Scheduled sessions with fixed prices'),
        href: lp('/astrology'),
        image: stock.nightSky,
        icon: Orbit,
        span: 'lg:col-span-2',
    },
    {
        title: t('Vastu'),
        text: t('Plan reviews and site visits'),
        href: lp('/vastu'),
        image: stock.floorPlan,
        icon: Compass,
        span: '',
    },
    {
        title: t('Temples'),
        text: t('Reviewed visitor information'),
        href: lp('/temples'),
        image: stock.gopuram,
        icon: Landmark,
        span: '',
    },
    {
        title: t('Panchangam'),
        text: t('Tithi, nakshatra and timings for your city'),
        href: lp('/panchangam'),
        image: stock.moonPhases,
        icon: Moon,
        span: '',
    },
    {
        title: t('Festivals'),
        text: t('Dates with regional variants'),
        href: lp('/festivals'),
        image: stock.diyaTray,
        icon: CalendarDays,
        span: '',
    },
    {
        title: t('Find a priest'),
        text: t('By language, tradition and city'),
        href: lp('/priests'),
        image: stock.lightingDiya,
        icon: UsersRound,
        span: '',
    },
    {
        title: t('Dharma Library'),
        text: t('Verses, rituals and observances'),
        href: lp('/dharma'),
        image: stock.rangoli,
        icon: BookOpen,
        span: '',
    },
    {
        title: t('My bookings'),
        text: t('Offers, payments and timelines'),
        href: lp('/account/bookings'),
        image: stock.thali,
        icon: Ticket,
        span: 'lg:col-span-2',
    },
]);
</script>

<template>
    <section class="container-page py-16 sm:py-24">
        <SectionHeading
            v-reveal
            :eyebrow="t(content?.eyebrow ?? 'Everything in one place')"
            :title="
                t(
                    content?.title ??
                        'Nine ways we help you observe, learn and plan',
                )
            "
            :description="
                t(
                    content?.subtitle ??
                        'One account for every service. One honest standard for every page.',
                )
            "
        />

        <div
            class="mt-10 grid auto-rows-[11rem] grid-cols-2 gap-3 sm:gap-4 lg:auto-rows-[13rem] lg:grid-cols-4"
        >
            <Link
                v-for="(tile, i) in tiles"
                :key="tile.href"
                v-reveal="i * 60"
                :href="tile.href"
                class="group relative isolate flex flex-col justify-end overflow-hidden rounded-3xl border border-white/10 p-4 sm:p-5"
                :class="[
                    tile.span,
                    i === 0 ? 'col-span-2 row-span-2' : '',
                    i === 8 || i === 1 ? 'col-span-2' : '',
                ]"
            >
                <img
                    :src="tile.image"
                    alt=""
                    class="absolute inset-0 -z-20 size-full object-cover transition duration-700 group-hover:scale-110"
                    loading="lazy"
                />
                <div
                    class="absolute inset-0 -z-10 bg-gradient-to-t from-black/90 via-black/45 to-black/10 transition group-hover:from-black/80"
                />
                <span
                    class="absolute top-4 left-4 grid size-10 place-items-center rounded-xl bg-white/12 text-gold ring-1 ring-white/20 backdrop-blur"
                >
                    <component
                        :is="tile.icon"
                        class="size-5"
                        aria-hidden="true"
                    />
                </span>
                <span
                    class="absolute top-4 right-4 grid size-9 place-items-center rounded-full bg-white/10 text-white opacity-0 ring-1 ring-white/20 backdrop-blur transition group-hover:opacity-100"
                >
                    <ArrowUpRight class="size-4" aria-hidden="true" />
                </span>
                <h3
                    class="font-semibold text-white"
                    :class="
                        tile.big
                            ? 'text-2xl sm:text-3xl'
                            : 'text-base sm:text-lg'
                    "
                >
                    {{ tile.title }}
                </h3>
                <p class="mt-1 line-clamp-2 text-xs text-white/75 sm:text-sm">
                    {{ tile.text }}
                </p>
            </Link>
        </div>
    </section>
</template>
