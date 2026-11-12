<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    ClipboardCheck,
    LayoutDashboard,
    LockKeyhole,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import { useTrans } from '@/composables/useTrans';
import { sectionVideo, stock, videos } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type { HomeSection } from '@/types/home';

/*
 * Invitation for providers. Applications go through the contact form (general topic with a
 * prefilled subject) so the partnerships team can verify each applicant.
 */
const props = defineProps<{ content?: HomeSection | null }>();

const { t, locale } = useTrans();
const media = computed(() => sectionVideo(props.content, videos.torchAarti));

const applyHref = computed(
    () =>
        `${localePath(locale.value, '/contact')}?${new URLSearchParams({
            topic: 'general',
            about: t('Partner application'),
        }).toString()}`,
);

const roles = computed(() => [
    t('Priests'),
    t('Astrologers'),
    t('Vastu experts'),
    t('Tour operators'),
]);

const benefits = computed(() => [
    {
        icon: LayoutDashboard,
        title: t('Your own portal'),
        text: t(
            'Manage your profile, services, availability and bookings in one place.',
        ),
    },
    {
        icon: ClipboardCheck,
        title: t('Reviewed by our team'),
        text: t(
            'We verify every partner and approve changes before families see them.',
        ),
    },
    {
        icon: Wallet,
        title: t('Secure online payments'),
        text: t(
            'Families pay online through Temple Astro, and every booking reaches you with an exact, agreed price.',
        ),
    },
    {
        icon: LockKeyhole,
        title: t('Only the details you need'),
        text: t(
            'Each booking shares just what you need to serve the family — nothing more.',
        ),
    },
]);
</script>

<template>
    <section
        class="relative isolate overflow-hidden bg-[#050916] py-16 text-white sm:py-24"
        aria-labelledby="partners-title"
        data-testid="home-partners"
    >
        <BackgroundVideo
            :src="media.src"
            :poster="media.poster ?? content?.image ?? stock.fireRitual"
            toggle
            toggle-class="top-4 right-4"
        >
            <div
                class="absolute inset-0 bg-gradient-to-r from-[#050916] via-[#050916]/80 to-[#050916]/40"
            />
            <div
                class="absolute inset-0 bg-gradient-to-t from-[#050916] via-transparent to-[#050916]/70"
            />
        </BackgroundVideo>

        <div
            class="relative container-page grid items-center gap-10 lg:grid-cols-[1fr_1.1fr]"
        >
            <div v-reveal>
                <p
                    class="mb-3 inline-flex max-w-full items-center gap-2 rounded-xl border border-gold/40 bg-black/30 px-3 py-1 text-xs font-semibold text-gold backdrop-blur"
                >
                    {{
                        t(
                            content?.eyebrow ??
                                'For priests, astrologers, Vastu experts and tour operators',
                        )
                    }}
                </p>
                <h2
                    id="partners-title"
                    class="text-3xl font-bold tracking-tight text-balance sm:text-5xl"
                >
                    {{ t(content?.title ?? 'Serve with Temple Astro') }}
                </h2>
                <p class="mt-4 max-w-xl text-white/80">
                    {{
                        t(
                            content?.subtitle ??
                                'Reach families who value your tradition. We verify every partner, collect payments online and share only the details you need to serve each booking.',
                        )
                    }}
                </p>
                <ul class="mt-6 flex flex-wrap gap-2">
                    <li
                        v-for="role in roles"
                        :key="role"
                        class="rounded-full bg-white/10 px-3 py-1.5 text-xs font-medium ring-1 ring-white/20 backdrop-blur"
                    >
                        {{ role }}
                    </li>
                </ul>
                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <Link
                        :href="applyHref"
                        class="group inline-flex h-12 items-center gap-2 rounded-full bg-gold px-6 font-semibold text-gold-foreground transition hover:-translate-y-0.5 hover:bg-gold/90"
                        data-testid="partners-cta"
                    >
                        {{ t('Apply to partner') }}
                        <ArrowRight
                            class="size-4 transition group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </Link>
                    <a
                        href="/partner"
                        class="inline-flex h-12 items-center rounded-full px-4 text-sm font-semibold text-white/80 underline-offset-4 transition hover:text-white hover:underline"
                    >
                        {{ t('Partner sign-in') }}
                    </a>
                </div>
            </div>

            <ul class="grid gap-3 sm:grid-cols-2">
                <li
                    v-for="(benefit, i) in benefits"
                    :key="i"
                    v-reveal="i * 90"
                    class="rounded-3xl border border-white/15 bg-white/[0.07] p-5 backdrop-blur-xl"
                >
                    <span
                        class="grid size-10 place-items-center rounded-xl bg-gold/15 text-gold ring-1 ring-gold/30"
                    >
                        <component
                            :is="benefit.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <p class="mt-4 font-semibold">{{ benefit.title }}</p>
                    <p class="mt-1 text-sm text-white/70">
                        {{ benefit.text }}
                    </p>
                </li>
            </ul>
        </div>
    </section>
</template>
