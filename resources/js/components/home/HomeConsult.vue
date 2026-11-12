<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    Ban,
    Clock3,
    Languages,
    Phone,
    ReceiptIndianRupee,
    ShieldCheck,
    Video,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BackgroundVideo from '@/components/home/BackgroundVideo.vue';
import ConsultPhoneFlow from '@/components/home/ConsultPhoneFlow.vue';
import ProviderAvatar from '@/components/site/ProviderAvatar.vue';
import { useTrans } from '@/composables/useTrans';
import { sectionVideo, videos } from '@/lib/imagery';
import { bookUrl, localePath, providerUrl, serviceUrl } from '@/lib/links';
import type { ServiceCard } from '@/types/domain';
import type { HomeAstrologer, HomeSection } from '@/types/home';

const props = defineProps<{
    content?: HomeSection | null;
    astrologers: HomeAstrologer[];
    services: ServiceCard[];
}>();

const { t, locale } = useTrans();
const isDefaultTitle = computed(
    () =>
        !props.content?.title ||
        props.content.title === 'Talk to a verified astrologer',
);
const lp = (path = '') => localePath(locale.value, path);
const media = computed(() => sectionVideo(props.content, videos.stars));

const topics = computed(() => [
    { key: 'all', label: t('All topics') },
    {
        key: 'career',
        label: t('Career & education'),
        match: /career|education/i,
    },
    {
        key: 'marriage',
        label: t('Marriage & relationships'),
        match: /marriage|relationship|compatib/i,
    },
    {
        key: 'chart',
        label: t('Birth chart'),
        match: /birth chart|life transitions/i,
    },
    { key: 'muhurtham', label: t('Muhurtham'), match: /muhurtham/i },
]);
const topic = ref('all');

const filtered = computed(() => {
    const selected = topics.value.find((x) => x.key === topic.value);

    if (!selected || !('match' in selected) || !selected.match) {
        return props.astrologers;
    }

    return props.astrologers.filter(
        (a) =>
            a.specializations.some((s) => selected.match!.test(s)) ||
            a.packages.some((p) => selected.match!.test(p.title)),
    );
});

const firstPackage = (a: HomeAstrologer) => a.packages[0];

const bookHref = (a: HomeAstrologer, mode: 'online' | 'phone') => {
    const pkg = firstPackage(a);

    return pkg
        ? bookUrl(locale.value, pkg.id, `?provider=${a.id}&mode=${mode}`)
        : providerUrl(locale.value, a);
};

const promises = computed(() => [
    {
        icon: ReceiptIndianRupee,
        title: t('One fixed price'),
        text: t('Pay per session, never per minute. No wallet top-ups.'),
    },
    {
        icon: ShieldCheck,
        title: t('Verified astrologers'),
        text: t('Identity and training references checked before listing.'),
    },
    {
        icon: Clock3,
        title: t('Scheduled, not rushed'),
        text: t(
            'Book a time that suits you; the astrologer prepares beforehand.',
        ),
    },
    {
        icon: Ban,
        title: t('No fear-selling'),
        text: t('No guaranteed outcomes, no gemstone or remedy upsells.'),
    },
]);
</script>

<template>
    <section
        class="relative isolate overflow-hidden border-y border-border/60 py-16 sm:py-24"
        aria-labelledby="consult-title"
    >
        <BackgroundVideo
            :src="media.src"
            :poster="media.poster ?? content?.image ?? null"
            toggle
            toggle-class="top-4 right-4"
            media-class="opacity-60"
        >
            <div
                class="absolute inset-0 bg-gradient-to-b from-background via-background/75 to-background"
            />
        </BackgroundVideo>

        <div class="container-page">
            <div
                class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between"
            >
                <div v-reveal class="max-w-2xl">
                    <p
                        class="mb-3 inline-flex items-center gap-2 rounded-full border border-primary/40 bg-primary/12 px-3 py-1 text-xs font-semibold text-info"
                    >
                        <Video class="size-3.5" aria-hidden="true" />
                        {{ t(content?.eyebrow ?? 'Astrology consultations') }}
                    </p>
                    <h2
                        id="consult-title"
                        class="text-3xl font-bold tracking-tight sm:text-4xl"
                    >
                        {{
                            t(content?.title ?? 'Talk to a verified astrologer')
                        }}
                        <span v-if="isDefaultTitle" class="text-gradient">{{
                            t('on your schedule')
                        }}</span>
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        {{
                            t(
                                content?.subtitle ??
                                    'Choose an expert, share only the details they need, pick a time and join a video or phone call. One fixed price per session — you know the total before you pay.',
                            )
                        }}
                    </p>
                </div>
                <Link
                    v-reveal="100"
                    :href="lp('/astrology/experts')"
                    class="inline-flex h-11 items-center gap-2 self-start rounded-full border border-border bg-card px-5 text-sm font-semibold transition hover:border-primary/50 lg:self-auto"
                >
                    {{ t('View all astrologers') }}
                    <ArrowRight class="size-4" aria-hidden="true" />
                </Link>
            </div>

            <div
                v-reveal="150"
                class="-mx-4 mt-8 scrollbar-none flex gap-2 overflow-x-auto px-4 pb-1"
                role="group"
                :aria-label="t('Filter by topic')"
            >
                <button
                    v-for="item in topics"
                    :key="item.key"
                    type="button"
                    class="h-9 shrink-0 rounded-full px-4 text-sm font-medium transition"
                    :class="
                        topic === item.key
                            ? 'bg-gold text-gold-foreground'
                            : 'bg-card text-muted-foreground ring-1 ring-border hover:text-foreground'
                    "
                    :aria-pressed="topic === item.key"
                    @click="topic = item.key"
                >
                    {{ item.label }}
                </button>
            </div>

            <div class="mt-8 grid items-start gap-10 lg:grid-cols-[1.5fr_1fr]">
                <div>
                    <TransitionGroup
                        tag="div"
                        class="grid gap-4 sm:grid-cols-2"
                        move-class="transition duration-500"
                        enter-active-class="transition duration-500"
                        enter-from-class="opacity-0 scale-95"
                        leave-active-class="hidden"
                    >
                        <article
                            v-for="a in filtered"
                            :key="a.id"
                            class="group relative flex card-hover flex-col rounded-3xl border border-border bg-card/80 p-5 backdrop-blur"
                        >
                            <div class="flex items-start gap-4">
                                <div class="relative">
                                    <span
                                        class="absolute -inset-1 rounded-[1.2rem] bg-gradient-to-br from-gold via-vermilion to-primary opacity-80 blur-[2px]"
                                        aria-hidden="true"
                                    />
                                    <ProviderAvatar
                                        :initials="a.initials"
                                        :accent="a.accent"
                                        :photo-url="a.photo_url"
                                        class="relative"
                                    />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h3
                                        class="flex items-center gap-1.5 font-semibold"
                                    >
                                        <Link
                                            :href="providerUrl(locale, a)"
                                            class="truncate hover:underline"
                                            >{{ a.name }}</Link
                                        >
                                        <BadgeCheck
                                            v-if="a.verified"
                                            class="size-4 shrink-0 text-success"
                                            :aria-label="t('Verified')"
                                        />
                                    </h3>
                                    <p
                                        class="line-clamp-2 text-xs text-muted-foreground"
                                    >
                                        {{ a.headline }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4 flex flex-wrap gap-1.5">
                                <span
                                    v-for="s in a.specializations.slice(0, 3)"
                                    :key="s"
                                    class="rounded-full bg-primary/10 px-2.5 py-0.5 text-[11px] font-medium text-info ring-1 ring-primary/20"
                                    >{{ s }}</span
                                >
                            </div>

                            <dl
                                class="mt-4 grid grid-cols-2 gap-2 text-xs text-muted-foreground"
                            >
                                <div class="flex items-center gap-1.5">
                                    <Languages
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <dt class="sr-only">
                                        {{ t('Languages') }}
                                    </dt>
                                    <dd class="truncate">
                                        {{ a.languages.join(', ') }}
                                    </dd>
                                </div>
                                <div v-if="a.experience_years">
                                    <dt class="sr-only">
                                        {{ t('Experience') }}
                                    </dt>
                                    <dd>
                                        {{
                                            t(':years years of practice', {
                                                years: a.experience_years,
                                            })
                                        }}
                                    </dd>
                                </div>
                            </dl>

                            <div
                                class="mt-4 flex items-end justify-between border-t border-border/70 pt-4"
                            >
                                <div>
                                    <p
                                        class="text-[11px] tracking-wide text-muted-foreground uppercase"
                                    >
                                        {{ t('Sessions from') }}
                                    </p>
                                    <p class="text-lg font-bold">
                                        {{
                                            a.from_price ??
                                            t('Quote after review')
                                        }}
                                    </p>
                                    <p
                                        v-if="firstPackage(a)"
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        {{ firstPackage(a).title }} ·
                                        {{ firstPackage(a).duration_minutes }}
                                        min
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4 grid grid-cols-2 gap-2">
                                <Link
                                    v-if="a.delivery_modes.includes('online')"
                                    :href="bookHref(a, 'online')"
                                    class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-primary text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                                >
                                    <Video class="size-4" aria-hidden="true" />
                                    {{ t('Video call') }}
                                </Link>
                                <Link
                                    v-if="a.delivery_modes.includes('phone')"
                                    :href="bookHref(a, 'phone')"
                                    class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-border text-sm font-semibold transition hover:border-primary/50"
                                >
                                    <Phone class="size-4" aria-hidden="true" />
                                    {{ t('Phone call') }}
                                </Link>
                                <Link
                                    v-if="!a.delivery_modes.includes('phone')"
                                    :href="providerUrl(locale, a)"
                                    class="inline-flex h-10 items-center justify-center rounded-xl border border-border text-sm font-semibold transition hover:border-primary/50"
                                >
                                    {{ t('View profile') }}
                                </Link>
                            </div>
                        </article>
                    </TransitionGroup>
                    <p
                        v-if="!filtered.length"
                        class="rounded-2xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'No astrologer lists this topic yet. Try another topic or browse all experts.',
                            )
                        }}
                    </p>

                    <div
                        v-if="services.length"
                        class="mt-6 flex flex-wrap gap-2"
                    >
                        <Link
                            v-for="s in services"
                            :key="s.id"
                            :href="serviceUrl(locale, s)"
                            class="inline-flex items-center gap-2 rounded-full border border-border bg-card px-3.5 py-1.5 text-xs font-medium transition hover:border-gold/60"
                        >
                            {{ s.title }} ·
                            <span class="text-gold">{{ s.price_label }}</span>
                        </Link>
                    </div>
                </div>

                <div v-reveal="200" class="lg:sticky lg:top-32">
                    <ConsultPhoneFlow />
                </div>
            </div>

            <ul class="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="(p, i) in promises"
                    :key="p.title"
                    v-reveal="i * 80"
                    class="rounded-2xl border border-border bg-card/70 p-5 backdrop-blur"
                >
                    <span
                        class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-gold/25 to-vermilion/15 text-gold ring-1 ring-gold/25"
                    >
                        <component
                            :is="p.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <p class="mt-3 font-semibold">{{ p.title }}</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ p.text }}
                    </p>
                </li>
            </ul>
        </div>
    </section>
</template>
