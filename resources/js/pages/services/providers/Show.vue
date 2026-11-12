<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    CalendarCheck,
    Clock,
    Languages,
    MapPin,
    ScrollText,
    ShieldCheck,
    Sparkles,
} from '@lucide/vue';
import { computed, onMounted } from 'vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import ShareLink from '@/components/public/ShareLink.vue';
import AvailabilityPreview from '@/components/services/AvailabilityPreview.vue';
import FaqList from '@/components/services/FaqList.vue';
import NextAvailable from '@/components/services/NextAvailable.vue';
import SectionNav from '@/components/services/SectionNav.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import ModeChip from '@/components/site/ModeChip.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import ProviderAvatar from '@/components/site/ProviderAvatar.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import ListingCard from '@/components/services/ListingCard.vue';
import PolicyTiers from '@/components/services/PolicyTiers.vue';
import VerifiedReviews from '@/components/services/VerifiedReviews.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { rememberView } from '@/composables/useRecentlyViewed';
import { useTrans } from '@/composables/useTrans';
import {
    experts as astrologyExperts,
    landing as astrologyLanding,
} from '@/routes/astrology';
import { details as bookingDetails } from '@/routes/booking';
import { index as poojasIndex } from '@/routes/poojas';
import { index as priestsIndex } from '@/routes/priests';
import {
    experts as vastuExperts,
    landing as vastuLanding,
} from '@/routes/vastu';
import type { ServiceDomain } from '@/types/domain';
import type { PublicReviewSummary } from '@/types/engagement';
import type {
    PolicySummary,
    ProviderAvailabilityPreview,
    ProviderDetail,
    ServiceListing,
} from '@/types/services';

const props = defineProps<{
    domain: ServiceDomain;
    provider: ProviderDetail;
    offers: (ServiceListing & {
        price_label: string;
        accepting_requests: boolean;
    })[];
    policy: PolicySummary | null;
    reviews: PublicReviewSummary;
    availability: ProviderAvailabilityPreview;
}>();

const page = usePage();
const { t } = useTrans();
const { date, duration } = useFormat();

const crumbs = computed(() => {
    const home = { label: t('Home'), href: `/${page.props.locale}` };

    if (props.domain === 'pooja') {
        return [
            home,
            { label: t('Poojas'), href: poojasIndex.url() },
            { label: t('Priests'), href: priestsIndex.url() },
            { label: props.provider.name },
        ];
    }

    const root =
        props.domain === 'astrology'
            ? { label: t('Astrology'), href: astrologyLanding.url() }
            : { label: t('Vastu'), href: vastuLanding.url() };
    const list =
        props.domain === 'astrology'
            ? astrologyExperts.url()
            : vastuExperts.url();

    return [
        home,
        root,
        { label: t('Experts'), href: list },
        { label: props.provider.name },
    ];
});

const bookable = computed(() =>
    props.offers.filter((o) => o.accepting_requests),
);
const cta = computed(() =>
    props.domain === 'pooja' ? t('Request booking') : t('Request appointment'),
);
const bookWith = (serviceId: number) =>
    bookingDetails.url(
        { serviceId },
        { query: { provider: props.provider.id } },
    );

const providerNoun = computed(
    () =>
        ({
            pooja: t('priest'),
            astrology: t('astrologer'),
            vastu: t('Vastu expert'),
        })[props.domain],
);

const sections = computed(() => [
    { id: 'about', label: t('About') },
    {
        id: 'offers',
        label:
            props.domain === 'pooja'
                ? t('Poojas & prices')
                : t('Packages & prices'),
    },
    { id: 'availability', label: t('Availability') },
    { id: 'reviews', label: t('Reviews') },
    { id: 'verification', label: t('Verification') },
    { id: 'faq', label: t('FAQ') },
    { id: 'policy', label: t('Policy') },
]);

const faq = computed(() => [
    {
        q: t('Is :name guaranteed if I request them?', {
            name: props.provider.name,
        }),
        a: t(
            'Your choice is sent as a preference. Operations checks their availability and names the confirmed :provider in your exact offer before you pay. If they cannot take it, you can accept another verified :provider or withdraw at no cost.',
            { provider: providerNoun.value },
        ),
    },
    {
        q: t('How do I book a time with them?'),
        a: t(
            'Choose a package below and pick a preferred date and time window. The open times shown here are hints from their calendar — the exact time is confirmed in your offer.',
        ),
    },
    {
        q: t('Which languages can the session be in?'),
        a: props.provider.languages.length
            ? t(
                  'They work in :languages. Choose your language in the booking form.',
                  {
                      languages: props.provider.languages.join(', '),
                  },
              )
            : t(
                  'Choose your language in the booking form; it is confirmed in your offer.',
              ),
    },
    {
        q: t('What did Temple Astro verify?'),
        a:
            props.provider.verification_scope ??
            t(
                'Identity, training references and service areas. Spiritual outcomes are not verified or guaranteed.',
            ),
    },
    {
        q: t('When do I pay?'),
        a: t(
            'Requesting is free. You pay only after you accept one exact, itemised offer. Refunds follow the cancellation policy shown on this page.',
        ),
    },
]);

onMounted(() =>
    rememberView(
        {
            kind: 'provider',
            title: props.provider.name,
            subtitle: [props.provider.type_label, props.provider.city]
                .filter(Boolean)
                .join(' · '),
            url: window.location.pathname,
        },
        page.props.locale as string,
    ),
);
</script>

<template>
    <Head :title="provider.name">
        <meta name="description" :content="provider.headline ?? ''" />
    </Head>

    <PageHeader
        :eyebrow="provider.type_label"
        :title="provider.name"
        :subtitle="provider.headline ?? ''"
        :breadcrumbs="crumbs"
    >
        <template #meta>
            <div class="mt-5 flex flex-wrap items-center gap-3">
                <ProviderAvatar
                    :initials="provider.initials"
                    :accent="provider.accent"
                    :photo-url="provider.photo_url"
                    :verified="provider.verified"
                    size="lg"
                />
                <div class="flex flex-col gap-2">
                    <span
                        v-if="provider.verified"
                        class="inline-flex w-fit items-center gap-1.5 rounded-full bg-success/12 px-2.5 py-1 text-xs font-semibold text-success ring-1 ring-success/30"
                    >
                        <BadgeCheck class="size-3.5" aria-hidden="true" />
                        {{
                            t('Verified :date', {
                                date: date(provider.verified_at),
                            })
                        }}
                    </span>
                    <div class="flex flex-wrap gap-1.5">
                        <ModeChip
                            v-for="mode in provider.delivery_modes"
                            :key="mode"
                            :mode="mode"
                        />
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <SaveButton
                        type="provider"
                        :id="provider.id"
                        :name="provider.name"
                        variant="pill"
                    />
                    <ShareLink
                        :title="provider.name"
                        :text="provider.headline"
                    />
                </div>
            </div>
            <NextAvailable :hint="availability.next" size="md" class="mt-4" />
        </template>
    </PageHeader>

    <div class="container-page pt-8 pb-32 lg:pb-16">
        <div class="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1fr)_360px]">
            <div class="flex min-w-0 flex-col gap-10">
                <SectionNav :sections="sections" />

                <section
                    id="about"
                    class="flex scroll-mt-32 flex-col gap-4 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('About')" />
                    <p
                        v-if="provider.bio"
                        class="leading-relaxed text-foreground/90"
                    >
                        {{ provider.bio }}
                    </p>
                    <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <Languages
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Languages') }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        provider.languages
                                            .map((l) => t(l))
                                            .join(', ')
                                    }}
                                </dd>
                            </div>
                        </div>
                        <div
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <MapPin
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Service area') }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        provider.service_cities.length
                                            ? provider.service_cities.join(', ')
                                            : t('Online from anywhere')
                                    }}
                                </dd>
                            </div>
                        </div>
                        <div
                            v-if="provider.experience_years"
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <Clock
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{
                                        t(
                                            'Experience (self-reported, reference-checked)',
                                        )
                                    }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        t(':years years of practice', {
                                            years: provider.experience_years,
                                        })
                                    }}
                                </dd>
                            </div>
                        </div>
                        <div
                            v-if="provider.traditions.length"
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <Sparkles
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Traditions') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ provider.traditions.join(', ') }}
                                </dd>
                            </div>
                        </div>
                    </dl>
                    <div
                        v-if="provider.specializations.length"
                        class="flex flex-wrap gap-2"
                    >
                        <span
                            v-for="spec in provider.specializations"
                            :key="spec"
                            class="rounded-full bg-primary/10 px-3 py-1 text-sm text-info ring-1 ring-primary/20"
                            >{{ spec }}</span
                        >
                    </div>
                </section>

                <section
                    id="offers"
                    class="flex scroll-mt-32 flex-col gap-4 lg:scroll-mt-44"
                >
                    <SectionHeading
                        :title="
                            domain === 'pooja'
                                ? t('Poojas performed & prices')
                                : t('Packages & prices')
                        "
                        :description="
                            t(
                                'Prices are this provider’s own for the listed scope. Quote-based offers get one exact, itemised price after review.',
                            )
                        "
                    />
                    <div
                        v-if="offers.length"
                        class="grid grid-cols-1 gap-6 sm:grid-cols-2"
                    >
                        <ListingCard
                            v-for="offer in offers"
                            :key="offer.id"
                            :service="offer"
                        />
                    </div>
                    <EmptyState
                        v-else
                        :title="t('No published offers right now')"
                        :description="
                            t('Check back soon or browse other providers.')
                        "
                    />
                </section>

                <section
                    id="availability"
                    class="flex scroll-mt-32 flex-col gap-4 lg:scroll-mt-44"
                >
                    <SectionHeading
                        :title="t('Availability')"
                        :description="
                            t(
                                'Open times in the next two weeks, in India time (IST).',
                            )
                        "
                    />
                    <div
                        class="rounded-2xl border border-border bg-card p-4 sm:p-5"
                    >
                        <AvailabilityPreview :availability="availability" />
                    </div>
                </section>

                <VerifiedReviews :reviews="reviews" />

                <section
                    id="verification"
                    class="flex scroll-mt-32 flex-col gap-4 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('Verification')" />
                    <div
                        class="grid grid-cols-1 gap-4 rounded-2xl border border-success/30 bg-success/5 p-5 sm:grid-cols-2"
                    >
                        <div class="flex items-start gap-3 sm:col-span-2">
                            <ShieldCheck
                                class="mt-0.5 size-5 shrink-0 text-success"
                                aria-hidden="true"
                            />
                            <div>
                                <p class="font-semibold">
                                    {{ t('What we verified') }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ provider.verification_scope }}
                                </p>
                            </div>
                        </div>
                        <div>
                            <p class="text-xs text-muted-foreground">
                                {{ t('Method') }}
                            </p>
                            <p class="text-sm font-medium">
                                {{
                                    provider.verification_method ??
                                    t('Document review')
                                }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-muted-foreground">
                                {{ t('Verified on') }}
                            </p>
                            <p class="text-sm font-medium">
                                {{ date(provider.verified_at) }}
                                <span
                                    v-if="provider.verification_expires_at"
                                    class="text-muted-foreground"
                                    >·
                                    {{
                                        t('review due :date', {
                                            date: date(
                                                provider.verification_expires_at,
                                            ),
                                        })
                                    }}</span
                                >
                            </p>
                        </div>
                    </div>
                    <ul
                        v-if="provider.credentials.length"
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                    >
                        <li
                            v-for="credential in provider.credentials"
                            :key="credential.label"
                            class="rounded-xl border border-border bg-card p-4"
                        >
                            <p
                                class="flex items-center gap-2 text-sm font-semibold"
                            >
                                <BadgeCheck
                                    class="size-4 text-success"
                                    aria-hidden="true"
                                />
                                {{ credential.label }}
                            </p>
                            <p
                                v-if="credential.detail"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                {{ credential.detail }}
                            </p>
                        </li>
                    </ul>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'Ratings come only from completed, verified bookings. Spiritual outcomes are not verified or guaranteed.',
                            )
                        }}
                    </p>
                </section>

                <section
                    id="faq"
                    class="flex scroll-mt-32 flex-col gap-4 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('Frequently asked questions')" />
                    <FaqList :items="faq" />
                </section>

                <InfoCallout
                    v-if="domain === 'astrology'"
                    tone="warning"
                    :title="t('Safety note')"
                >
                    {{
                        t(
                            'Spiritual guidance does not guarantee outcomes and does not replace professional medical, legal or financial advice.',
                        )
                    }}
                </InfoCallout>

                <section
                    id="policy"
                    class="flex scroll-mt-32 flex-col gap-4 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('Cancellation & refunds')" />
                    <div class="rounded-2xl border border-border bg-card p-5">
                        <PolicyTiers :policy="policy" />
                    </div>
                </section>
            </div>

            <aside id="book" class="scroll-mt-20 lg:scroll-mt-32">
                <div
                    class="ring-gradient flex flex-col gap-4 rounded-2xl border border-border bg-card p-6 lg:sticky lg:top-32 lg:max-h-[calc(100vh-9rem)] lg:overflow-y-auto"
                >
                    <p class="flex items-center gap-2 font-semibold">
                        <CalendarCheck
                            class="size-4 text-gold"
                            aria-hidden="true"
                        />
                        {{
                            domain === 'pooja'
                                ? t('Book with :name', { name: provider.name })
                                : t('Request an appointment')
                        }}
                    </p>
                    <NextAvailable :hint="availability.next" />
                    <ul v-if="bookable.length" class="flex flex-col gap-3">
                        <li
                            v-for="offer in bookable"
                            :key="offer.id"
                            class="rounded-xl border border-border p-3"
                        >
                            <p class="text-sm font-medium">{{ offer.title }}</p>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ duration(offer.duration_minutes) }} ·
                                <span
                                    class="font-semibold"
                                    :class="
                                        offer.pricing_type === 'fixed'
                                            ? 'text-foreground'
                                            : 'text-gold'
                                    "
                                    >{{
                                        offer.pricing_type === 'fixed'
                                            ? offer.price_label
                                            : t('Quote after review')
                                    }}</span
                                >
                            </p>
                            <Button as-child size="sm" class="mt-3 h-10 w-full">
                                <Link :href="bookWith(offer.id)"
                                    >{{ cta }}
                                    <ArrowRight
                                        class="size-4"
                                        aria-hidden="true"
                                /></Link>
                            </Button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        {{ t('Not taking new requests right now.') }}
                    </p>
                    <p
                        class="flex items-start gap-2 text-xs text-muted-foreground"
                    >
                        <ScrollText
                            class="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        {{
                            t(
                                'Your preferred provider is requested, not guaranteed. Operations confirms them in your exact offer before payment.',
                            )
                        }}
                    </p>
                </div>
            </aside>
        </div>
    </div>

    <div
        v-if="bookable.length"
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border/70 pb-[env(safe-area-inset-bottom)] glass lg:hidden"
    >
        <div
            class="container-page flex items-center justify-between gap-3 py-3"
        >
            <p class="min-w-0 truncate text-sm font-medium">
                {{ t(':count packages available', { count: bookable.length }) }}
            </p>
            <Button as-child size="lg" class="h-11 shrink-0">
                <a href="#book"
                    >{{ cta }} <ArrowRight class="size-4" aria-hidden="true"
                /></a>
            </Button>
        </div>
    </div>
</template>
