<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Accessibility,
    AlertTriangle,
    BadgeInfo,
    BookText,
    Clock3,
    FilePenLine,
    Footprints,
    Landmark,
    Map,
    MapPin,
    Phone,
    ScrollText,
} from '@lucide/vue';
import { computed, onMounted } from 'vue';
import ServiceCard from '@/components/cards/ServiceCard.vue';
import TempleCard from '@/components/cards/TempleCard.vue';
import TemplePilgrimages from '@/components/pilgrimage/TemplePilgrimages.vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import TempleRelated from '@/components/ecosystem/TempleRelated.vue';
import ExternalLink from '@/components/public/ExternalLink.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { rememberView } from '@/composables/useRecentlyViewed';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    correction as correctionRoute,
    index as templesIndex,
    location as templesLocation,
} from '@/routes/temples';
import type {
    ServiceCard as ServiceCardType,
    TempleCard as TempleCardType,
} from '@/types/domain';
import type { TempleCrossLinks } from '@/types/ecosystem';
import type { PackageCard } from '@/types/pilgrimage';
import type { SeoMeta, TempleDetail } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    temple: TempleDetail;
    nearbyTemples: TempleCardType[];
    independentServices: ServiceCardType[];
    related: TempleCrossLinks;
    pilgrimagePackages?: PackageCard[];
}>();

const { t, locale } = useTrans();

onMounted(() =>
    rememberView(
        {
            kind: 'temple',
            title: props.temple.name,
            subtitle: [props.temple.deity, props.temple.city?.name]
                .filter(Boolean)
                .join(' · '),
            url: window.location.pathname,
        },
        locale.value,
    ),
);
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const correctionHref = computed(() =>
    correctionRoute.url({ locale: locale.value, slug: props.temple.slug }),
);
const sections = computed(() => [
    { id: 'overview', label: t('Overview') },
    { id: 'visit', label: t('Visit information') },
    { id: 'etiquette', label: t('Etiquette') },
    { id: 'links', label: t('Contact & links') },
    { id: 'sources', label: t('Sources') },
]);

const unknown = t('Unknown — please confirm with the temple');

const breadcrumbs = computed(() => [
    { label: t('Home'), href: lp() },
    { label: t('Temples'), href: templesIndex.url({ locale: locale.value }) },
    ...(props.temple.city
        ? [
              {
                  label: props.temple.city.name,
                  href: templesLocation.url({
                      locale: locale.value,
                      state: props.temple.city.state_slug,
                      city: props.temple.city.slug,
                  }),
              },
          ]
        : []),
    { label: props.temple.name },
]);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="temple.category ?? t('Temple')"
        :title="temple.name"
        :breadcrumbs="breadcrumbs"
        :image="temple.image_url"
    >
        <template #meta>
            <p
                v-if="temple.local_name"
                class="mt-2 text-lg text-muted-foreground"
                lang="te"
            >
                {{ temple.local_name }}
            </p>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <StatusBadge
                    tone="info"
                    :label="t('Informational listing only')"
                />
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                    ><Landmark class="size-3.5 text-gold" aria-hidden="true" />
                    {{ temple.deity }}</span
                >
                <span
                    v-if="temple.tradition"
                    class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                    >{{ t(temple.tradition) }}</span
                >
                <span
                    v-if="temple.city"
                    class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                    ><MapPin class="size-3.5" aria-hidden="true" />
                    {{ temple.city.name }}, {{ temple.city.state }}</span
                >
                <SaveButton
                    type="temple"
                    :id="temple.id"
                    :name="temple.name"
                    variant="pill"
                />
            </div>
        </template>
    </PageHeader>

    <nav
        class="sticky top-16 z-30 border-b border-border/60 glass lg:top-28"
        :aria-label="t('On this page')"
    >
        <ul
            class="container-page scrollbar-none flex gap-1 overflow-x-auto py-2"
        >
            <li v-for="section in sections" :key="section.id" class="shrink-0">
                <a
                    :href="`#${section.id}`"
                    class="inline-flex min-h-9 items-center rounded-full px-3 text-sm font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    >{{ section.label }}</a
                >
            </li>
        </ul>
    </nav>

    <div
        class="container-page grid grid-cols-1 gap-10 py-10 pb-28 lg:grid-cols-[minmax(0,1fr)_20rem] lg:pb-10"
    >
        <div class="grid min-w-0 grid-cols-1 gap-10">
            <InfoCallout
                v-if="temple.is_stale"
                tone="warning"
                :title="t('Visit information may be out of date')"
            >
                <span class="inline-flex gap-1.5"
                    ><AlertTriangle
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{
                        temple.last_checked_at
                            ? t(
                                  'Last checked on :date — more than 90 days ago. Please confirm timings and rules with the temple before visiting.',
                                  { date: date(temple.last_checked_at) },
                              )
                            : t(
                                  'This listing has not been checked yet. Please confirm details with the temple.',
                              )
                    }}
                </span>
            </InfoCallout>

            <InfoCallout
                tone="info"
                class="lg:hidden"
                :title="t('Informational listing only')"
            >
                {{
                    t(
                        'Temple Astro has no relationship with this temple. We do not offer official darshan, seva, donations or accommodation.',
                    )
                }}
            </InfoCallout>

            <section id="overview" class="scroll-mt-36 lg:scroll-mt-48">
                <h2 class="flex items-center gap-2 text-xl font-bold">
                    <BookText class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Overview') }}
                </h2>
                <p class="mt-3 text-pretty text-muted-foreground">
                    {{ temple.introduction ?? unknown }}
                </p>
                <p
                    v-if="temple.aliases.length"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    <span class="font-medium text-foreground"
                        >{{ t('Also known as') }}:</span
                    >
                    {{ temple.aliases.join(', ') }}
                </p>
                <InfoCallout
                    v-if="temple.is_fallback && locale !== 'en'"
                    tone="info"
                    class="mt-4"
                    :title="t('Shown in English')"
                    >{{
                        t(
                            'A reviewed Telugu version of this description is not yet available.',
                        )
                    }}</InfoCallout
                >
            </section>

            <section id="visit" class="scroll-mt-36 lg:scroll-mt-48">
                <h2 class="flex items-center gap-2 text-xl font-bold">
                    <Clock3 class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Visit information') }}
                </h2>
                <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div class="rounded-2xl border border-border bg-card p-4">
                        <dt
                            class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ t('Address') }}
                        </dt>
                        <dd class="mt-1">{{ temple.address ?? unknown }}</dd>
                    </div>
                    <div class="rounded-2xl border border-border bg-card p-4">
                        <dt
                            class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ t('Opening times') }}
                        </dt>
                        <dd
                            class="mt-1"
                            :class="
                                temple.opening_notes
                                    ? ''
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ temple.opening_notes ?? unknown }}
                        </dd>
                    </div>
                    <div
                        class="rounded-2xl border border-border bg-card p-4 sm:col-span-2"
                    >
                        <dt
                            class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            <Accessibility
                                class="size-3.5"
                                aria-hidden="true"
                            />
                            {{ t('Accessibility') }}
                        </dt>
                        <dd
                            class="mt-1"
                            :class="
                                temple.accessibility_info
                                    ? ''
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ temple.accessibility_info ?? unknown }}
                        </dd>
                    </div>
                </dl>
                <p class="mt-3 text-sm text-muted-foreground">
                    {{ t('Last checked') }}:
                    <span class="font-medium text-foreground">{{
                        temple.last_checked_at
                            ? date(temple.last_checked_at)
                            : t('Not yet checked')
                    }}</span>
                    ·
                    {{
                        t(
                            'Fees and special entry: Unknown — confirm with the temple.',
                        )
                    }}
                </p>
            </section>

            <section id="etiquette" class="scroll-mt-36 lg:scroll-mt-48">
                <h2 class="flex items-center gap-2 text-xl font-bold">
                    <Footprints class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Visitor etiquette') }}
                </h2>
                <p class="mt-3 text-muted-foreground">
                    {{ temple.etiquette ?? unknown }}
                </p>
            </section>

            <section id="links" class="scroll-mt-36 lg:scroll-mt-48">
                <h2 class="flex items-center gap-2 text-xl font-bold">
                    <Map class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Contact & links') }}
                </h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <ExternalLink
                        :href="temple.map_url"
                        :label="t('Open in Google Maps')"
                        :description="
                            temple.has_coordinates
                                ? t('Uses the listed coordinates')
                                : t('Searches by name and city')
                        "
                    />
                    <ExternalLink
                        v-if="temple.official_url"
                        :href="temple.official_url"
                        :label="t('Official temple website')"
                        :description="
                            temple.official_url_verified
                                ? t('Verified by our editors')
                                : t('Not yet verified by our editors')
                        "
                    />
                    <div
                        v-if="temple.contact_phone"
                        class="flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 text-sm"
                    >
                        <Phone class="size-4 text-gold" aria-hidden="true" />
                        <a
                            :href="`tel:${temple.contact_phone}`"
                            class="font-medium underline"
                            >{{ temple.contact_phone }}</a
                        >
                    </div>
                    <p
                        v-else
                        class="flex min-h-11 items-center gap-2 rounded-xl border border-dashed border-border px-4 text-sm text-muted-foreground"
                    >
                        <Phone class="size-4" aria-hidden="true" />
                        {{ t('Public phone number: Unknown') }}
                    </p>
                </div>
                <p class="mt-3 text-xs text-muted-foreground">
                    {{
                        t(
                            'External links are provided for convenience and are not Temple Astro integrations.',
                        )
                    }}
                </p>
            </section>

            <section id="sources" class="scroll-mt-36 lg:scroll-mt-48">
                <h2 class="flex items-center gap-2 text-xl font-bold">
                    <ScrollText class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Sources') }}
                </h2>
                <ul class="mt-4 grid gap-2">
                    <li
                        v-for="(source, index) in temple.sources"
                        :key="index"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-card px-4 py-3 text-sm"
                    >
                        <span>
                            <a
                                v-if="source.url"
                                :href="source.url"
                                target="_blank"
                                rel="noopener noreferrer nofollow"
                                class="font-medium underline"
                                >{{ t(source.label) }}</a
                            >
                            <span v-else class="font-medium">{{
                                t(source.label)
                            }}</span>
                            <span
                                v-if="source.kind"
                                class="ml-2 rounded-full bg-muted px-2 py-0.5 text-[11px] text-muted-foreground"
                                >{{ t(source.kind) }}</span
                            >
                        </span>
                        <span
                            v-if="source.checked_at"
                            class="text-xs text-muted-foreground"
                            >{{
                                t('Checked :date', {
                                    date: date(source.checked_at),
                                })
                            }}</span
                        >
                    </li>
                </ul>
                <p
                    v-if="temple.reviewer"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    {{ t('Reviewer') }}: {{ temple.reviewer }}
                </p>
            </section>

            <section
                v-if="independentServices.length"
                aria-labelledby="independent-heading"
            >
                <h2 id="independent-heading" class="text-xl font-bold">
                    {{
                        t('Independent pooja services in :city', {
                            city: temple.city?.name ?? '',
                        })
                    }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{
                        t(
                            'These are independent provider services arranged by Temple Astro. They are not offered by, or affiliated with, this temple.',
                        )
                    }}
                </p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div
                        v-for="service in independentServices"
                        :key="service.id"
                        class="grid gap-2"
                    >
                        <span
                            class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                            >{{ t('Independent provider service') }}</span
                        >
                        <ServiceCard :service="service" />
                    </div>
                </div>
            </section>

            <TempleRelated
                class="min-w-0 grid-cols-1 max-sm:[&_section>.grid]:grid-cols-[minmax(0,1fr)]"
                :related="related"
                :temple-name="temple.name"
                :deity="temple.deity"
                :city-name="temple.city?.name ?? null"
            />

            <TemplePilgrimages
                :packages="pilgrimagePackages ?? []"
                :temple-name="temple.name"
                :temple-slug="temple.slug"
            />

            <section
                v-if="nearbyTemples.length"
                aria-labelledby="nearby-heading"
            >
                <h2 id="nearby-heading" class="text-xl font-bold">
                    {{
                        t('More temples in :city', {
                            city: temple.city?.name ?? '',
                        })
                    }}
                </h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <TempleCard
                        v-for="item in nearbyTemples"
                        :key="item.id"
                        :temple="item"
                    />
                </div>
            </section>
        </div>

        <aside
            class="hidden space-y-4 lg:sticky lg:top-48 lg:block lg:self-start"
        >
            <div class="rounded-2xl border border-info/35 bg-info/8 p-5">
                <BadgeInfo class="size-6 text-info" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">
                    {{ t('Informational listing only') }}
                </h2>
                <p class="mt-1.5 text-sm text-muted-foreground">
                    {{
                        t(
                            'Temple Astro has no relationship with this temple. We do not offer official darshan, seva, donations or accommodation.',
                        )
                    }}
                </p>
            </div>
            <div class="rounded-2xl border border-border bg-card p-5">
                <FilePenLine class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">
                    {{ t('Spotted something wrong?') }}
                </h2>
                <p class="mt-1.5 text-sm text-muted-foreground">
                    {{
                        t(
                            'Editors review every suggestion against a source before anything changes.',
                        )
                    }}
                </p>
                <Link
                    :href="correctionHref"
                    class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground"
                    >{{ t('Suggest a correction') }}</Link
                >
            </div>
        </aside>
    </div>

    <!-- Mobile sticky actions -->
    <div
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border p-3 glass lg:hidden"
    >
        <div class="container-page flex gap-2 px-0">
            <a
                :href="temple.map_url"
                target="_blank"
                rel="noopener noreferrer nofollow"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-full border border-border bg-card text-sm font-semibold"
            >
                <Map class="size-4" aria-hidden="true" /> {{ t('Map') }}
                <span class="sr-only"
                    >({{ t('opens an external website in a new tab') }})</span
                >
            </a>
            <Link
                :href="correctionHref"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-full bg-primary text-sm font-semibold text-primary-foreground"
            >
                <FilePenLine class="size-4" aria-hidden="true" />
                {{ t('Suggest a correction') }}
            </Link>
        </div>
    </div>
</template>
