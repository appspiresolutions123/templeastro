<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    CalendarClock,
    Clock,
    FileText,
    Languages,
    MapPin,
    ShieldAlert,
    UserCheck,
    Users,
} from '@lucide/vue';
import { computed, onMounted } from 'vue';
import ProviderCard from '@/components/cards/ProviderCard.vue';
import RelatedSection from '@/components/ecosystem/RelatedSection.vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import ShareLink from '@/components/public/ShareLink.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import ModeChip from '@/components/site/ModeChip.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import BookingRail from '@/components/services/BookingRail.vue';
import CheckList from '@/components/services/CheckList.vue';
import FaqList from '@/components/services/FaqList.vue';
import ListingCard from '@/components/services/ListingCard.vue';
import MobileCtaBar from '@/components/services/MobileCtaBar.vue';
import NextAvailable from '@/components/services/NextAvailable.vue';
import PolicyTiers from '@/components/services/PolicyTiers.vue';
import SectionNav from '@/components/services/SectionNav.vue';
import VerifiedReviews from '@/components/services/VerifiedReviews.vue';
import { useFormat } from '@/composables/useFormat';
import { rememberView } from '@/composables/useRecentlyViewed';
import { useTrans } from '@/composables/useTrans';
import { landing as astrologyLanding } from '@/routes/astrology';
import { details as bookingDetails } from '@/routes/booking';
import {
    index as poojasIndex,
    category as poojaCategory,
} from '@/routes/poojas';
import { landing as vastuLanding } from '@/routes/vastu';
import type { CitySummary } from '@/types/domain';
import type { ServiceCrossLinks } from '@/types/ecosystem';
import type { PublicReviewSummary } from '@/types/engagement';
import type {
    AvailabilityHint,
    ProviderOffer,
    SavedDraft,
    ServiceDetail,
    ServiceListing,
} from '@/types/services';

const props = defineProps<{
    service: ServiceDetail;
    providers: ProviderOffer[];
    related: ServiceListing[];
    coverageCity: CitySummary | null;
    reviews: PublicReviewSummary;
    crossLinks: ServiceCrossLinks;
    nextAvailable?: AvailabilityHint | null;
    savedDraft?: SavedDraft | null;
}>();

const page = usePage();
const { t } = useTrans();
const { duration, dateTime } = useFormat();

const domain = computed(() => props.service.domain);
const isPooja = computed(() => domain.value === 'pooja');
const isAstrology = computed(() => domain.value === 'astrology');
const isVastu = computed(() => domain.value === 'vastu');

const bookHref = computed(() =>
    bookingDetails.url({ serviceId: props.service.id }),
);
const bookWith = (providerId: number) =>
    bookingDetails.url(
        { serviceId: props.service.id },
        { query: { provider: providerId } },
    );

/** Booking for someone else: pooja sankalpam names and astrology birth details can be for family. */
const familyHint = computed(() =>
    isPooja.value
        ? t(
              'Booking for parents or family? Add their names and gotra in the next step — saved family profiles fill in when you are signed in.',
          )
        : isAstrology.value
          ? t(
                'Booking for a family member? Choose “someone else” and enter their birth details — saved family profiles fill in when you are signed in.',
            )
          : null,
);

onMounted(() =>
    rememberView(
        {
            kind: 'service',
            title: props.service.title,
            subtitle:
                props.service.pricing_type === 'fixed'
                    ? props.service.price_label
                    : t('Quote after review'),
            url: window.location.pathname,
        },
        page.props.locale as string,
    ),
);

const ctaLabel = computed(() =>
    isPooja.value ? t('Request booking') : t('Request appointment'),
);
const providerNoun = computed(() =>
    isPooja.value
        ? t('priest')
        : isAstrology.value
          ? t('astrologer')
          : t('Vastu expert'),
);

const assignmentNote = computed(() =>
    props.service.assignment_model === 'named'
        ? t('Performed by the named provider shown below.')
        : t(
              'Operations assigns a verified :provider. You may request a preference; it is confirmed in your offer.',
              { provider: providerNoun.value },
          ),
);

const breadcrumbs = computed(() => {
    const root = isPooja.value
        ? { label: t('Poojas'), href: poojasIndex.url() }
        : isAstrology.value
          ? { label: t('Astrology'), href: astrologyLanding.url() }
          : { label: t('Vastu'), href: vastuLanding.url() };
    const crumbs = [{ label: t('Home'), href: `/${page.props.locale}` }, root];

    if (isPooja.value && props.service.category) {
        crumbs.push({
            label: props.service.category.name,
            href: poojaCategory.url({
                categorySlug: props.service.category.slug,
            }),
        });
    }

    return [...crumbs, { label: props.service.title, href: '' }];
});

const sections = computed(() =>
    [
        { id: 'overview', label: t('Overview'), show: true },
        {
            id: 'steps',
            label: isPooja.value ? t('Steps') : t('How it works'),
            show: props.service.steps.length > 0,
        },
        {
            id: 'included',
            label: isPooja.value ? t('Included') : t('Deliverables'),
            show: true,
        },
        {
            id: 'preparation',
            label: t('Preparation'),
            show: props.service.preparation.length > 0,
        },
        {
            id: 'files',
            label: t('Files'),
            show: isVastu.value && props.service.accepts_attachments,
        },
        {
            id: 'providers',
            label: isPooja.value ? t('Priests') : t('Experts'),
            show: true,
        },
        { id: 'reviews', label: t('Reviews'), show: true },
        { id: 'policy', label: t('Policy'), show: true },
        { id: 'faq', label: t('FAQ'), show: true },
    ]
        .filter((s) => s.show)
        .map(({ id, label }) => ({ id, label })),
);

const included = computed(() =>
    isPooja.value
        ? props.service.inclusions
        : props.service.deliverables.length
          ? props.service.deliverables
          : props.service.inclusions,
);

const hasOnSite = computed(() =>
    props.service.delivery_modes.includes('on_site'),
);
const hasHome = computed(() => props.service.delivery_modes.includes('home'));

const faq = computed(() => {
    const refunds = {
        q: t('What if I need to cancel?'),
        a: t(
            'Before you pay, you can withdraw a request at no cost. After payment, refunds follow the cancellation policy version you accepted with your offer, shown in the Policy section. If the provider cancels, you choose an alternative or a refund.',
        ),
    };

    if (isAstrology.value) {
        return [
            {
                q: t('Is this a live chat?'),
                a: t(
                    'No. It is a scheduled appointment with a verified astrologer by video or phone, arranged by our operations team. The price is fixed for the session — there is no per-minute billing.',
                ),
            },
            {
                q: t('I do not know my exact birth time. Can I still book?'),
                a: t(
                    'Yes. Choose "approximate" or "unknown" when you share birth details. The astrologer will explain any limitations before or during the session.',
                ),
            },
            {
                q: t('Will the session be recorded?'),
                a: t(
                    'No. Sessions are not recorded by Temple Astro. Any written summary is shared privately in your account when the package includes it.',
                ),
            },
            {
                q: t('Can astrology guarantee results?'),
                a: t(
                    'No. Spiritual guidance does not guarantee outcomes and does not replace medical, legal or financial advice.',
                ),
            },
            refunds,
        ];
    }

    if (isVastu.value) {
        return [
            {
                q: t('Do I need a floor plan?'),
                a: t(
                    'A clear plan helps the expert prepare. It is optional when the package supports a verbal consultation — you can still submit without one.',
                ),
            },
            {
                q: t('Who can see my files?'),
                a: t(
                    'Only the assigned operations staff and your assigned expert. Files are scanned before anyone can open them, shared through short-lived private links and never published.',
                ),
            },
            ...(hasOnSite.value
                ? [
                      {
                          q: t('Is there a travel fee for site visits?'),
                          a: t(
                              'Any travel fee is included in your exact offer before you accept it. Nothing extra is charged without your approval.',
                          ),
                      },
                  ]
                : []),
            {
                q: t('Is this a structural or engineering certification?'),
                a: t(
                    'No. Vastu consultations are human assessments. They do not certify structures and do not guarantee property, health or financial results.',
                ),
            },
            refunds,
        ];
    }

    return [
        {
            q: t('I do not know my gotra. Can I still book?'),
            a: t(
                'Yes. Choose "Unknown / prefer not to say". The priest will use a general sankalpam, which is a common and accepted practice.',
            ),
        },
        {
            q: t('Who performs the pooja?'),
            a:
                props.service.assignment_model === 'named'
                    ? t(
                          'The named priest on this page, whose identity and training references were verified by Temple Astro.',
                      )
                    : t(
                          'A priest verified by Temple Astro (identity, training references and service area). Operations assigns the priest and names them in your offer before you pay.',
                      ),
        },
        {
            q: t('Does Temple Astro choose the muhurtham?'),
            a: t(
                'No. Temple Astro does not compute auspicious dates. Share the muhurtham chosen by your family; if you need guidance, you can book a muhurtham consultation with a human astrologer.',
            ),
        },
        ...(props.service.delivery_modes.includes('online')
            ? [
                  {
                      q: t('Can family members join online?'),
                      a: t(
                          'Yes. For online poojas we share an approved meeting link after confirmation. Family members can join from anywhere.',
                      ),
                  },
              ]
            : []),
        refunds,
    ];
});
</script>

<template>
    <Head :title="service.title">
        <meta name="description" :content="service.summary ?? ''" />
    </Head>

    <PageHeader
        :eyebrow="service.category?.name ?? ''"
        :title="service.title"
        :subtitle="service.summary ?? ''"
        :breadcrumbs="breadcrumbs"
        :image="service.image_url"
    >
        <template #meta>
            <div class="mt-5 flex flex-wrap items-center gap-2">
                <ModeChip
                    v-for="mode in service.delivery_modes"
                    :key="mode"
                    :mode="mode"
                />
                <span
                    class="inline-flex items-center gap-1 rounded-full bg-secondary px-2 py-0.5 text-[11px] font-medium ring-1 ring-border"
                >
                    <Clock class="size-3" aria-hidden="true" />
                    {{ duration(service.duration_minutes) }}
                </span>
                <span
                    v-if="!service.accepting_requests"
                    class="inline-flex items-center gap-1 rounded-full bg-warning/12 px-2.5 py-0.5 text-[11px] font-semibold text-warning ring-1 ring-warning/30"
                    >{{ t('Paused for new requests') }}</span
                >
                <SaveButton
                    type="service"
                    :id="service.id"
                    :name="service.title"
                    variant="pill"
                />
                <ShareLink :title="service.title" :text="service.summary" />
            </div>
        </template>
    </PageHeader>

    <div class="container-page pt-6 pb-32 lg:pb-16">
        <div class="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1fr)_360px]">
            <div class="flex min-w-0 flex-col gap-12">
                <SectionNav :sections="sections" />

                <div
                    v-if="service.accepting_requests"
                    class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-4 lg:hidden"
                >
                    <div
                        v-if="savedDraft"
                        class="flex flex-col gap-2 rounded-xl border border-gold/40 bg-gold/8 p-3 text-sm"
                        role="status"
                    >
                        <p class="font-semibold">
                            {{ t('You have an unfinished request') }}
                        </p>
                        <p
                            v-if="savedDraft.expires_at"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t('Saved on this device until :time.', {
                                    time: dateTime(savedDraft.expires_at),
                                })
                            }}
                        </p>
                        <Link
                            :href="savedDraft.resume_url"
                            class="font-medium text-gold underline underline-offset-4"
                            >{{ t('Continue where you left off') }}</Link
                        >
                    </div>
                    <NextAvailable
                        v-if="nextAvailable !== undefined"
                        :hint="nextAvailable"
                        size="md"
                    />
                    <p v-if="familyHint" class="text-xs text-muted-foreground">
                        {{ familyHint }}
                    </p>
                </div>

                <InfoCallout
                    v-if="!service.accepting_requests"
                    tone="warning"
                    :title="t('This offer is paused')"
                >
                    {{
                        t(
                            'It is not taking new requests right now. Existing bookings are not affected. Explore similar services below.',
                        )
                    }}
                </InfoCallout>

                <section
                    id="overview"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('Overview')" />
                    <p class="leading-relaxed text-pretty text-foreground/90">
                        {{ service.description }}
                    </p>
                    <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <Clock
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Duration') }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        t('About :duration', {
                                            duration: duration(
                                                service.duration_minutes,
                                            ),
                                        })
                                    }}
                                </dd>
                            </div>
                        </div>
                        <div
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <CalendarClock
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Lead time') }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        t(
                                            ':hours hours before your preferred date',
                                            { hours: service.lead_time_hours },
                                        )
                                    }}
                                </dd>
                            </div>
                        </div>
                        <div
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4"
                        >
                            <Languages
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{
                                        isPooja
                                            ? t('Ritual languages')
                                            : t('Consultation languages')
                                    }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        service.languages
                                            .map((l) => t(l))
                                            .join(', ') ||
                                        t('Confirmed in your offer')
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
                                    {{ t('Where') }}
                                </dt>
                                <dd class="font-medium">
                                    <template v-if="hasHome || hasOnSite">{{
                                        t('Visits in :cities', {
                                            cities:
                                                service.service_cities.join(
                                                    ', ',
                                                ) || t('selected cities'),
                                        })
                                    }}</template>
                                    <template
                                        v-if="
                                            (hasHome || hasOnSite) &&
                                            service.delivery_modes.some(
                                                (m) =>
                                                    m === 'online' ||
                                                    m === 'phone',
                                            )
                                        "
                                    >
                                        ·
                                    </template>
                                    <template
                                        v-if="
                                            service.delivery_modes.some(
                                                (m) =>
                                                    m === 'online' ||
                                                    m === 'phone',
                                            )
                                        "
                                        >{{
                                            t('Online from anywhere')
                                        }}</template
                                    >
                                </dd>
                            </div>
                        </div>
                        <div
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4 sm:col-span-2"
                        >
                            <UserCheck
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Who performs it') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ assignmentNote }}
                                </dd>
                            </div>
                        </div>
                        <div
                            v-if="isPooja && service.tradition"
                            class="flex items-start gap-3 rounded-xl border border-border bg-card p-4 sm:col-span-2"
                        >
                            <Users
                                class="mt-0.5 size-4 text-gold"
                                aria-hidden="true"
                            />
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    {{ t('Tradition') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ service.tradition }}
                                </dd>
                            </div>
                        </div>
                    </dl>
                    <InfoCallout
                        v-if="service.limitations"
                        tone="gold"
                        :title="t('Good to know')"
                        >{{ service.limitations }}</InfoCallout
                    >
                    <InfoCallout
                        v-if="isAstrology"
                        tone="warning"
                        :title="t('Safety note')"
                    >
                        {{
                            t(
                                'Spiritual guidance does not guarantee outcomes and does not replace professional medical, legal or financial advice. Astrologers on Temple Astro may not sell remedies or use fear-based advice. There is no Kundali generation, per-minute billing or session recording.',
                            )
                        }}
                    </InfoCallout>
                    <InfoCallout
                        v-if="isVastu"
                        tone="info"
                        :title="t('Scope of this consultation')"
                    >
                        {{
                            t(
                                'A human assessment by a verified expert. It does not use automated compass analysis, produce a Vastu score or provide structural engineering certification, and it does not guarantee property, health or financial results.',
                            )
                        }}
                    </InfoCallout>
                </section>

                <section
                    v-if="service.steps.length"
                    id="steps"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading
                        :title="isPooja ? t('Ritual steps') : t('How it works')"
                    />
                    <ol
                        class="relative flex flex-col gap-4 border-l border-border pl-6"
                    >
                        <li
                            v-for="(step, index) in service.steps"
                            :key="step"
                            class="relative"
                        >
                            <span
                                class="absolute top-0 -left-[2.4rem] grid size-8 grid-cols-1 place-items-center rounded-full bg-primary text-sm font-semibold text-primary-foreground ring-4 ring-background"
                                aria-hidden="true"
                                >{{ index + 1 }}</span
                            >
                            <p
                                class="rounded-xl border border-border bg-card p-4 text-sm"
                            >
                                <span class="sr-only"
                                    >{{
                                        t('Step :n', { n: index + 1 })
                                    }}: </span
                                >{{ step }}
                            </p>
                        </li>
                    </ol>
                </section>

                <section
                    id="included"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading
                        :title="
                            isPooja
                                ? t('What is included')
                                : t('What you receive')
                        "
                    />
                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <div
                            class="rounded-2xl border border-border bg-card p-5"
                        >
                            <h3 class="mb-4 font-semibold">
                                {{
                                    isPooja ? t('Included') : t('Deliverables')
                                }}
                            </h3>
                            <CheckList :items="included" variant="include" />
                        </div>
                        <div
                            v-if="service.exclusions.length"
                            class="rounded-2xl border border-border bg-card p-5"
                        >
                            <h3 class="mb-4 font-semibold">
                                {{ t('Not included') }}
                            </h3>
                            <CheckList
                                :items="service.exclusions"
                                variant="exclude"
                            />
                        </div>
                    </div>
                    <div
                        v-if="isPooja && service.materials.length"
                        class="rounded-2xl border border-border bg-card p-5"
                    >
                        <h3 class="mb-1 font-semibold">
                            {{ t('Materials (samagri) checklist') }}
                        </h3>
                        <p class="mb-4 text-sm text-muted-foreground">
                            {{
                                t(
                                    'Brought by the priest unless your offer says otherwise.',
                                )
                            }}
                        </p>
                        <CheckList
                            :items="service.materials"
                            variant="neutral"
                        />
                    </div>
                    <InfoCallout
                        v-if="hasOnSite"
                        tone="gold"
                        :title="t('Travel fee')"
                    >
                        {{
                            t(
                                'Site visits may include a travel fee depending on distance. It is itemised in your exact offer before you accept — nothing is added later without your approval.',
                            )
                        }}
                    </InfoCallout>
                </section>

                <section
                    v-if="service.preparation.length"
                    id="preparation"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('How to prepare')" />
                    <div class="rounded-2xl border border-border bg-card p-5">
                        <CheckList
                            :items="service.preparation"
                            variant="neutral"
                        />
                    </div>
                </section>

                <section
                    v-if="isVastu && service.accepts_attachments"
                    id="files"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('Floor plan guidance')" />
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div
                            class="rounded-2xl border border-border bg-card p-5"
                        >
                            <FileText
                                class="mb-3 size-5 text-gold"
                                aria-hidden="true"
                            />
                            <p class="font-semibold">
                                {{ t('PDF, JPG or PNG') }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ t('Up to 10 MB each, up to 5 files.') }}
                            </p>
                        </div>
                        <div
                            class="rounded-2xl border border-border bg-card p-5"
                        >
                            <MapPin
                                class="mb-3 size-5 text-gold"
                                aria-hidden="true"
                            />
                            <p class="font-semibold">
                                {{ t('Mark north and the entrance') }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t(
                                        'An arrow for north and the main door helps the expert prepare.',
                                    )
                                }}
                            </p>
                        </div>
                        <div
                            class="rounded-2xl border border-border bg-card p-5"
                        >
                            <ShieldAlert
                                class="mb-3 size-5 text-gold"
                                aria-hidden="true"
                            />
                            <p class="font-semibold">
                                {{ t('Private and scanned') }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t(
                                        'Remove unrelated personal details. Files are scanned and never published.',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    id="providers"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading
                        :title="
                            isPooja
                                ? t('Priests who perform it')
                                : isAstrology
                                  ? t('Astrologers for this package')
                                  : t('Experts for this package')
                        "
                        :description="assignmentNote"
                    />
                    <div
                        v-if="providers.length"
                        class="grid grid-cols-1 gap-5 md:grid-cols-2"
                    >
                        <div
                            v-for="entry in providers"
                            :key="entry.provider.id"
                            class="flex flex-col gap-2"
                        >
                            <ProviderCard
                                :provider="entry.provider"
                                :price-label="entry.price_label"
                                :next-available="entry.next_available ?? null"
                                with-availability
                                class="flex-1"
                            />
                            <Link
                                v-if="service.accepting_requests"
                                :href="bookWith(entry.provider.id)"
                                class="inline-flex min-h-10 items-center justify-center rounded-xl border border-border px-4 text-sm font-medium transition hover:border-primary/50"
                            >
                                {{
                                    t('Request with :name', {
                                        name: entry.provider.name,
                                    })
                                }}
                            </Link>
                        </div>
                    </div>
                    <EmptyState
                        v-else
                        :title="t('No verified provider is listed yet')"
                        :description="
                            t(
                                'You can still send a request; operations confirms availability before any offer. We never show capacity we do not have.',
                            )
                        "
                    />
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'Verification covers identity, training references and service areas. Spiritual outcomes are not verified or guaranteed.',
                            )
                        }}
                    </p>
                </section>

                <VerifiedReviews :reviews="reviews" />

                <section
                    id="policy"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('Cancellation & refunds')" />
                    <div class="rounded-2xl border border-border bg-card p-5">
                        <PolicyTiers :policy="service.policy" />
                    </div>
                </section>

                <section
                    id="faq"
                    class="flex scroll-mt-32 flex-col gap-5 lg:scroll-mt-44"
                >
                    <SectionHeading :title="t('Frequently asked questions')" />
                    <FaqList :items="faq" />
                </section>

                <RelatedSection
                    id="service-festivals"
                    kind="festivals"
                    :items="crossLinks.festivals"
                    :suggested="crossLinks.suggested.festivals"
                    :title="t('Festivals this suits')"
                    :description="
                        t(
                            'A festival date does not reserve a priest — choose your preferred date when you book.',
                        )
                    "
                />

                <RelatedSection
                    id="service-temples"
                    kind="temples"
                    :items="crossLinks.temples"
                    :suggested="crossLinks.suggested.temples"
                    :title="t('Related temples')"
                    :description="
                        t(
                            'Informational listings only. This service is arranged by independent providers, not by these temples.',
                        )
                    "
                />

                <RelatedSection
                    id="service-articles"
                    kind="articles"
                    :items="crossLinks.articles"
                    :suggested="crossLinks.suggested.articles"
                    :title="t('Understand this ritual')"
                />

                <section v-if="related.length" class="flex flex-col gap-5">
                    <SectionHeading :title="t('Similar services')" />
                    <div
                        class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <ListingCard
                            v-for="item in related"
                            :key="item.id"
                            :service="item"
                        />
                    </div>
                </section>
            </div>

            <div class="hidden lg:block">
                <div class="sticky top-24 lg:top-32">
                    <BookingRail
                        :price-label="service.price_label"
                        :pricing-type="service.pricing_type"
                        :duration-minutes="service.duration_minutes"
                        :lead-time-hours="service.lead_time_hours"
                        :modes="service.delivery_modes"
                        :accepting-requests="service.accepting_requests"
                        :coverage="service.coverage"
                        :href="bookHref"
                        :cta-label="ctaLabel"
                        :assignment-note="
                            service.assignment_model === 'named'
                                ? t('Named provider')
                                : t(
                                      'Verified :provider assigned by operations',
                                      { provider: providerNoun },
                                  )
                        "
                        :next-available="nextAvailable"
                        :saved-draft="savedDraft"
                        :family-hint="familyHint"
                    />
                </div>
            </div>
        </div>
    </div>

    <MobileCtaBar
        :price-label="service.price_label"
        :pricing-type="service.pricing_type"
        :href="bookHref"
        :cta-label="ctaLabel"
        :accepting-requests="service.accepting_requests"
        :resume-href="savedDraft?.resume_url ?? null"
    />
</template>
