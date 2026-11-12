<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarDays,
    ChevronDown,
    Compass,
    Flame,
    Orbit,
    ReceiptIndianRupee,
    Route,
    Search,
    ShieldCheck,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import Embers from '@/components/home/Embers.vue';
import ProviderAvatar from '@/components/site/ProviderAvatar.vue';
import { useTrans } from '@/composables/useTrans';
import { sectionVideo, videos } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type { HomeAstrologer, HomeSection, HomeStats } from '@/types/home';
import type { HomePanchangam } from '@/types/public';

const props = defineProps<{
    content?: HomeSection | null;
    hero: {
        eyebrow: string | null;
        title: string | null;
        subtitle: string | null;
    };
    astrologers: HomeAstrologer[];
    stats: HomeStats;
    panchangam?: HomePanchangam | null;
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const media = computed(() => sectionVideo(props.content, videos.hero));

const words = computed(() =>
    (props.content?.words?.length
        ? props.content.words
        : [
              'a pooja',
              'an astrologer',
              'a Vastu visit',
              'a homam',
              'a muhurtham',
          ]
    ).map((w) => t(w)),
);
const secondLine = computed(() =>
    t(props.content?.title || 'with complete clarity'),
);
const wordIndex = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        timer = setInterval(
            () =>
                (wordIndex.value = (wordIndex.value + 1) % words.value.length),
            2600,
        );
    }
});
onBeforeUnmount(() => clearInterval(timer));

const query = ref('');
const submit = () => {
    if (query.value.trim()) {
        router.get(lp('/search'), { q: query.value.trim() });
    }
};

const subtitle = computed(
    () =>
        (props.hero.subtitle ? t(props.hero.subtitle) : '') ||
        t(
            'Verified priests, astrologers and Vastu experts. You see the exact provider, time and total price before you pay — and every temple, festival and Panchangam page shows its source.',
        ),
);

const todayTithi = computed(() =>
    props.panchangam?.status === 'available'
        ? props.panchangam.day?.tithi?.name
        : null,
);

const tiles = computed(() => [
    {
        key: 'poojas',
        href: lp('/poojas'),
        icon: Flame,
        label: t('Poojas'),
        hint: t('At home or online'),
        tone: 'bg-gold/15 text-gold ring-gold/30',
    },
    {
        key: 'astrology',
        href: lp('/astrology'),
        icon: Orbit,
        label: t('Astrology'),
        hint: t('Video or phone call'),
        tone: 'bg-primary/20 text-info ring-primary/40',
    },
    {
        key: 'vastu',
        href: lp('/vastu'),
        icon: Compass,
        label: t('Vastu'),
        hint: t('Home, plot or office'),
        tone: 'bg-emerald-400/15 text-emerald-300 ring-emerald-400/30',
    },
    {
        key: 'panchangam',
        href: lp('/panchangam'),
        icon: CalendarDays,
        label: t('Panchangam today'),
        hint: todayTithi.value
            ? t('Tithi: :name', { name: todayTithi.value })
            : t('Tithi, nakshatra and timings'),
        tone: 'bg-vermilion/15 text-vermilion ring-vermilion/30',
    },
    {
        key: 'pilgrimages',
        href: lp('/pilgrimages'),
        icon: Route,
        label: t('Pilgrimages'),
        hint: t('Verified tour operators'),
        tone: 'bg-amber-300/15 text-amber-200 ring-amber-300/30',
    },
]);
</script>

<template>
    <section
        class="relative isolate flex min-h-svh flex-col overflow-hidden bg-[#050916] text-white"
        data-testid="home-hero"
    >
        <Head v-if="media.poster">
            <link
                head-key="hero-poster"
                rel="preload"
                as="image"
                :href="media.poster"
                fetchpriority="high"
            />
        </Head>

        <BackgroundVideo
            :src="media.src"
            :poster="media.poster"
            eager
            toggle
            toggle-class="top-20 right-4 sm:right-6 lg:top-32"
        >
            <div class="absolute inset-0 bg-[#050916]/55 lg:bg-[#050916]/20" />
            <div
                class="absolute inset-0 bg-gradient-to-r from-[#050916]/90 via-[#050916]/55 to-transparent"
            />
            <div
                class="absolute inset-0 bg-gradient-to-t from-[#050916] via-[#050916]/25 to-[#050916]/60"
            />
            <div
                class="absolute inset-0 bg-[radial-gradient(ellipse_at_center,transparent_40%,rgb(0_0_0/0.55)_100%)]"
            />
        </BackgroundVideo>
        <Embers :count="10" class="opacity-50" />

        <div
            class="relative container-page flex flex-1 flex-col justify-center pt-28 pb-10 sm:pt-32 lg:pt-44"
        >
            <div class="max-w-3xl">
                <p
                    class="mb-5 inline-flex max-w-full items-center gap-2 rounded-full border border-gold/40 bg-black/30 px-3.5 py-1.5 text-xs font-semibold text-gold backdrop-blur-md"
                >
                    <span class="relative flex size-2 shrink-0">
                        <span
                            class="absolute inline-flex size-full animate-ping rounded-full bg-gold opacity-60"
                        />
                        <span
                            class="relative inline-flex size-2 rounded-full bg-gold"
                        />
                    </span>
                    {{
                        hero.eyebrow
                            ? t(hero.eyebrow)
                            : t('Sanatana Dharma services, done honestly')
                    }}
                </p>

                <h1
                    class="text-4xl leading-[1.08] font-extrabold tracking-tight text-balance drop-shadow-[0_2px_24px_rgb(0_0_0/0.45)] sm:text-5xl lg:text-6xl xl:text-7xl"
                >
                    <span class="sr-only">{{
                        hero.title || t('Sacred services, booked with clarity')
                    }}</span>
                    <span v-if="locale === 'te'" aria-hidden="true">
                        <span
                            class="relative inline-grid h-[1.3em] overflow-hidden align-bottom"
                        >
                            <span
                                :key="wordIndex"
                                class="text-shimmer animate-word whitespace-nowrap"
                                >{{ words[wordIndex] }}</span
                            >
                        </span>
                        <br />
                        <span class="text-white"
                            >{{ secondLine }} {{ t('Book') }}</span
                        >
                    </span>
                    <span v-else aria-hidden="true">
                        {{ t('Book') }}
                        <span
                            class="relative inline-grid h-[1.15em] overflow-hidden align-bottom"
                        >
                            <span
                                :key="wordIndex"
                                class="text-shimmer animate-word whitespace-nowrap"
                                >{{ words[wordIndex] }}</span
                            >
                        </span>
                        <br />
                        <span class="text-white">{{ secondLine }}</span>
                    </span>
                </h1>

                <p
                    class="mt-6 max-w-2xl text-base text-pretty text-white/85 sm:text-lg"
                >
                    {{ subtitle }}
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <Link
                        :href="lp('/poojas')"
                        class="group inline-flex h-12 items-center gap-2 rounded-full bg-gold px-6 font-semibold text-gold-foreground shadow-[0_10px_40px_-10px_var(--glow-gold)] transition hover:-translate-y-0.5 hover:bg-gold/90"
                    >
                        <Flame class="size-5" aria-hidden="true" />
                        {{ t('Book a pooja') }}
                        <ArrowRight
                            class="size-4 transition group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </Link>
                    <Link
                        :href="lp('/astrology/experts')"
                        class="inline-flex h-12 items-center gap-2 rounded-full border border-white/25 bg-white/10 px-6 font-semibold backdrop-blur-md transition hover:-translate-y-0.5 hover:bg-white/20"
                    >
                        <Orbit class="size-5 text-info" aria-hidden="true" />
                        {{ t('Talk to an astrologer') }}
                    </Link>
                    <Link
                        :href="lp('/pilgrimages')"
                        class="group inline-flex h-12 items-center gap-2 rounded-full px-3 font-semibold text-white/90 underline-offset-4 transition hover:text-white hover:underline"
                    >
                        <Route class="size-5 text-gold" aria-hidden="true" />
                        {{ t('Plan a pilgrimage') }}
                        <ArrowRight
                            class="size-4 transition group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </Link>
                </div>

                <form
                    v-reveal="320"
                    class="mt-6 flex max-w-xl items-center gap-2 rounded-2xl border border-white/15 bg-black/35 p-1.5 backdrop-blur-xl focus-within:border-gold/60"
                    role="search"
                    @submit.prevent="submit"
                >
                    <label for="hero-search" class="sr-only">{{
                        t('Search poojas, temples, festivals')
                    }}</label>
                    <Search
                        class="ml-3 size-4 shrink-0 text-white/60"
                        aria-hidden="true"
                    />
                    <input
                        id="hero-search"
                        v-model="query"
                        type="search"
                        class="h-10 min-w-0 flex-1 bg-transparent text-sm text-white outline-none placeholder:text-white/55"
                        :placeholder="
                            t(
                                'Try “Satyanarayana”, “Hanuman temple” or “Ugadi”',
                            )
                        "
                    />
                    <button
                        type="submit"
                        class="h-10 shrink-0 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                    >
                        {{ t('Search') }}
                    </button>
                </form>

                <div
                    v-reveal="400"
                    class="mt-7 flex flex-wrap items-center gap-x-6 gap-y-4"
                >
                    <div
                        v-if="astrologers.length"
                        class="flex items-center gap-3"
                    >
                        <div class="flex -space-x-3">
                            <ProviderAvatar
                                v-for="a in astrologers.slice(0, 3)"
                                :key="a.id"
                                :initials="a.initials"
                                :accent="a.accent"
                                size="sm"
                                class="ring-2 ring-[#050916]"
                            />
                        </div>
                        <p class="text-sm leading-tight">
                            <span class="font-semibold">{{
                                t(':count verified experts', {
                                    count: stats.providers,
                                })
                            }}</span
                            ><br />
                            <span class="text-white/70">{{
                                t('Identity and training checked')
                            }}</span>
                        </p>
                    </div>
                    <ul class="flex flex-wrap gap-2 text-xs font-medium">
                        <li
                            class="inline-flex items-center gap-1.5 rounded-full bg-black/30 px-3 py-1.5 ring-1 ring-white/15 backdrop-blur-md"
                        >
                            <ReceiptIndianRupee
                                class="size-3.5 text-gold"
                                aria-hidden="true"
                            />
                            {{ t('Fixed prices') }}
                        </li>
                        <li
                            class="inline-flex items-center gap-1.5 rounded-full bg-black/30 px-3 py-1.5 ring-1 ring-white/15 backdrop-blur-md"
                        >
                            <ShieldCheck
                                class="size-3.5 text-success"
                                aria-hidden="true"
                            />
                            {{ t('Pay only after the exact offer') }}
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="relative container-page pb-5 sm:pb-6">
            <nav
                v-reveal="480"
                :aria-label="t('Explore Temple Astro')"
                class="rounded-3xl border border-white/15 bg-white/[0.07] p-2 shadow-[0_20px_60px_-20px_rgb(0_0_0/0.6)] backdrop-blur-xl"
            >
                <ul
                    class="scrollbar-none flex snap-x gap-1.5 overflow-x-auto lg:grid lg:grid-cols-5 lg:overflow-visible"
                >
                    <li
                        v-for="tile in tiles"
                        :key="tile.key"
                        class="min-w-[10.5rem] shrink-0 snap-start lg:min-w-0"
                    >
                        <Link
                            :href="tile.href"
                            class="group flex h-full items-center gap-3 rounded-2xl px-3 py-3 transition hover:bg-white/10"
                        >
                            <span
                                class="grid size-10 shrink-0 place-items-center rounded-xl ring-1 transition group-hover:scale-105"
                                :class="tile.tone"
                            >
                                <component
                                    :is="tile.icon"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span class="min-w-0">
                                <span
                                    class="block text-sm leading-tight font-semibold"
                                    >{{ tile.label }}</span
                                >
                                <span
                                    class="mt-0.5 block truncate text-xs text-white/65"
                                    >{{ tile.hint }}</span
                                >
                            </span>
                        </Link>
                    </li>
                </ul>
            </nav>
            <a
                href="#after-hero"
                class="mx-auto mt-4 hidden w-fit flex-col items-center gap-1 text-[11px] font-medium tracking-[0.2em] text-white/55 uppercase transition hover:text-white sm:flex"
            >
                {{ t('Scroll to explore') }}
                <ChevronDown class="size-4 animate-bounce" aria-hidden="true" />
            </a>
        </div>
        <span
            id="after-hero"
            class="absolute bottom-0 scroll-mt-20"
            aria-hidden="true"
        />
    </section>
</template>
