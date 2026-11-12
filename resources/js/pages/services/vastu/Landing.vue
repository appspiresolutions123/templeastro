<script setup lang="ts">
import { stock } from '@/lib/imagery';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Building2,
    Check,
    Eye,
    FileUp,
    Home,
    LandPlot,
    MapPin,
    Minus,
    ScanSearch,
    Video,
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
import { details as bookingDetails } from '@/routes/booking';
import {
    experts as vastuExperts,
    landing as vastuLanding,
} from '@/routes/vastu';
import type {
    CitySummary,
    ProviderCard as ProviderCardType,
} from '@/types/domain';
import type { CategoryWithCount, ServiceListing } from '@/types/services';

const props = defineProps<{
    categories: CategoryWithCount[];
    packages: ServiceListing[];
    experts: ProviderCardType[];
    uploadServiceId: number | null;
    onSiteCities: string[];
    coverageCity: CitySummary | null;
}>();

const page = usePage();
const { t } = useTrans();

const icons = [Home, Building2, LandPlot];

const steps = computed(() => [
    {
        title: t('Describe the property'),
        body: t(
            'Property type, broad location, your goal and the main entrance direction.',
        ),
    },
    {
        title: t('Add a floor plan (optional)'),
        body: t('PDF, JPG or PNG. Files are scanned and kept private.'),
    },
    {
        title: t('Accept an exact offer'),
        body: t(
            'Operations confirms the expert, time, scope and any travel fee before payment.',
        ),
    },
    {
        title: t('Consult and receive a summary'),
        body: t(
            'A human assessment with a written summary when your package includes it.',
        ),
    },
]);

const sampleRooms = computed(() => [
    {
        room: t('Main entrance'),
        direction: t('North-east'),
        chips: [
            { kind: 'observation', label: t('Observation') },
            { kind: 'discuss', label: t('Discuss on call') },
        ],
    },
    {
        room: t('Kitchen'),
        direction: t('South-east'),
        chips: [{ kind: 'observation', label: t('Observation') }],
    },
    {
        room: t('Master bedroom'),
        direction: t('South-west'),
        chips: [
            { kind: 'observation', label: t('Observation') },
            { kind: 'suggestion', label: t('Non-structural suggestion') },
        ],
    },
    {
        room: t('Pooja space'),
        direction: t('North-east'),
        chips: [{ kind: 'suggestion', label: t('Non-structural suggestion') }],
    },
    {
        room: t('Living room'),
        direction: t('North'),
        chips: [{ kind: 'observation', label: t('Observation') }],
    },
]);

const chipClass: Record<string, string> = {
    observation: 'bg-primary/12 text-info ring-primary/30',
    suggestion: 'bg-gold/14 text-gold ring-gold/35',
    discuss: 'bg-muted text-muted-foreground ring-border',
};

const comparison = computed(() => [
    {
        label: t('Where'),
        online: t('From anywhere, by video'),
        onsite: props.onSiteCities.length
            ? t('In :cities', { cities: props.onSiteCities.join(', ') })
            : t('Limited cities'),
    },
    {
        label: t('Floor plan'),
        online: t('Recommended (optional for verbal consultations)'),
        onsite: t('Helpful, not required'),
    },
    { label: t('Compass reading on site'), online: false, onsite: true },
    {
        label: t('Written summary'),
        online: t('When the package includes it'),
        onsite: t('When the package includes it'),
    },
    {
        label: t('Price'),
        online: t('Fixed package price'),
        onsite: t('Exact quote incl. travel fee, before payment'),
    },
    { label: t('Full address needed'), online: false, onsite: true },
]);

const tabs = computed(() => [
    { label: t('Overview'), href: vastuLanding.url(), active: true },
    { label: t('Experts'), href: vastuExperts.url(), active: false },
]);
</script>

<template>
    <Head :title="t('Vastu consultations')">
        <meta
            name="description"
            :content="
                t(
                    'Human Vastu consultations for homes, offices and plots — online plan reviews and on-site visits in supported cities.',
                )
            "
        />
    </Head>

    <PageHeader
        :image="stock.livingRoom"
        :eyebrow="t('Vastu consultations')"
        :title="t('Practical Vastu guidance from verified experts')"
        :subtitle="
            t(
                'Share your floor plan for an online review, or request an on-site visit in supported cities. Clear deliverables, no scores, no scare tactics.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: `/${page.props.locale}` },
            { label: t('Vastu') },
        ]"
    >
        <template #actions>
            <Button v-if="uploadServiceId" as-child size="lg" class="h-11">
                <Link :href="bookingDetails.url({ serviceId: uploadServiceId })"
                    ><FileUp class="size-4" aria-hidden="true" />
                    {{ t('Upload your floor plan') }}</Link
                >
            </Button>
            <Button as-child size="lg" variant="outline" class="h-11">
                <a href="#sample"
                    ><Eye class="size-4" aria-hidden="true" />
                    {{ t('See what you receive') }}</a
                >
            </Button>
        </template>
        <template #meta>
            <div class="mt-6">
                <DomainTabs :tabs="tabs" :label="t('Section navigation')" />
            </div>
        </template>
    </PageHeader>

    <div class="container-page flex flex-col gap-16 py-12">
        <section v-if="categories.length" class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Property types')"
                :title="t('Homes, businesses and plots')"
            />
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <a
                    v-for="(category, index) in categories"
                    :key="category.id"
                    href="#packages"
                    class="flex card-hover flex-col gap-2 rounded-2xl border border-border bg-card p-6"
                >
                    <component
                        :is="icons[index % icons.length]"
                        class="size-6 text-gold"
                        aria-hidden="true"
                    />
                    <p class="text-lg font-semibold">{{ category.name }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ category.description }}
                    </p>
                    <p class="text-xs font-medium text-info">
                        {{
                            t(':count packages', {
                                count: category.services_count,
                            })
                        }}
                    </p>
                </a>
            </div>
        </section>

        <section class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('How it works')"
                :title="t('From plan to practical summary')"
            />
            <ol class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="(step, index) in steps"
                    :key="step.title"
                    class="flex flex-col gap-2 rounded-2xl border border-border bg-card p-5"
                >
                    <span
                        class="grid size-9 grid-cols-1 place-items-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                        >{{ index + 1 }}</span
                    >
                    <p class="font-semibold">{{ step.title }}</p>
                    <p class="text-sm text-muted-foreground">{{ step.body }}</p>
                </li>
            </ol>
        </section>

        <section id="sample" class="flex scroll-mt-24 flex-col gap-6">
            <SectionHeading
                :eyebrow="t('See what you receive')"
                :title="t('Sample written-summary layout')"
                :description="
                    t(
                        'This is a sample layout to show the format. It is not a real assessment and contains no advice.',
                    )
                "
            />
            <div
                class="relative overflow-hidden rounded-3xl border border-border bg-card"
            >
                <div
                    class="pointer-events-none absolute inset-0 bg-grid opacity-40"
                    aria-hidden="true"
                />
                <div class="relative flex flex-col gap-5 p-5 sm:p-8">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div>
                            <p
                                class="text-xs font-semibold tracking-[0.2em] text-gold uppercase"
                            >
                                {{ t('Sample') }}
                            </p>
                            <p class="text-lg font-semibold">
                                {{
                                    t(
                                        '2BHK apartment · main entrance facing east',
                                    )
                                }}
                            </p>
                        </div>
                        <span
                            class="rounded-full border border-warning/40 bg-warning/10 px-3 py-1 text-xs font-semibold text-warning"
                            >{{
                                t('Sample layout — not a real assessment')
                            }}</span
                        >
                    </div>
                    <ul class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <li
                            v-for="room in sampleRooms"
                            :key="room.room"
                            class="flex flex-col gap-2 rounded-xl border border-border bg-background/60 p-4"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <p class="font-medium">{{ room.room }}</p>
                                <span
                                    class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                    ><MapPin
                                        class="size-3"
                                        aria-hidden="true"
                                    />{{ room.direction }}</span
                                >
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="chip in room.chips"
                                    :key="chip.label"
                                    class="rounded-full px-2.5 py-0.5 text-[11px] font-medium ring-1"
                                    :class="chipClass[chip.kind]"
                                    >{{ chip.label }}</span
                                >
                            </div>
                            <div
                                class="h-2 w-3/4 rounded bg-muted"
                                aria-hidden="true"
                            />
                            <div
                                class="h-2 w-1/2 rounded bg-muted"
                                aria-hidden="true"
                            />
                        </li>
                    </ul>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'Real summaries are written by your expert, shared privately in your account and never include a Vastu score or guaranteed results.',
                            )
                        }}
                    </p>
                </div>
            </div>
        </section>

        <section class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Compare')"
                :title="t('Online review or on-site visit?')"
            />
            <div
                class="overflow-x-auto rounded-2xl border border-border bg-card"
            >
                <table class="w-full min-w-[34rem] text-sm">
                    <caption class="sr-only">
                        {{
                            t('Online review compared with on-site visit')
                        }}
                    </caption>
                    <thead>
                        <tr class="border-b border-border text-left">
                            <th
                                scope="col"
                                class="p-4 font-medium text-muted-foreground"
                            >
                                {{ t('Feature') }}
                            </th>
                            <th scope="col" class="p-4">
                                <span class="inline-flex items-center gap-1.5"
                                    ><Video
                                        class="size-4 text-gold"
                                        aria-hidden="true"
                                    />{{ t('Online review') }}</span
                                >
                            </th>
                            <th scope="col" class="p-4">
                                <span class="inline-flex items-center gap-1.5"
                                    ><ScanSearch
                                        class="size-4 text-gold"
                                        aria-hidden="true"
                                    />{{ t('On-site visit') }}</span
                                >
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/70">
                        <tr v-for="row in comparison" :key="row.label">
                            <th scope="row" class="p-4 text-left font-medium">
                                {{ row.label }}
                            </th>
                            <td
                                v-for="value in [row.online, row.onsite]"
                                :key="String(value)"
                                class="p-4 text-muted-foreground"
                            >
                                <template v-if="typeof value === 'boolean'">
                                    <span
                                        v-if="value"
                                        class="inline-flex items-center gap-1 text-success"
                                        ><Check
                                            class="size-4"
                                            aria-hidden="true"
                                        />{{ t('Yes') }}</span
                                    >
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1"
                                        ><Minus
                                            class="size-4"
                                            aria-hidden="true"
                                        />{{ t('No') }}</span
                                    >
                                </template>
                                <template v-else>{{ value }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <InfoCallout tone="info" :title="t('Coverage')">
                {{
                    onSiteCities.length
                        ? t(
                              'On-site visits are available in :cities. Online reviews work from anywhere.',
                              { cities: onSiteCities.join(', ') },
                          )
                        : t('Online reviews work from anywhere.')
                }}
                <template
                    v-if="
                        coverageCity &&
                        !onSiteCities.includes(coverageCity.name)
                    "
                >
                    {{
                        t('On-site visits are not offered in :city yet.', {
                            city: coverageCity.name,
                        })
                    }}</template
                >
            </InfoCallout>
        </section>

        <section id="packages" class="flex scroll-mt-24 flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Packages')"
                :title="t('Vastu packages')"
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
                :title="t('No Vastu packages are open right now')"
                :description="t('Please check back soon.')"
            />
        </section>

        <section v-if="experts.length" class="flex flex-col gap-6">
            <SectionHeading
                :eyebrow="t('Verified experts')"
                :title="t('Meet our Vastu experts')"
            >
                <Button as-child variant="outline"
                    ><Link :href="vastuExperts.url()"
                        >{{ t('All experts') }}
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

        <InfoCallout tone="gold" :title="t('Limits of a Vastu consultation')">
            {{
                t(
                    'Consultations are human assessments. Temple Astro does not infer compass orientation, compute a Vastu score, provide structural engineering certification or guarantee property, health or financial results.',
                )
            }}
        </InfoCallout>
    </div>
</template>
