<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Prose from '@/components/public/Prose.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import type { SeoMeta } from '@/types/public';

defineProps<{ seo: SeoMeta; reviewedAt: string }>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :title="t('Accessibility statement')"
        :subtitle="
            t(
                'We want everyone to be able to book services and read our information, whatever device, language or assistive technology they use.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Accessibility') },
        ]"
    >
        <template #meta>
            <p class="mt-4 text-sm text-muted-foreground">
                {{ t('Last reviewed') }}: {{ date(reviewedAt) }}
            </p>
        </template>
    </PageHeader>

    <div class="container-page max-w-3xl py-12">
        <Prose class="space-y-10">
            <section>
                <h2>{{ t('Our target') }}</h2>
                <p>
                    {{
                        t(
                            'We aim to meet the Web Content Accessibility Guidelines (WCAG) 2.2 at level AA across the public site, booking journey and account area.',
                        )
                    }}
                </p>
            </section>
            <section>
                <h2>{{ t('What we do') }}</h2>
                <ul>
                    <li>
                        {{
                            t(
                                'Every page works with a keyboard, with a visible focus indicator and a “Skip to content” link.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Form fields have visible labels, and errors are announced and linked to the field.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Status is never shown by colour alone; badges include text.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Calendars always have a list alternative, and dates can be typed.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Pages reflow at 320 pixels wide and remain usable at 200% zoom.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Telugu text uses a font that covers the script, with correct language tags.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Library articles have a reading-size control, and verses separate original script, transliteration and meaning.',
                            )
                        }}
                    </li>
                    <li>{{ t('No media plays automatically.') }}</li>
                </ul>
            </section>
            <section>
                <h2>{{ t('How we test') }}</h2>
                <p>
                    {{
                        t(
                            'We combine automated checks with manual testing using keyboards, screen readers on desktop and mobile, browser zoom and narrow screens — on both English and Telugu content.',
                        )
                    }}
                </p>
            </section>
            <section>
                <h2>{{ t('Known limitations') }}</h2>
                <ul>
                    <li>
                        {{
                            t(
                                'Our payment partner’s hosted page and external meeting tools are operated by third parties; we review their accessibility but cannot fix issues on their pages directly. Our support team can help you complete a booking another way.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Some older library content is available in English only; we show a notice when a Telugu version is not yet reviewed.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'Floor-plan files uploaded for Vastu consultations may not be accessible to screen readers; experts provide a written text summary.',
                            )
                        }}
                    </li>
                </ul>
            </section>
            <section>
                <h2>{{ t('Tell us about a barrier') }}</h2>
                <p>
                    {{
                        t(
                            'If something does not work for you, please tell us. We aim to reply within two working days and will help you complete your task another way in the meantime.',
                        )
                    }}
                </p>
            </section>
        </Prose>
        <InfoCallout
            tone="gold"
            class="mt-8"
            :title="t('Report an accessibility problem')"
        >
            <Link :href="lp('/contact?topic=general&about=Accessibility')">{{
                t('Use the contact form')
            }}</Link>
        </InfoCallout>
    </div>
</template>
