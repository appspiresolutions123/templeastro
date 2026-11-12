<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BellRing,
    Bookmark,
    CalendarClock,
    CalendarSync,
    Moon,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';
import { stock } from '@/lib/imagery';
import { localePath } from '@/lib/links';
import type { HomeSection } from '@/types/home';

/*
 * Promotes the My family hub. Signed-in devotees go straight to it; guests go to sign-in and
 * come back to the hub afterwards.
 */
defineProps<{ content?: HomeSection | null }>();

const { t, locale } = useTrans();
const page = usePage();

const signedIn = computed(() =>
    Boolean((page.props.auth as { user?: unknown } | undefined)?.user),
);
const familyPath = computed(() => localePath(locale.value, '/account/family'));
const href = computed(() =>
    signedIn.value
        ? familyPath.value
        : `${localePath(locale.value, '/sign-in')}?return=${encodeURIComponent(familyPath.value)}`,
);

const features = computed(() => [
    {
        icon: Users,
        title: t('Family members'),
        text: t('Save names, relations and birth details once.'),
    },
    {
        icon: Moon,
        title: t('Tithi dates'),
        text: t('Birthdays and remembrance days by tithi or calendar date.'),
    },
    {
        icon: BellRing,
        title: t('Reminders'),
        text: t('An email before each date, only if you ask for one.'),
    },
    {
        icon: CalendarSync,
        title: t('Calendar feed'),
        text: t('See every family date in your phone calendar.'),
    },
    {
        icon: Bookmark,
        title: t('Saved temples & priests'),
        text: t('Keep the places and people you trust close.'),
    },
]);
</script>

<template>
    <section
        class="container-page py-16 sm:py-24"
        aria-labelledby="family-title"
        data-testid="home-family"
    >
        <div
            class="relative isolate grid gap-10 overflow-hidden rounded-[2rem] border border-border bg-card p-6 sm:p-10 lg:grid-cols-[1.1fr_1fr] lg:p-12"
        >
            <div
                class="absolute -top-24 -left-24 -z-10 size-72 rounded-full bg-gold/10 blur-3xl"
                aria-hidden="true"
            />
            <div v-reveal class="flex flex-col justify-center">
                <p
                    class="mb-3 inline-flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                >
                    <span class="h-px w-6 bg-gold/60" aria-hidden="true" />
                    {{ t(content?.eyebrow ?? 'My family') }}
                </p>
                <h2
                    id="family-title"
                    class="text-3xl font-bold tracking-tight text-balance sm:text-4xl"
                >
                    {{
                        t(
                            content?.title ??
                                'Every family observance, remembered for you',
                        )
                    }}
                </h2>
                <p class="mt-3 text-muted-foreground">
                    {{
                        t(
                            content?.subtitle ??
                                'Save family members once, keep tithi birthdays and remembrance days, get reminders before they arrive and see them in your phone calendar.',
                        )
                    }}
                </p>
                <ul class="mt-6 grid gap-4 sm:grid-cols-2">
                    <li
                        v-for="(feature, i) in features"
                        :key="i"
                        class="flex gap-3"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/12 text-info ring-1 ring-primary/25"
                        >
                            <component
                                :is="feature.icon"
                                class="size-4"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="text-sm">
                            <span class="block font-semibold">{{
                                feature.title
                            }}</span>
                            <span class="text-muted-foreground">{{
                                feature.text
                            }}</span>
                        </span>
                    </li>
                </ul>
                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <Link
                        :href="href"
                        class="group inline-flex h-12 items-center gap-2 rounded-full bg-gold px-6 font-semibold text-gold-foreground transition hover:-translate-y-0.5 hover:bg-gold/90"
                        data-testid="family-cta"
                    >
                        {{
                            signedIn
                                ? t('Open My family')
                                : t('Sign in to start your family hub')
                        }}
                        <ArrowRight
                            class="size-4 transition group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </Link>
                    <p class="text-xs text-muted-foreground">
                        {{ t('Free with your Temple Astro account.') }}
                    </p>
                </div>
            </div>

            <div
                v-reveal="150"
                class="relative isolate min-h-80 overflow-hidden rounded-3xl"
                aria-hidden="true"
            >
                <img
                    :src="content?.image ?? stock.lightingDiya"
                    alt=""
                    class="absolute inset-0 -z-20 size-full object-cover"
                    loading="lazy"
                />
                <div
                    class="absolute inset-0 -z-10 bg-gradient-to-t from-black/85 via-black/40 to-black/10"
                />
                <div
                    class="absolute inset-x-4 bottom-4 space-y-2.5 sm:inset-x-6 sm:bottom-6"
                >
                    <p
                        class="text-[11px] font-semibold tracking-[0.18em] text-white/70 uppercase"
                    >
                        {{ t('Example') }}
                    </p>
                    <div
                        class="flex items-center gap-3 rounded-2xl bg-white/12 p-3 text-white ring-1 ring-white/20 backdrop-blur-md"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-gold text-gold-foreground"
                            ><Moon class="size-5"
                        /></span>
                        <span class="min-w-0 text-sm">
                            <span class="block font-semibold">{{
                                t('Amma’s tithi birthday')
                            }}</span>
                            <span
                                class="block truncate text-xs text-white/75"
                                >{{
                                    t('Karthika Shukla Panchami · in 12 days')
                                }}</span
                            >
                        </span>
                    </div>
                    <div
                        class="flex items-center gap-3 rounded-2xl bg-white/12 p-3 text-white ring-1 ring-white/20 backdrop-blur-md sm:ml-8"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary text-primary-foreground"
                            ><CalendarClock class="size-5"
                        /></span>
                        <span class="min-w-0 text-sm">
                            <span class="block font-semibold">{{
                                t('Reminder set')
                            }}</span>
                            <span
                                class="block truncate text-xs text-white/75"
                                >{{
                                    t(
                                        'Email 3 days before · added to your calendar',
                                    )
                                }}</span
                            >
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
