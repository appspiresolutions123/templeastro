<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CheckCircle2,
    Clock,
    Home,
    PackageCheck,
    ScrollText,
    UserCheck,
    Video,
} from '@lucide/vue';
import { computed } from 'vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { sectionVideo, serviceImage, stock, videos } from '@/lib/imagery';
import { localePath, serviceUrl } from '@/lib/links';
import type { ServiceCard } from '@/types/domain';
import type { HomeSection } from '@/types/home';

const props = defineProps<{
    services: ServiceCard[];
    content?: HomeSection | null;
}>();

const { t, locale } = useTrans();
const { duration } = useFormat();
const lp = (path = '') => localePath(locale.value, path);
const media = computed(() => sectionVideo(props.content, videos.aarti));

const includes = computed(() => [
    {
        icon: UserCheck,
        text: t('A verified priest matched to your tradition and language'),
    },
    {
        icon: PackageCheck,
        text: t('Samagri kit and dakshina listed in the offer — no surprises'),
    },
    {
        icon: ScrollText,
        text: t('Sankalpam in your family names; gotra optional'),
    },
    {
        icon: Clock,
        text: t('Exact date, time and duration confirmed before payment'),
    },
]);
</script>

<template>
    <section
        class="container-page py-16 sm:py-24"
        aria-labelledby="poojas-title"
    >
        <SectionHeading
            v-reveal
            :eyebrow="t(content?.eyebrow ?? 'Poojas & homams')"
            :title="
                t(
                    content?.title ??
                        'Rituals performed with care, priced with honesty',
                )
            "
            :description="
                t(
                    content?.subtitle ??
                        'At your home in Hyderabad, Vijayawada and Visakhapatnam, or online from anywhere.',
                )
            "
        >
            <Link
                :href="lp('/poojas')"
                class="inline-flex h-11 items-center gap-2 rounded-full border border-border bg-card px-5 text-sm font-semibold transition hover:border-gold/60"
            >
                {{ t('All poojas') }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
        </SectionHeading>

        <div class="mt-10 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link
                    v-for="(s, i) in services"
                    :key="s.id"
                    v-reveal="i * 70"
                    :href="serviceUrl(locale, s)"
                    class="group relative isolate flex min-h-80 flex-col justify-end overflow-hidden rounded-3xl border border-white/10 p-5 text-white"
                >
                    <img
                        :src="serviceImage(s.slug, s.domain)"
                        :alt="''"
                        class="absolute inset-0 -z-20 size-full object-cover transition duration-700 group-hover:scale-110"
                        loading="lazy"
                    />
                    <div
                        class="absolute inset-0 -z-10 bg-gradient-to-t from-black via-black/55 to-black/5"
                    />
                    <span
                        v-if="s.category"
                        class="absolute top-4 left-4 rounded-full bg-black/40 px-2.5 py-1 text-[11px] font-medium ring-1 ring-white/20 backdrop-blur"
                        >{{ s.category.name }}</span
                    >
                    <span
                        v-if="s.is_featured"
                        class="absolute top-4 right-4 rounded-full bg-gold px-2.5 py-1 text-[10px] font-bold tracking-wide text-gold-foreground uppercase"
                        >{{ t('Popular') }}</span
                    >
                    <h3 class="text-xl font-semibold">{{ s.title }}</h3>
                    <p class="mt-1 line-clamp-2 text-sm text-white/75">
                        {{ s.summary }}
                    </p>
                    <div class="mt-4 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-lg font-bold text-gold">
                                {{
                                    s.pricing_type === 'fixed'
                                        ? s.price_label
                                        : t('Quote after review')
                                }}
                            </p>
                            <p
                                class="flex items-center gap-2 text-[11px] text-white/70"
                            >
                                <span class="inline-flex items-center gap-1"
                                    ><Clock
                                        class="size-3"
                                        aria-hidden="true"
                                    />{{ duration(s.duration_minutes) }}</span
                                >
                                <span
                                    v-if="s.delivery_modes.includes('home')"
                                    class="inline-flex items-center gap-1"
                                    ><Home
                                        class="size-3"
                                        aria-hidden="true"
                                    />{{ t('Home') }}</span
                                >
                                <span
                                    v-if="s.delivery_modes.includes('online')"
                                    class="inline-flex items-center gap-1"
                                    ><Video
                                        class="size-3"
                                        aria-hidden="true"
                                    />{{ t('Online') }}</span
                                >
                            </p>
                        </div>
                        <span
                            class="grid size-10 place-items-center rounded-full bg-white/15 ring-1 ring-white/25 backdrop-blur transition group-hover:bg-gold group-hover:text-gold-foreground"
                            aria-hidden="true"
                        >
                            <ArrowRight class="size-4" />
                        </span>
                    </div>
                </Link>
            </div>

            <aside
                v-reveal="200"
                class="relative isolate overflow-hidden rounded-3xl border border-border bg-card"
            >
                <div class="relative isolate h-56 overflow-hidden">
                    <BackgroundVideo
                        :src="media.src"
                        :poster="media.poster ?? content?.image ?? stock.thali"
                        toggle
                        toggle-class="top-3 right-3"
                    >
                        <div
                            class="absolute inset-0 bg-gradient-to-b from-black/10 via-transparent to-card"
                        />
                    </BackgroundVideo>
                    <p
                        class="absolute bottom-3 left-6 inline-flex items-center gap-1.5 rounded-full bg-black/45 px-2.5 py-1 text-[11px] font-medium text-white ring-1 ring-white/20 backdrop-blur"
                    >
                        <span
                            class="size-1.5 animate-pulse rounded-full bg-vermilion"
                            aria-hidden="true"
                        />
                        {{ t('Evening aarti') }}
                    </p>
                </div>
                <div class="p-6 pt-4">
                    <p
                        class="text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                    >
                        {{ t('Every pooja includes') }}
                    </p>
                    <ul class="mt-4 space-y-4">
                        <li
                            v-for="(item, i) in includes"
                            :key="i"
                            v-reveal="300 + i * 100"
                            class="flex gap-3 text-sm"
                        >
                            <span
                                class="grid size-8 shrink-0 place-items-center rounded-lg bg-success/12 text-success ring-1 ring-success/25"
                            >
                                <component
                                    :is="item.icon"
                                    class="size-4"
                                    aria-hidden="true"
                                />
                            </span>
                            <span class="pt-1 text-muted-foreground">{{
                                item.text
                            }}</span>
                        </li>
                    </ul>
                    <p
                        class="mt-6 flex items-start gap-2 rounded-xl bg-muted/60 p-3 text-xs text-muted-foreground"
                    >
                        <CheckCircle2
                            class="mt-0.5 size-4 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        {{
                            t(
                                'Don’t know your gotra? That’s fine — the sankalpam works without it.',
                            )
                        }}
                    </p>
                </div>
            </aside>
        </div>
    </section>
</template>
