<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, CalendarDays } from '@lucide/vue';
import { computed } from 'vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import TodayPanchangamCard from '@/components/home/TodayPanchangamCard.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { festivalImage, sectionVideo, stock, videos } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type { FestivalOccurrenceCard } from '@/types/domain';
import type { HomeSection } from '@/types/home';
import type { HomePanchangam } from '@/types/public';

const props = defineProps<{
    content?: HomeSection | null;
    panchangam: HomePanchangam;
    festivals: FestivalOccurrenceCard[];
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);
const media = computed(() => sectionVideo(props.content, videos.ghats));

const daysAway = (iso: string) => {
    const diff = Math.round(
        (new Date(`${iso}T00:00:00+05:30`).getTime() - Date.now()) / 86400000,
    );

    return diff <= 0
        ? t('Today')
        : diff === 1
          ? t('Tomorrow')
          : t('In :days days', { days: diff });
};
</script>

<template>
    <section
        class="relative isolate overflow-hidden py-16 sm:py-24"
        aria-labelledby="daily-title"
    >
        <div class="pointer-events-none absolute inset-x-0 top-0 h-[34rem]">
            <BackgroundVideo
                :src="media.src"
                :poster="media.poster ?? content?.image ?? stock.moonPhases"
                toggle
                toggle-class="top-4 right-4"
                media-class="opacity-55"
            >
                <div
                    class="absolute inset-0 bg-gradient-to-b from-background/50 via-background/80 to-background"
                />
            </BackgroundVideo>
        </div>

        <div class="container-page">
            <SectionHeading
                v-reveal
                :eyebrow="t(content?.eyebrow ?? 'Panchangam & festivals')"
                :title="
                    t(content?.title ?? 'Today, and the days that matter ahead')
                "
                :description="
                    t(
                        content?.subtitle ??
                            'Location-aware timings with the source and reviewer on every record.',
                    )
                "
            />

            <div class="mt-10 grid items-start gap-8 lg:grid-cols-[26rem_1fr]">
                <div v-reveal>
                    <TodayPanchangamCard :panchangam="panchangam" />
                </div>

                <div>
                    <ol
                        v-if="festivals.length"
                        class="relative space-y-4 border-l border-border pl-6"
                    >
                        <li
                            v-for="(f, i) in festivals"
                            :key="f.id"
                            v-reveal="i * 90"
                            class="relative"
                        >
                            <span
                                class="absolute top-6 -left-[1.95rem] size-3.5 rounded-full bg-gold ring-4 ring-gold/20"
                                aria-hidden="true"
                            />
                            <Link
                                v-if="f.festival"
                                :href="
                                    lp(
                                        `/festivals/${f.year}/${f.festival.slug}`,
                                    )
                                "
                                class="group flex overflow-hidden rounded-2xl border border-border bg-card transition hover:border-gold/50"
                            >
                                <div
                                    class="relative w-28 shrink-0 overflow-hidden sm:w-44"
                                >
                                    <img
                                        :src="festivalImage(f.festival.slug)"
                                        alt=""
                                        class="size-full object-cover transition duration-700 group-hover:scale-110"
                                        loading="lazy"
                                    />
                                </div>
                                <div class="min-w-0 flex-1 p-4 sm:p-5">
                                    <p
                                        class="flex flex-wrap items-center gap-2 text-xs"
                                    >
                                        <span
                                            class="inline-flex items-center gap-1 font-semibold text-gold"
                                            ><CalendarDays
                                                class="size-3.5"
                                                aria-hidden="true"
                                            />{{
                                                date(f.starts_on, {
                                                    weekday: 'short',
                                                    day: 'numeric',
                                                    month: 'long',
                                                })
                                            }}</span
                                        >
                                        <span
                                            class="rounded-full bg-muted px-2 py-0.5 text-muted-foreground"
                                            >{{ daysAway(f.starts_on) }}</span
                                        >
                                        <span class="text-muted-foreground">{{
                                            f.region
                                        }}</span>
                                    </p>
                                    <h3 class="mt-1 text-lg font-semibold">
                                        {{ f.festival.name }}
                                    </h3>
                                    <p
                                        class="line-clamp-2 text-sm text-muted-foreground"
                                    >
                                        {{ f.festival.summary }}
                                    </p>
                                </div>
                            </Link>
                        </li>
                    </ol>
                    <Link
                        :href="lp('/festivals')"
                        class="mt-6 inline-flex h-11 items-center gap-2 rounded-full border border-border bg-card px-5 text-sm font-semibold transition hover:border-gold/60"
                    >
                        {{ t('Full festival calendar') }}
                        <ArrowRight class="size-4" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </div>
    </section>
</template>
