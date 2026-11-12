<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, ChevronDown, Flame, LifeBuoy, Orbit } from '@lucide/vue';
import AnimatedDiya from '@/components/home/AnimatedDiya.vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import Embers from '@/components/home/Embers.vue';
import { useTrans } from '@/composables/useTrans';
import { computed } from 'vue';
import { sectionVideo, stock, videos } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type { HomeSection } from '@/types/home';
import type { HelpCard } from '@/types/public';

const props = defineProps<{
    help: HelpCard[];
    part: 'faq' | 'cta';
    content?: HomeSection | null;
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);
const media = computed(() => sectionVideo(props.content, videos.diyaMandala));
</script>

<template>
    <div>
        <section
            v-if="part === 'faq' && help.length"
            class="container-page py-16 sm:py-24"
            aria-labelledby="faq-title"
        >
            <div class="grid gap-10 lg:grid-cols-[1fr_1.6fr]">
                <div v-reveal>
                    <p
                        class="text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                    >
                        {{ t(content?.eyebrow ?? 'Questions') }}
                    </p>
                    <h2
                        id="faq-title"
                        class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl"
                    >
                        {{
                            t(content?.title ?? 'Good to know before you book')
                        }}
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        {{
                            t(
                                content?.subtitle ??
                                    'Short answers from our help centre. Still unsure? Our team replies within one working day.',
                            )
                        }}
                    </p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <Link
                            :href="lp('/help')"
                            class="inline-flex h-11 items-center gap-2 rounded-full border border-border bg-card px-5 text-sm font-semibold transition hover:border-gold/60"
                            >{{ t('Help centre') }}
                            <ArrowRight class="size-4" aria-hidden="true"
                        /></Link>
                        <Link
                            :href="lp('/contact')"
                            class="inline-flex h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-muted-foreground transition hover:text-foreground"
                            ><LifeBuoy class="size-4" aria-hidden="true" />
                            {{ t('Contact us') }}</Link
                        >
                    </div>
                </div>
                <div class="space-y-3">
                    <details
                        v-for="(item, i) in help"
                        :key="item.slug"
                        v-reveal="i * 70"
                        class="group rounded-2xl border border-border bg-card p-5 open:border-primary/40"
                        :open="i === 0"
                    >
                        <summary
                            class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold [&::-webkit-details-marker]:hidden"
                        >
                            {{ item.title }}
                            <ChevronDown
                                class="size-5 shrink-0 text-muted-foreground transition group-open:rotate-180"
                                aria-hidden="true"
                            />
                        </summary>
                        <p class="mt-3 text-sm text-muted-foreground">
                            {{ item.summary }}
                        </p>
                        <Link
                            :href="lp(`/help/${item.slug}`)"
                            class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-info hover:underline"
                            >{{ t('Read the full answer') }}
                            <ArrowRight class="size-3.5" aria-hidden="true"
                        /></Link>
                    </details>
                </div>
            </div>
        </section>

        <section
            v-if="part === 'cta'"
            class="container-page pb-4"
            aria-labelledby="cta-title"
        >
            <div
                v-reveal
                class="relative isolate overflow-hidden rounded-[2rem] px-6 py-14 text-center text-white sm:px-12 sm:py-20"
            >
                <BackgroundVideo
                    :src="media.src"
                    :poster="media.poster ?? content?.image ?? stock.marigold"
                    toggle
                    toggle-class="top-4 right-4"
                >
                    <div
                        class="absolute inset-0 bg-gradient-to-br from-[#0b1124]/90 via-[#1b1240]/75 to-[#3a0d14]/70"
                    />
                    <div
                        class="absolute inset-0 bg-[radial-gradient(ellipse_at_center,rgb(0_0_0/0.35)_0%,transparent_70%)]"
                    />
                </BackgroundVideo>
                <Embers :count="14" />
                <div class="mx-auto flex max-w-2xl flex-col items-center">
                    <AnimatedDiya :size="110" />
                    <h2
                        id="cta-title"
                        class="mt-4 text-3xl font-bold tracking-tight sm:text-5xl"
                    >
                        {{
                            t(
                                content?.title ??
                                    'Begin with a lamp, a prayer and a plan',
                            )
                        }}
                    </h2>
                    <p class="mt-4 text-white/75">
                        {{
                            t(
                                content?.subtitle ??
                                    'Tell us what you need. We’ll come back with a verified provider, an exact time and an honest price.',
                            )
                        }}
                    </p>
                    <div class="mt-8 flex flex-wrap justify-center gap-3">
                        <Link
                            :href="lp('/poojas')"
                            class="inline-flex h-12 items-center gap-2 rounded-full bg-gold px-6 font-semibold text-gold-foreground transition hover:-translate-y-0.5 hover:bg-gold/90"
                            ><Flame class="size-5" aria-hidden="true" />
                            {{ t('Book a pooja') }}</Link
                        >
                        <Link
                            :href="lp('/astrology/experts')"
                            class="inline-flex h-12 items-center gap-2 rounded-full border border-white/30 bg-white/10 px-6 font-semibold backdrop-blur transition hover:-translate-y-0.5 hover:bg-white/20"
                            ><Orbit class="size-5" aria-hidden="true" />
                            {{ t('Talk to an astrologer') }}</Link
                        >
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
