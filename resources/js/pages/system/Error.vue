<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Compass, Hammer, Lock, RotateCw, SearchX, Timer } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { translate } from '@/composables/useTrans';

const props = defineProps<{ status: number }>();

const page = usePage();
const locale = computed(
    () =>
        (page.props.locale as string) ||
        (page.url.match(/^\/(en|te)\b/)?.[1] ?? 'en'),
);
const t = (key: string) => translate(locale.value, key);

const reload = () => window.location.reload();

/** Popular destinations so a missing page is never a dead end. */
const popular = computed(() => [
    { label: t('Poojas'), href: `/${locale.value}/poojas` },
    { label: t('Astrology'), href: `/${locale.value}/astrology` },
    { label: t('Temples'), href: `/${locale.value}/temples` },
    { label: t('Panchangam'), href: `/${locale.value}/panchangam` },
    { label: t('Festivals'), href: `/${locale.value}/festivals` },
    { label: t('Help centre'), href: `/${locale.value}/help` },
]);

const content = computed(
    () =>
        ({
            404: {
                icon: SearchX,
                title: t('We could not find that page'),
                body: t(
                    'It may have moved or been withdrawn. Try search or head back home.',
                ),
            },
            410: {
                icon: SearchX,
                title: t('This content was withdrawn'),
                body: t(
                    'It is no longer published. Related pages may still help.',
                ),
            },
            403: {
                icon: Lock,
                title: t('This page is not available to you'),
                body: t(
                    'If you think you should have access, sign in with the right account or contact support.',
                ),
            },
            429: {
                icon: Timer,
                title: t('Please slow down'),
                body: t(
                    'Too many requests in a short time. Wait a moment and try again.',
                ),
            },
            503: {
                icon: Hammer,
                title: t('Planned maintenance'),
                body: t(
                    'We are making improvements. Your bookings are safe; please check back shortly.',
                ),
            },
            500: {
                icon: Compass,
                title: t('Something went wrong on our side'),
                body: t(
                    'Your request was not completed. Try again — if it keeps happening, contact support.',
                ),
            },
        })[props.status] ?? {
            icon: Compass,
            title: t('Something went wrong'),
            body: t('Please try again.'),
        },
);
</script>

<template>
    <Head :title="content.title">
        <meta name="robots" content="noindex" />
    </Head>
    <section class="relative overflow-hidden">
        <div
            class="pointer-events-none absolute inset-0 bg-aurora"
            aria-hidden="true"
        />
        <div
            class="relative container-page flex min-h-[60vh] flex-col items-center justify-center py-20 text-center"
        >
            <span
                class="mb-6 grid size-20 place-items-center rounded-3xl bg-gradient-to-br from-primary/30 to-vermilion/20 ring-1 ring-primary/30"
            >
                <component
                    :is="content.icon"
                    class="size-9 text-gold"
                    aria-hidden="true"
                />
            </span>
            <p class="mb-2 text-sm font-semibold tracking-[0.3em] text-gold">
                {{ status }}
            </p>
            <h1 class="text-3xl font-bold sm:text-4xl">{{ content.title }}</h1>
            <p class="mt-3 max-w-lg text-muted-foreground">
                {{ content.body }}
            </p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <Button as-child
                    ><Link :href="`/${locale}`">{{
                        t('Go to home')
                    }}</Link></Button
                >
                <Button as-child variant="outline"
                    ><Link :href="`/${locale}/search`">{{
                        t('Search')
                    }}</Link></Button
                >
                <Button v-if="status >= 500" variant="ghost" @click="reload"
                    ><RotateCw class="size-4" /> {{ t('Retry') }}</Button
                >
                <Button as-child variant="ghost"
                    ><Link :href="`/${locale}/contact`">{{
                        t('Contact support')
                    }}</Link></Button
                >
            </div>
            <nav
                v-if="status === 404 || status === 410"
                class="mt-10 w-full max-w-xl"
                :aria-label="t('Popular pages')"
            >
                <p
                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ t('Popular pages') }}
                </p>
                <ul class="mt-3 flex flex-wrap justify-center gap-2">
                    <li v-for="link in popular" :key="link.href">
                        <Link
                            :href="link.href"
                            class="inline-flex min-h-10 items-center rounded-full border border-border bg-card/70 px-4 text-sm transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                            >{{ link.label }}</Link
                        >
                    </li>
                </ul>
            </nav>
        </div>
    </section>
</template>
