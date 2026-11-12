<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarDays,
    CalendarHeart,
    CalendarPlus,
    History,
    Languages,
    ListChecks,
    MapPinned,
    ScrollText,
    Sparkles,
    Sun,
} from '@lucide/vue';
import ArticleCard from '@/components/cards/ArticleCard.vue';
import ServiceCard from '@/components/cards/ServiceCard.vue';
import RelatedSection from '@/components/ecosystem/RelatedSection.vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import RemindMeButton from '@/components/public/RemindMeButton.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath, serviceUrl } from '@/lib/links';
import {
    calendar as festivalCalendar,
    index as festivalsIndex,
    show as festivalShow,
    year as festivalsYear,
} from '@/routes/festivals';
import type {
    ArticleCard as ArticleCardType,
    ServiceCard as ServiceCardType,
    TempleCard as TempleCardType,
} from '@/types/domain';
import type { FestivalPanchangamLink } from '@/types/ecosystem';
import type { ReminderStatus } from '@/types/engagement';
import type { FestivalOccurrenceDetail, SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    festival: {
        id: number;
        name: string;
        slug: string;
        deity: string | null;
        summary: string | null;
        significance: string | null;
        observances: string[];
        accent: string | null;
        image_url: string | null;
        is_fallback: boolean;
    };
    year: number;
    currentYear: number;
    isHistoricalYear: boolean;
    hasPassed: boolean;
    occurrences: FestivalOccurrenceDetail[];
    otherYears: { year: number; starts_on: string }[];
    relatedArticles: ArticleCardType[];
    relatedServices: ServiceCardType[];
    relatedTemples: TempleCardType[];
    templesSuggested: boolean;
    servicesCurated: boolean;
    panchangamLink: FestivalPanchangamLink | null;
    reminder: ReminderStatus | null;
    hasUpcomingDate: boolean;
}>();

const { t, locale } = useTrans();
const { date, longDate } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const dateRange = (occurrence: FestivalOccurrenceDetail) =>
    occurrence.ends_on && occurrence.ends_on !== occurrence.starts_on
        ? `${longDate(occurrence.starts_on)} – ${longDate(occurrence.ends_on)}`
        : longDate(occurrence.starts_on);

const currentYearEntry =
    props.otherYears.find((entry) => entry.year === props.currentYear) ?? null;
const nextEntry =
    props.otherYears.find((entry) => entry.year > props.year) ?? null;
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="
            festival.deity
                ? t('Festival · :deity', { deity: festival.deity })
                : t('Festival')
        "
        :title="`${festival.name} ${year}`"
        :subtitle="festival.summary ?? ''"
        :image="festival.image_url"
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Festivals'), href: festivalsIndex.url({ locale }) },
            { label: String(year), href: festivalsYear.url({ locale, year }) },
            { label: festival.name },
        ]"
    >
        <template #meta>
            <div class="mt-5 flex flex-wrap gap-2">
                <span
                    v-for="occurrence in occurrences"
                    :key="occurrence.id"
                    class="inline-flex items-center gap-2 rounded-full border border-border bg-card/70 px-3 py-1.5 text-sm"
                >
                    <CalendarDays class="size-4 text-gold" aria-hidden="true" />
                    <span class="font-semibold">{{
                        date(occurrence.starts_on)
                    }}</span>
                    <span class="text-muted-foreground"
                        >· {{ t(occurrence.region) }}</span
                    >
                </span>
                <SaveButton
                    type="festival"
                    :id="festival.id"
                    :name="festival.name"
                    variant="pill"
                />
            </div>
        </template>
    </PageHeader>

    <div
        class="container-page grid grid-cols-1 gap-10 py-10 lg:grid-cols-[minmax(0,1fr)_20rem]"
    >
        <div class="grid gap-10">
            <InfoCallout
                v-if="isHistoricalYear"
                tone="info"
                :title="t('Historical record for :year', { year })"
            >
                <span class="inline-flex gap-1.5"
                    ><History
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{
                        t(
                            'This page keeps the dates reviewed for :year unchanged.',
                            { year },
                        )
                    }}
                    <Link
                        v-if="currentYearEntry"
                        :href="
                            festivalShow.url({
                                locale,
                                year: currentYearEntry.year,
                                slug: festival.slug,
                            })
                        "
                        >{{
                            t('See :name :year', {
                                name: festival.name,
                                year: currentYearEntry.year,
                            })
                        }}</Link
                    >
                    <Link v-else :href="festivalsIndex.url({ locale })">{{
                        t('See :year festivals', { year: currentYear })
                    }}</Link>
                </span>
            </InfoCallout>
            <InfoCallout
                v-else-if="hasPassed && nextEntry"
                tone="gold"
                :title="t('This date has passed')"
            >
                <Link
                    :href="
                        festivalShow.url({
                            locale,
                            year: nextEntry.year,
                            slug: festival.slug,
                        })
                    "
                    >{{
                        t('See the reviewed date for :year', {
                            year: nextEntry.year,
                        })
                    }}</Link
                >
            </InfoCallout>

            <section aria-labelledby="dates-heading">
                <h2
                    id="dates-heading"
                    class="flex items-center gap-2 text-xl font-bold"
                >
                    <CalendarHeart
                        class="size-5 text-gold"
                        aria-hidden="true"
                    />
                    {{ t('Dates in :year', { year }) }}
                </h2>
                <p
                    v-if="occurrences.length > 1"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    {{
                        t(
                            'Traditions differ on this observance. Each legitimate date is listed with its region and convention.',
                        )
                    }}
                </p>
                <ul class="mt-4 grid gap-3">
                    <li
                        v-for="occurrence in occurrences"
                        :key="occurrence.id"
                        class="rounded-2xl border bg-card p-5"
                        :class="
                            occurrence.is_primary
                                ? 'border-primary/40'
                                : 'border-gold/35'
                        "
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusBadge
                                :tone="
                                    occurrence.is_primary ? 'info' : 'action'
                                "
                                :label="
                                    occurrence.is_primary
                                        ? t('Primary date for this region')
                                        : t('Regional variant')
                                "
                            />
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                                ><MapPinned
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ t(occurrence.region) }}</span
                            >
                            <span
                                v-if="occurrence.convention"
                                class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                                >{{ t(occurrence.convention) }}</span
                            >
                        </div>
                        <p class="mt-3 text-lg font-semibold">
                            {{ dateRange(occurrence) }}
                        </p>
                        <p
                            v-if="occurrence.timing_note"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{ occurrence.timing_note }}
                        </p>
                        <div
                            class="mt-4 flex flex-wrap gap-x-4 gap-y-1 border-t border-border pt-3 text-xs text-muted-foreground"
                        >
                            <span class="inline-flex items-center gap-1"
                                ><BadgeCheck
                                    class="size-3.5 text-success"
                                    aria-hidden="true"
                                />
                                {{ t('Reviewer') }}:
                                {{ occurrence.reviewer ?? '—' }}</span
                            >
                            <span v-if="occurrence.reviewed_at"
                                >{{ t('Last reviewed') }}:
                                {{ date(occurrence.reviewed_at) }}</span
                            >
                            <span
                                v-for="(source, index) in occurrence.sources"
                                :key="index"
                                >{{ t('Source') }}: {{ t(source.label) }}</span
                            >
                        </div>
                        <a
                            :href="
                                festivalCalendar.url({
                                    locale,
                                    year,
                                    slug: festival.slug,
                                    occurrence: occurrence.id,
                                })
                            "
                            download
                            class="mt-3 inline-flex min-h-10 items-center gap-2 rounded-xl border border-border px-3 text-sm font-medium hover:bg-muted"
                        >
                            <CalendarPlus
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            {{ t('Add to calendar (.ics)') }}
                            <span class="sr-only"
                                >· {{ t(occurrence.region) }}</span
                            >
                        </a>
                    </li>
                </ul>
            </section>

            <section
                v-if="festival.significance"
                aria-labelledby="significance-heading"
            >
                <h2
                    id="significance-heading"
                    class="flex items-center gap-2 text-xl font-bold"
                >
                    <Sparkles class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Significance') }}
                </h2>
                <InfoCallout
                    v-if="festival.is_fallback && locale !== 'en'"
                    tone="info"
                    class="mt-3"
                    :title="t('Shown in English')"
                >
                    <span class="inline-flex items-center gap-1.5"
                        ><Languages class="size-4" aria-hidden="true" />
                        {{
                            t(
                                'A reviewed Telugu version of this description is not yet available.',
                            )
                        }}</span
                    >
                </InfoCallout>
                <p class="mt-3 text-pretty text-muted-foreground">
                    {{ festival.significance }}
                </p>
            </section>

            <section
                v-if="festival.observances.length"
                aria-labelledby="observances-heading"
            >
                <h2
                    id="observances-heading"
                    class="flex items-center gap-2 text-xl font-bold"
                >
                    <ListChecks class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Customary observances') }}
                </h2>
                <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                    <li
                        v-for="item in festival.observances"
                        :key="item"
                        class="flex items-start gap-2 rounded-xl border border-border bg-card p-3 text-sm"
                    >
                        <span
                            class="mt-1.5 size-1.5 shrink-0 rounded-full bg-gold"
                            aria-hidden="true"
                        />
                        {{ item }}
                    </li>
                </ul>
                <p class="mt-3 text-xs text-muted-foreground">
                    {{
                        t(
                            'Customs vary by family and region. This is editorial guidance, not a required ritual or a booked service.',
                        )
                    }}
                </p>
            </section>

            <section
                v-if="relatedArticles.length"
                aria-labelledby="reading-heading"
            >
                <h2
                    id="reading-heading"
                    class="flex items-center gap-2 text-xl font-bold"
                >
                    <ScrollText class="size-5 text-gold" aria-hidden="true" />
                    {{ t('Related reading') }}
                </h2>
                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <ArticleCard
                        v-for="article in relatedArticles"
                        :key="article.id"
                        :article="article"
                    />
                </div>
            </section>

            <section
                v-if="relatedServices.length"
                aria-labelledby="services-heading"
            >
                <h2 id="services-heading" class="text-xl font-bold">
                    {{ t('Independent service suggestions') }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'Optional services from independent providers. A festival date does not reserve a priest, and no service is required to observe this festival.',
                        )
                    }}
                </p>
                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div
                        v-for="service in relatedServices"
                        :key="service.id"
                        class="grid gap-2"
                    >
                        <span
                            class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                            >{{ t('Independent service suggestion') }}</span
                        >
                        <ServiceCard :service="service" />
                    </div>
                </div>
            </section>

            <RelatedSection
                id="festival-temples"
                kind="temples"
                :items="relatedTemples"
                :suggested="templesSuggested"
                :title="
                    t('Temples to visit for :name', { name: festival.name })
                "
                :description="
                    t(
                        'Informational temple listings. Celebrations and timings vary — confirm with each temple.',
                    )
                "
            />
        </div>

        <aside class="space-y-4 lg:sticky lg:top-32 lg:self-start">
            <div
                v-if="relatedServices.length || panchangamLink"
                class="rounded-2xl border border-gold/30 bg-gold/8 p-5"
            >
                <Sparkles class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">
                    {{
                        t('Observe :name with your family', {
                            name: festival.name,
                        })
                    }}
                </h2>
                <div class="mt-4 grid gap-2">
                    <Link
                        v-if="relatedServices.length"
                        :href="serviceUrl(locale, relatedServices[0])"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground"
                        >{{ t('Book a pooja for this festival') }}</Link
                    >
                    <Link
                        v-if="panchangamLink"
                        :href="panchangamLink.href"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full border border-border bg-card px-4 text-sm font-semibold"
                    >
                        <Sun class="size-4 text-gold" aria-hidden="true" />
                        {{
                            t('Panchangam for :date in :city', {
                                date: date(panchangamLink.date),
                                city: panchangamLink.city,
                            })
                        }}
                    </Link>
                </div>
            </div>
            <RemindMeButton
                kind="festival"
                :festival-slug="festival.slug"
                :subject-name="festival.name"
                :reminder="reminder"
                :disabled="!hasUpcomingDate"
            />
            <div
                v-if="otherYears.length > 1"
                class="rounded-2xl border border-border bg-card p-5"
            >
                <h2 class="font-semibold">{{ t('Other years') }}</h2>
                <ul class="mt-3 grid gap-2">
                    <li v-for="entry in otherYears" :key="entry.year">
                        <Link
                            :href="
                                festivalShow.url({
                                    locale,
                                    year: entry.year,
                                    slug: festival.slug,
                                })
                            "
                            class="flex items-center justify-between rounded-xl px-3 py-2 text-sm transition"
                            :class="
                                entry.year === year
                                    ? 'bg-primary/12 font-semibold'
                                    : 'hover:bg-muted'
                            "
                            :aria-current="
                                entry.year === year ? 'page' : undefined
                            "
                        >
                            <span>{{ entry.year }}</span>
                            <span class="text-muted-foreground">{{
                                date(entry.starts_on)
                            }}</span>
                        </Link>
                    </li>
                </ul>
            </div>
            <InfoCallout tone="info" :title="t('How dates are set')">
                {{
                    t(
                        'Each year’s date is reviewed separately against an approved Panchangam. We never copy last year’s date forward.',
                    )
                }}
            </InfoCallout>
            <InfoCallout tone="gold" :title="t('Spotted an error?')">
                <Link
                    :href="
                        lp(
                            `/contact?topic=content_correction&about=${encodeURIComponent(festival.name + ' ' + year)}`,
                        )
                    "
                    >{{ t('Report a correction') }}</Link
                >
            </InfoCallout>
        </aside>
    </div>
</template>
