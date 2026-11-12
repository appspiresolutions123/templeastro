<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    Building2,
    FileCheck2,
    Handshake,
    Landmark,
    Mail,
    ShieldAlert,
} from '@lucide/vue';
import { computed } from 'vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import type { SeoMeta } from '@/types/public';

defineProps<{ seo: SeoMeta; serviceZones: string[]; supportEmail: string }>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const principles = computed(() => [
    {
        icon: BadgeCheck,
        title: t('Providers are independent and verified'),
        body: t(
            'Priests, astrologers and Vastu experts are independent professionals. Before they appear, our operations team checks identity and the scope we publish on their profile, with the date of that check.',
        ),
    },
    {
        icon: FileCheck2,
        title: t('Information is reviewed and sourced'),
        body: t(
            'Temple, festival, Panchangam and library pages are written or checked by editors and approved by a separate reviewer. Each shows its source and review date.',
        ),
    },
    {
        icon: Handshake,
        title: t('Prices are exact before payment'),
        body: t(
            'Every booking starts as a request. We confirm a provider and send an exact offer; you pay only after you accept it.',
        ),
    },
    {
        icon: ShieldAlert,
        title: t('We do not promise outcomes'),
        body: t(
            'Rituals and consultations are acts of faith and guidance. We never guarantee spiritual, health, relationship, legal or financial results.',
        ),
    },
]);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :image="stock.aarti"
        :eyebrow="t('About us')"
        :title="t('About Temple Astro')"
        :subtitle="
            t(
                'A careful way to arrange Hindu religious services and find trustworthy information — built around honesty, verification and respect for tradition.',
            )
        "
        :breadcrumbs="[{ label: t('Home'), href: lp() }, { label: t('About') }]"
    />

    <div
        class="container-page grid grid-cols-1 gap-12 py-12 lg:grid-cols-[minmax(0,1fr)_20rem]"
    >
        <div class="space-y-12">
            <section>
                <h2 class="text-2xl font-bold">{{ t('Our mission') }}</h2>
                <p class="mt-3 text-muted-foreground">
                    {{
                        t(
                            'Families want to observe rituals properly, consult knowledgeable people and understand their traditions — without uncertainty about who is coming, what it costs or whether information is reliable. Temple Astro brings verified providers, exact offers and reviewed information together in one place.',
                        )
                    }}
                </p>
            </section>

            <section>
                <h2 class="text-2xl font-bold">{{ t('How we work') }}</h2>
                <div class="mt-5 grid gap-3 sm:grid-cols-2">
                    <div
                        v-for="item in principles"
                        :key="item.title"
                        class="rounded-2xl border border-border bg-card p-5"
                    >
                        <component
                            :is="item.icon"
                            class="size-6 text-gold"
                            aria-hidden="true"
                        />
                        <h3 class="mt-3 font-semibold">{{ item.title }}</h3>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            {{ item.body }}
                        </p>
                    </div>
                </div>
            </section>

            <section>
                <h2 class="text-2xl font-bold">
                    {{ t('Relationships we do and do not have') }}
                </h2>
                <div class="mt-4 grid gap-3">
                    <InfoCallout tone="gold" :title="t('Temples')">
                        {{
                            t(
                                'Temple listings are informational only. Listing a temple or linking to its official website does not mean Temple Astro is affiliated with, endorsed by or acting for that temple. We do not sell darshan, seva or donations.',
                            )
                        }}
                    </InfoCallout>
                    <InfoCallout tone="info" :title="t('Providers')">
                        {{
                            t(
                                'Providers are independent. Pooja services shown near a temple are independent provider services, not temple services.',
                            )
                        }}
                    </InfoCallout>
                    <InfoCallout tone="info" :title="t('Payment partner')">
                        {{
                            t(
                                'Payments are processed on our payment partner’s hosted page. We never see or store card numbers, CVV or UPI PINs.',
                            )
                        }}
                    </InfoCallout>
                </div>
            </section>

            <section>
                <h2 class="text-2xl font-bold">{{ t('Where we operate') }}</h2>
                <p class="mt-3 text-muted-foreground">
                    {{
                        t(
                            'Home services are offered only in staffed service zones. Online consultations and reading content are available everywhere.',
                        )
                    }}
                </p>
                <ul class="mt-4 flex flex-wrap gap-2">
                    <li
                        v-for="zone in serviceZones"
                        :key="zone"
                        class="rounded-full border border-success/30 bg-success/10 px-3 py-1 text-sm font-medium text-success"
                    >
                        {{ zone }}
                    </li>
                </ul>
            </section>
        </div>

        <aside class="space-y-4 lg:sticky lg:top-32 lg:self-start">
            <div class="rounded-2xl border border-border bg-card p-5">
                <Building2 class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">{{ t('Operating entity') }}</h2>
                <p class="mt-1.5 text-sm text-muted-foreground">
                    {{
                        t(
                            'Temple Astro (pilot). Registered entity details will be published here before commercial launch.',
                        )
                    }}
                </p>
            </div>
            <div class="rounded-2xl border border-border bg-card p-5">
                <Mail class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">{{ t('Contact') }}</h2>
                <p class="mt-1.5 text-sm text-muted-foreground">
                    <a
                        :href="`mailto:${supportEmail}`"
                        class="font-medium text-foreground underline"
                        >{{ supportEmail }}</a
                    >
                </p>
                <Link
                    :href="lp('/contact')"
                    class="mt-4 inline-flex min-h-10 items-center rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground"
                    >{{ t('Contact us') }}</Link
                >
            </div>
            <div class="rounded-2xl border border-border bg-card p-5">
                <Landmark class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">{{ t('Policies') }}</h2>
                <ul class="mt-2 space-y-1.5 text-sm">
                    <li>
                        <Link
                            :href="lp('/policies/terms')"
                            class="underline-offset-4 hover:underline"
                            >{{ t('Terms of service') }}</Link
                        >
                    </li>
                    <li>
                        <Link
                            :href="lp('/policies/privacy')"
                            class="underline-offset-4 hover:underline"
                            >{{ t('Privacy notice') }}</Link
                        >
                    </li>
                    <li>
                        <Link
                            :href="lp('/policies/cancellation-refunds')"
                            class="underline-offset-4 hover:underline"
                            >{{ t('Cancellation & refunds') }}</Link
                        >
                    </li>
                    <li>
                        <Link
                            :href="lp('/accessibility')"
                            class="underline-offset-4 hover:underline"
                            >{{ t('Accessibility') }}</Link
                        >
                    </li>
                </ul>
            </div>
        </aside>
    </div>
</template>
