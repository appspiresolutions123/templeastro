<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    HeartHandshake,
    ReceiptIndianRupee,
    Route,
    Ticket,
} from '@lucide/vue';
import { computed } from 'vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import PackageCard from '@/components/pilgrimage/PackageCard.vue';
import { useTrans } from '@/composables/useTrans';
import { sectionVideo, stock, videos } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type { HomeSection } from '@/types/home';
import type { PackageCard as PackageCardType } from '@/types/pilgrimage';

/*
 * Featured published packages from verified tour operators. Packages never include darshan or
 * seva tickets, so the notice is repeated here as on every package page.
 */
const props = defineProps<{
    packages: PackageCardType[];
    content?: HomeSection | null;
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);
const media = computed(() => sectionVideo(props.content, videos.haridwar));

const promises = computed(() => [
    { icon: BadgeCheck, text: t('Verified tour operators') },
    { icon: ReceiptIndianRupee, text: t('Per-adult price before you request') },
    { icon: HeartHandshake, text: t('Elderly-friendly options') },
]);
</script>

<template>
    <section
        class="relative isolate overflow-hidden bg-[#050916] py-16 text-white sm:py-24"
        aria-labelledby="pilgrimage-title"
        data-testid="home-pilgrimage"
    >
        <BackgroundVideo
            :src="media.src"
            :poster="media.poster ?? content?.image ?? stock.templeTowers"
            toggle
            toggle-class="top-4 right-4"
        >
            <div
                class="absolute inset-0 bg-gradient-to-b from-[#050916] via-[#050916]/65 to-[#050916]"
            />
            <div
                class="absolute inset-0 bg-gradient-to-r from-[#050916]/80 via-transparent to-[#050916]/50"
            />
        </BackgroundVideo>

        <div class="relative container-page">
            <div
                class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between"
            >
                <div v-reveal class="max-w-2xl">
                    <p
                        class="mb-3 inline-flex items-center gap-2 rounded-full border border-gold/40 bg-black/30 px-3 py-1 text-xs font-semibold text-gold backdrop-blur"
                    >
                        <Route class="size-3.5" aria-hidden="true" />
                        {{
                            t(content?.eyebrow ?? 'Pilgrimages & temple trips')
                        }}
                    </p>
                    <h2
                        id="pilgrimage-title"
                        class="text-3xl font-bold tracking-tight text-balance sm:text-4xl"
                    >
                        {{
                            t(
                                content?.title ??
                                    'Temple trips with verified tour operators',
                            )
                        }}
                    </h2>
                    <p class="mt-3 text-white/80">
                        {{
                            t(
                                content?.subtitle ??
                                    'Group yatras with clear itineraries, per-adult prices and elderly-friendly options. Pick a departure and the operator confirms your seats.',
                            )
                        }}
                    </p>
                    <ul class="mt-5 flex flex-wrap gap-2 text-xs font-medium">
                        <li
                            v-for="(item, i) in promises"
                            :key="i"
                            class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1.5 ring-1 ring-white/15 backdrop-blur"
                        >
                            <component
                                :is="item.icon"
                                class="size-3.5 text-gold"
                                aria-hidden="true"
                            />
                            {{ item.text }}
                        </li>
                    </ul>
                </div>
                <Link
                    v-reveal="100"
                    :href="lp('/pilgrimages')"
                    class="group inline-flex h-12 shrink-0 items-center gap-2 self-start rounded-full bg-gold px-6 font-semibold whitespace-nowrap text-gold-foreground transition hover:-translate-y-0.5 hover:bg-gold/90 lg:self-auto"
                >
                    {{ t('Browse all pilgrimages') }}
                    <ArrowRight
                        class="size-4 transition group-hover:translate-x-1"
                        aria-hidden="true"
                    />
                </Link>
            </div>

            <ul
                class="mt-10 grid gap-5 text-card-foreground md:grid-cols-2 lg:grid-cols-3"
            >
                <li
                    v-for="(pkg, i) in packages"
                    :key="pkg.id"
                    v-reveal="i * 90"
                    class="[&_article]:h-full [&_article]:border-white/10 [&_article]:shadow-2xl"
                >
                    <PackageCard :pkg="pkg" />
                </li>
            </ul>

            <p
                v-reveal="200"
                class="mt-8 flex items-start gap-3 rounded-2xl border border-gold/25 bg-black/40 p-4 text-sm text-white/80 backdrop-blur-md"
                data-testid="darshan-notice"
            >
                <Ticket
                    class="mt-0.5 size-5 shrink-0 text-gold"
                    aria-hidden="true"
                />
                <span>
                    <span class="font-semibold text-white">{{
                        t('Darshan and seva tickets are not included')
                    }}</span>
                    —
                    {{
                        t(
                            'Book darshan, seva and accommodation tickets on the temple’s official channel. The tour operator only assists with travel, stay and queues; Temple Astro and the operator do not sell temple tickets.',
                        )
                    }}
                </span>
            </p>
        </div>
    </section>
</template>
