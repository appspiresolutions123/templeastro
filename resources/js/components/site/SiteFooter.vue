<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Clock, Mail } from '@lucide/vue';
import { computed } from 'vue';
import BrandLogo from '@/components/site/BrandLogo.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';

const page = usePage();
const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const columns = computed(() => [
    {
        title: t('Services'),
        links: [
            [t('Poojas & priests'), lp('/poojas')],
            [t('Find a priest'), lp('/priests')],
            [t('Astrology appointments'), lp('/astrology')],
            [t('Vastu consultations'), lp('/vastu')],
            [t('Pilgrimage packages'), lp('/pilgrimages')],
        ],
    },
    {
        title: t('Explore'),
        links: [
            [t('Temple directory'), lp('/temples')],
            [t('Panchangam'), lp('/panchangam')],
            [t('Festivals'), lp('/festivals')],
            [t('Dharma Library'), lp('/dharma')],
        ],
    },
    {
        title: t('Help'),
        links: [
            [t('Help centre'), lp('/help')],
            [t('Contact us'), lp('/contact')],
            [t('Cancellation & refunds'), lp('/policies/cancellation-refunds')],
            [t('Accessibility'), lp('/accessibility')],
        ],
    },
    {
        title: t('Company'),
        links: [
            [t('About Temple Astro'), lp('/about')],
            [t('Terms of service'), lp('/policies/terms')],
            [t('Privacy notice'), lp('/policies/privacy')],
            [t('Cookies'), lp('/policies/cookies')],
        ],
    },
]);
</script>

<template>
    <footer
        data-print="hide"
        class="relative mt-20 overflow-hidden border-t border-border/70 bg-surface"
    >
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-gold/60 to-transparent"
            aria-hidden="true"
        />
        <div class="container-page py-14">
            <div class="grid gap-10 lg:grid-cols-[1.3fr_2fr]">
                <div class="max-w-sm space-y-4">
                    <BrandLogo :subtitle="t('Sanatana Dharma services')" />
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                'Verified priests, scheduled astrology and Vastu appointments, reviewed temple information and daily observances — in one place, with honest prices and clear policies.',
                            )
                        }}
                    </p>
                    <ul class="space-y-2 text-sm text-muted-foreground">
                        <li class="flex items-center gap-2">
                            <Mail class="size-4 text-gold" aria-hidden="true" />
                            <a
                                :href="`mailto:${page.props.support?.email}`"
                                class="hover:text-foreground"
                                >{{ page.props.support?.email }}</a
                            >
                        </li>
                        <li class="flex items-center gap-2">
                            <Clock
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            {{ page.props.support?.hours }}
                        </li>
                    </ul>
                </div>
                <div class="grid grid-cols-2 gap-8 sm:grid-cols-4">
                    <div v-for="column in columns" :key="column.title">
                        <h2 class="mb-3 text-sm font-semibold">
                            {{ column.title }}
                        </h2>
                        <ul class="space-y-2.5">
                            <li
                                v-for="[label, href] in column.links"
                                :key="href"
                            >
                                <Link
                                    :href="href"
                                    class="text-sm text-muted-foreground transition hover:text-foreground"
                                    >{{ label }}</Link
                                >
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div
                class="mt-12 flex flex-col gap-4 border-t border-border/70 pt-6 text-xs text-muted-foreground md:flex-row md:items-center md:justify-between"
            >
                <p class="max-w-3xl">
                    © {{ new Date().getFullYear() }} Temple Astro.
                    {{
                        t(
                            'Temple listings are informational and do not imply any affiliation or endorsement. Spiritual guidance does not guarantee outcomes or replace professional medical, legal or financial advice.',
                        )
                    }}
                </p>
            </div>
        </div>
    </footer>
</template>
