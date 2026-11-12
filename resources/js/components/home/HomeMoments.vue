<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight, Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import { useTrans } from '@/composables/useTrans';
import { videos } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type { HomeSection } from '@/types/home';

/*
 * "Sacred moments" reel: four small, silent loops (lazy-loaded, paused off-screen) that lead
 * to the poojas, festivals, library and temple areas.
 */
defineProps<{ content?: HomeSection | null }>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const moments = computed(() => [
    {
        key: 'aarti',
        clip: videos.aarti,
        title: t('Evening aarti'),
        text: t('Book a pooja at home or online'),
        href: lp('/poojas'),
    },
    {
        key: 'ghats',
        clip: videos.ghats,
        title: t('Festival lamps'),
        text: t('See the festival calendar'),
        href: lp('/festivals'),
    },
    {
        key: 'lamp',
        clip: videos.brassLamp,
        title: t('The first flame'),
        text: t('Learn why we light the lamp'),
        href: lp('/dharma'),
    },
    {
        key: 'temple',
        clip: videos.torchAarti,
        title: t('Temple evenings'),
        text: t('Plan a respectful temple visit'),
        href: lp('/temples'),
    },
]);
</script>

<template>
    <section
        class="container-page py-16 sm:py-24"
        aria-labelledby="moments-title"
        data-testid="home-moments"
    >
        <div v-reveal class="mx-auto max-w-2xl text-center">
            <p
                class="mb-3 inline-flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-gold uppercase"
            >
                <Sparkles class="size-3.5" aria-hidden="true" />
                {{ t(content?.eyebrow ?? 'Sacred moments') }}
            </p>
            <h2
                id="moments-title"
                class="text-3xl font-bold tracking-tight text-balance sm:text-4xl"
            >
                {{
                    t(
                        content?.title ??
                            'The moments that bring families together',
                    )
                }}
            </h2>
            <p class="mt-3 text-muted-foreground">
                {{
                    t(
                        content?.subtitle ??
                            'Evening aarti, festival lamps on the ghats, the first flame of the day — explore the traditions behind them.',
                    )
                }}
            </p>
        </div>

        <ul class="mt-10 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <li
                v-for="(moment, i) in moments"
                :key="moment.key"
                v-reveal="i * 80"
                :class="i % 2 === 1 ? 'lg:translate-y-8' : ''"
            >
                <Link
                    :href="moment.href"
                    class="group relative isolate flex aspect-[3/4] flex-col justify-end overflow-hidden rounded-3xl border border-white/10 p-4 text-white shadow-xl ring-gold/50 transition hover:-translate-y-1 hover:ring-2 sm:p-5"
                >
                    <BackgroundVideo
                        :src="moment.clip.src"
                        :poster="moment.clip.poster"
                        media-class="transition duration-700 group-hover:scale-105"
                    >
                        <div
                            class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/25 to-transparent"
                        />
                    </BackgroundVideo>
                    <span
                        class="absolute top-3 right-3 grid size-8 place-items-center rounded-full bg-black/35 ring-1 ring-white/25 backdrop-blur transition group-hover:bg-gold group-hover:text-gold-foreground"
                        aria-hidden="true"
                    >
                        <ArrowUpRight class="size-4" />
                    </span>
                    <span
                        class="text-base leading-tight font-semibold sm:text-lg"
                        >{{ moment.title }}</span
                    >
                    <span class="mt-1 text-xs text-white/75 sm:text-sm">{{
                        moment.text
                    }}</span>
                </Link>
            </li>
        </ul>
    </section>
</template>
