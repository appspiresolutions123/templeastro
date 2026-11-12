<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Ban,
    CalendarCheck,
    ClipboardList,
    Compass,
    MessageSquareOff,
    Mic,
    Orbit,
    PhoneCall,
    Timer,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import ProviderCard from '@/components/cards/ProviderCard.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import DomainTabs from '@/components/services/DomainTabs.vue';
import ListingCard from '@/components/services/ListingCard.vue';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';
import {
    experts as astrologyExperts,
    landing as astrologyLanding,
} from '@/routes/astrology';
import type { ProviderCard as ProviderCardType } from '@/types/domain';
import type { CategoryWithCount, ServiceListing } from '@/types/services';

const props = defineProps<{
    categories: CategoryWithCount[];
    packages: ServiceListing[];
    experts: ProviderCardType[];
}>();

const page = usePage();
const { t } = useTrans();

const steps = computed(() => [
    {
        icon: ClipboardList,
        title: t('Choose a package'),
        body: t('Each package has a fixed session length and price.'),
    },
    {
        icon: Orbit,
        title: t('Share your questions'),
        body: t(
            'Add up to three questions and only the birth details needed. Unknown birth time is fine.',
        ),
    },
    {
        icon: CalendarCheck,
        title: t('Get an exact appointment'),
        body: t(
            'Operations confirms the astrologer and time. You accept the offer and pay securely.',
        ),
    },
    {
        icon: PhoneCall,
        title: t('Join the scheduled call'),
        body: t('Meeting details appear in your account after confirmation.'),
    },
]);

const exclusions = computed(() => [
    {
        icon: Ban,
        title: t('No Kundali generation'),
        body: t(
            'No automated charts, predictions or matching scores. A person reads your chart.',
        ),
    },
    {
        icon: Wallet,
        title: t('No per-minute billing'),
        body: t('One fixed price per session. No wallets or recharges.'),
    },
    {
        icon: Mic,
        title: t('No recordings'),
        body: t('Sessions are not recorded by Temple Astro.'),
    },
    {
        icon: MessageSquareOff,
        title: t('No always-on chat'),
        body: t('Appointments are scheduled human sessions, not instant chat.'),
    },
]);

const byCategory = (slug: string) =>
    props.packages.filter((p) => p.category?.slug === slug).length;

const tabs = computed(() => [
    { label: t('Overview'), href: astrologyLanding.url(), active: true },
    { label: t('Experts'), href: astrologyExperts.url(), active: false },
]);
</script>

<template>
    <Head :title="t('Astrology appointments')">
        <meta
            name="description"
            :content="
                t(
                    'Scheduled astrology consultations with verified astrologers at fixed session prices — no chat queues, no per-minute billing.',
                )
            "
        />
    </Head>

    <PageHeader
        :image="stock.nightSky"
        :eyebrow="t('Astrology appointments')"
        :title="t('Thoughtful astrology sessions, scheduled with care')"
        :subtitle="
            t(
                'Talk to a verified astrologer by video or phone at a time that suits you. Fixed session prices, clear scope and no pressure.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: `/${page.props.locale}` },
            { label: t('Astrology') },
        ]"
    >
        <template #actions>
            <Button as-child size="lg" class="h-11"
                ><a href="#packages">{{ t('See packages') }}</a></Button
            >
            <Button as-child size="lg" variant="outline" class="h-11"
                ><Link :href="astrologyExperts.url()">{{
                    t('Meet the astrologers')
                }}</Link></Button
            >
        </template>
        <template #meta>
            <div class="mt-6">
                <DomainTabs :tabs="tabs" :label="t('Section navigation')" />
            </div>
        </template>
    </PageHeader>

    <div class="container-page flex flex-col gap-16 py-12">
        <section class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('How it works')"
                :title="t('An appointment, not a chat')"
                :description="
                    t(
                        'Every session is a scheduled human consultation arranged by our operations team.',
                    )
                "
            />
            <ol class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="(step, index) in steps"
                    :key="step.title"
                    class="relative flex flex-col gap-3 overflow-hidden rounded-2xl border border-border bg-card p-5"
                >
                    <span
                        class="absolute -top-3 -right-1 text-7xl font-black text-foreground/5"
                        aria-hidden="true"
                        >{{ index + 1 }}</span
                    >
                    <span
                        class="grid size-11 grid-cols-1 place-items-center rounded-xl bg-primary/12 ring-1 ring-primary/25"
                    >
                        <component
                            :is="step.icon"
                            class="size-5 text-gold"
                            aria-hidden="true"
                        />
                    </span>
                    <p class="font-semibold">{{ step.title }}</p>
                    <p class="text-sm text-muted-foreground">{{ step.body }}</p>
                </li>
            </ol>
        </section>

        <section v-if="categories.length" class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Categories')"
                :title="t('What you can ask about')"
            />
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <a
                    v-for="(category, index) in categories"
                    :key="category.id"
                    href="#packages"
                    class="group relative flex card-hover flex-col gap-2 overflow-hidden rounded-2xl border border-border bg-card p-6"
                    :class="
                        index === 0
                            ? 'md:row-span-2 md:justify-end md:bg-gradient-to-br md:from-primary/15 md:to-card'
                            : ''
                    "
                >
                    <Compass class="size-6 text-gold" aria-hidden="true" />
                    <p class="text-lg font-semibold">{{ category.name }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ category.description }}
                    </p>
                    <p class="text-xs font-medium text-info">
                        {{
                            t(':count packages', {
                                count: byCategory(category.slug),
                            })
                        }}
                    </p>
                </a>
            </div>
        </section>

        <section id="packages" class="flex scroll-mt-24 flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Packages')"
                :title="t('Fixed-price sessions')"
                :description="
                    t(
                        'Prices are per session and include the listed deliverables.',
                    )
                "
            />
            <div
                v-if="packages.length"
                class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3"
            >
                <ListingCard
                    v-for="pkg in packages"
                    :key="pkg.id"
                    :service="pkg"
                />
            </div>
            <EmptyState
                v-else
                :title="t('No astrology packages are open right now')"
                :description="
                    t(
                        'We are onboarding verified astrologers. Please check back soon.',
                    )
                "
            />
        </section>

        <section v-if="experts.length" class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Verified astrologers')"
                :title="t('Meet some of our astrologers')"
            >
                <Button as-child variant="outline"
                    ><Link :href="astrologyExperts.url()"
                        >{{ t('All astrologers') }}
                        <ArrowRight class="size-4" /></Link
                ></Button>
            </SectionHeading>
            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                <ProviderCard
                    v-for="expert in experts"
                    :key="expert.id"
                    :provider="expert"
                />
            </div>
        </section>

        <section class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Clear boundaries')"
                :title="t('What Temple Astro does not do')"
            />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="item in exclusions"
                    :key="item.title"
                    class="flex flex-col gap-2 rounded-2xl border border-border bg-card p-5"
                >
                    <component
                        :is="item.icon"
                        class="size-5 text-vermilion"
                        aria-hidden="true"
                    />
                    <p class="font-semibold">{{ item.title }}</p>
                    <p class="text-sm text-muted-foreground">{{ item.body }}</p>
                </div>
            </div>
            <InfoCallout tone="warning" :title="t('Safety note')">
                {{
                    t(
                        'Spiritual guidance does not guarantee outcomes and does not replace professional medical, legal or financial advice. If you are in crisis, please contact local emergency services.',
                    )
                }}
            </InfoCallout>
            <p class="flex items-center gap-2 text-xs text-muted-foreground">
                <Timer class="size-3.5" aria-hidden="true" />
                {{
                    t(
                        'All appointment times are shown in India Standard Time (IST).',
                    )
                }}
            </p>
        </section>
    </div>
</template>
