<script setup lang="ts">
import {
    Accessibility,
    BadgeCheck,
    BedDouble,
    BusFront,
    CalendarDays,
    CircleCheck,
    CircleX,
    Clock3,
    Languages,
    MapPin,
    ScrollText,
    Users,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import TempleCard from '@/components/cards/TempleCard.vue';
import DarshanNotice from '@/components/pilgrimage/DarshanNotice.vue';
import ItineraryTimeline from '@/components/pilgrimage/ItineraryTimeline.vue';
import PackageCard from '@/components/pilgrimage/PackageCard.vue';
import TripRequestForm from '@/components/pilgrimage/TripRequestForm.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { rememberView } from '@/composables/useRecentlyViewed';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { pilgrimageImage } from '@/lib/pilgrimage';
import { index as pilgrimagesIndex } from '@/routes/pilgrimages';
import type { TempleCard as TempleCardType } from '@/types/domain';
import type {
    DepartureSummary,
    OperatorCard,
    PackageCard as PackageCardType,
    PackageDetail,
    PilgrimageOption,
    PoojaOption,
} from '@/types/pilgrimage';
import type { SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    package: PackageDetail;
    temples: TempleCardType[];
    departures: DepartureSummary[];
    operator: OperatorCard | null;
    poojaOptions: PoojaOption[];
    needs: PilgrimageOption[];
    related: PackageCardType[];
    requester: { name: string; phone: string | null } | null;
    submissionKey: string;
}>();

const { t, locale } = useTrans();

onMounted(() =>
    rememberView(
        {
            kind: 'pilgrimage',
            title: props.package.title,
            subtitle: props.package.duration_label,
            url: window.location.pathname,
        },
        locale.value,
    ),
);
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);
const pkg = computed(() => props.package);
const selected = ref<number | null>(
    props.departures.find((d) => d.is_open)?.id ?? null,
);

const facts = computed(() =>
    [
        { icon: Clock3, label: t('Duration'), value: pkg.value.duration_label },
        {
            icon: BusFront,
            label: t('Travel'),
            value: pkg.value.transport_label,
        },
        { icon: BedDouble, label: t('Stay'), value: pkg.value.stay_label },
        {
            icon: Users,
            label: t('Group size'),
            value:
                pkg.value.group_size_min || pkg.value.group_size_max
                    ? t(':min–:max travellers', {
                          min: pkg.value.group_size_min ?? 1,
                          max: pkg.value.group_size_max ?? '—',
                      })
                    : null,
        },
        {
            icon: MapPin,
            label: t('Departs from'),
            value: pkg.value.departure_cities.join(', ') || null,
        },
    ].filter((fact) => fact.value),
);

const choose = (departure: DepartureSummary) => {
    selected.value = departure.id;
    document
        .getElementById('request')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const sections = computed(() => [
    { id: 'overview', label: t('Overview') },
    { id: 'itinerary', label: t('Itinerary') },
    { id: 'temples', label: t('Temples') },
    { id: 'included', label: t('What is included') },
    { id: 'departures', label: t('Dates & seats') },
    { id: 'operator', label: t('Operator') },
    { id: 'terms', label: t('Cancellation') },
]);
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :image="pilgrimageImage(pkg.slug, pkg.image_url)"
        :eyebrow="t('Pilgrimage package')"
        :title="pkg.title"
        :subtitle="pkg.summary ?? ''"
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Pilgrimages'), href: pilgrimagesIndex.url({ locale }) },
            { label: pkg.title },
        ]"
    />

    <nav
        class="sticky top-16 z-20 border-b border-border/70 bg-background/90 backdrop-blur lg:top-28"
        :aria-label="t('On this page')"
    >
        <ul class="container-page flex gap-1 overflow-x-auto py-2 text-sm">
            <li v-for="section in sections" :key="section.id">
                <a
                    :href="`#${section.id}`"
                    class="inline-flex min-h-9 items-center rounded-full px-3 whitespace-nowrap text-muted-foreground hover:bg-muted hover:text-foreground"
                    >{{ section.label }}</a
                >
            </li>
        </ul>
    </nav>

    <div class="container-page py-8 sm:py-10">
        <InfoCallout v-if="pkg.is_fallback" tone="info" class="mb-6">
            {{
                t(
                    'Parts of this package are shown in English until the operator adds a Telugu version.',
                )
            }}
        </InfoCallout>

        <div class="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,1fr)_24rem]">
            <div class="grid min-w-0 gap-12">
                <section id="overview" class="scroll-mt-36 lg:scroll-mt-48">
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <li
                            v-for="fact in facts"
                            :key="fact.label"
                            class="rounded-xl border border-border bg-card p-3"
                        >
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <component
                                    :is="fact.icon"
                                    class="size-3.5 text-gold"
                                    aria-hidden="true"
                                />
                                {{ fact.label }}
                            </p>
                            <p class="mt-1 text-sm font-semibold">
                                {{ fact.value }}
                            </p>
                        </li>
                        <li
                            v-if="pkg.elderly_friendly"
                            class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-3"
                        >
                            <p
                                class="flex items-center gap-1.5 text-xs text-emerald-300"
                            >
                                <Accessibility
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ t('Accessibility') }}
                            </p>
                            <p class="mt-1 text-sm font-semibold">
                                {{ t('Elderly-friendly') }}
                            </p>
                        </li>
                    </ul>
                    <p
                        v-if="pkg.description"
                        class="mt-6 text-base leading-relaxed whitespace-pre-line text-foreground/90"
                    >
                        {{ pkg.description }}
                    </p>
                    <div class="mt-6">
                        <DarshanNotice :text="pkg.darshan_notice" />
                    </div>
                </section>

                <section
                    id="itinerary"
                    class="scroll-mt-36 lg:scroll-mt-48"
                    aria-labelledby="itinerary-heading"
                >
                    <h2 id="itinerary-heading" class="mb-5 text-xl font-bold">
                        {{ t('Day-by-day itinerary') }}
                    </h2>
                    <ItineraryTimeline :days="pkg.itinerary" />
                </section>

                <section
                    id="temples"
                    class="scroll-mt-36 lg:scroll-mt-48"
                    aria-labelledby="temples-heading"
                >
                    <h2 id="temples-heading" class="text-xl font-bold">
                        {{ t('Temples on this trip') }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            t(
                                'Read visiting notes, timings and etiquette for each temple before you travel.',
                            )
                        }}
                    </p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <TempleCard
                            v-for="temple in temples"
                            :key="temple.id"
                            :temple="temple"
                        />
                    </div>
                </section>

                <section
                    id="included"
                    class="grid scroll-mt-36 gap-4 sm:grid-cols-2 lg:scroll-mt-48"
                >
                    <div class="rounded-2xl border border-border bg-card p-5">
                        <h2 class="font-semibold">{{ t('Included') }}</h2>
                        <ul class="mt-3 grid gap-2 text-sm">
                            <li
                                v-for="item in pkg.inclusions"
                                :key="item"
                                class="flex gap-2"
                            >
                                <CircleCheck
                                    class="mt-0.5 size-4 shrink-0 text-emerald-400"
                                    aria-hidden="true"
                                />
                                {{ item }}
                            </li>
                        </ul>
                    </div>
                    <div class="rounded-2xl border border-border bg-card p-5">
                        <h2 class="font-semibold">{{ t('Not included') }}</h2>
                        <ul class="mt-3 grid gap-2 text-sm">
                            <li class="flex gap-2 font-medium">
                                <CircleX
                                    class="mt-0.5 size-4 shrink-0 text-vermilion"
                                    aria-hidden="true"
                                />
                                {{
                                    t(
                                        'Darshan, seva and temple accommodation tickets',
                                    )
                                }}
                            </li>
                            <li
                                v-for="item in pkg.exclusions"
                                :key="item"
                                class="flex gap-2"
                            >
                                <CircleX
                                    class="mt-0.5 size-4 shrink-0 text-vermilion"
                                    aria-hidden="true"
                                />
                                {{ item }}
                            </li>
                        </ul>
                    </div>
                    <div
                        v-if="pkg.accessibility_notes"
                        class="rounded-2xl border border-border bg-card p-5 sm:col-span-2"
                    >
                        <h2 class="flex items-center gap-2 font-semibold">
                            <Accessibility
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            {{ t('Accessibility and senior travellers') }}
                        </h2>
                        <p class="mt-2 text-sm text-muted-foreground">
                            {{ pkg.accessibility_notes }}
                        </p>
                    </div>
                </section>

                <section
                    id="departures"
                    class="scroll-mt-36 lg:scroll-mt-48"
                    aria-labelledby="departures-heading"
                >
                    <h2 id="departures-heading" class="text-xl font-bold">
                        {{ t('Dates and seats') }}
                    </h2>
                    <p
                        v-if="!departures.length"
                        class="mt-3 text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'No upcoming departures yet. Please check back soon.',
                            )
                        }}
                    </p>
                    <ul v-else class="mt-4 grid gap-3">
                        <li
                            v-for="departure in departures"
                            :key="departure.id"
                            class="flex flex-col gap-3 rounded-2xl border bg-card p-4 sm:flex-row sm:items-center"
                            :class="
                                selected === departure.id
                                    ? 'border-gold ring-1 ring-gold/40'
                                    : 'border-border'
                            "
                        >
                            <div class="flex items-center gap-3 sm:w-48">
                                <CalendarDays
                                    class="size-5 shrink-0 text-gold"
                                    aria-hidden="true"
                                />
                                <div>
                                    <p class="font-semibold">
                                        {{ date(departure.starts_on) }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            t('Report :time', {
                                                time: departure.reporting_time,
                                            })
                                        }}
                                    </p>
                                </div>
                            </div>
                            <div class="min-w-0 flex-1 text-sm">
                                <p>
                                    {{ departure.departure_city
                                    }}<template v-if="departure.boarding_point">
                                        ·
                                        {{ departure.boarding_point }}</template
                                    >
                                </p>
                                <p class="text-muted-foreground">
                                    {{
                                        t('Adult :adult · Child :child', {
                                            adult: departure.price_adult,
                                            child: departure.price_child,
                                        })
                                    }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <StatusBadge
                                    :tone="
                                        departure.is_open
                                            ? departure.seats_left <= 5
                                                ? 'warning'
                                                : 'success'
                                            : 'muted'
                                    "
                                    :label="
                                        departure.is_open
                                            ? t(':count seats left', {
                                                  count: departure.seats_left,
                                              })
                                            : departure.seats_left === 0
                                              ? t('Full')
                                              : departure.status_label
                                    "
                                />
                                <button
                                    v-if="departure.is_open"
                                    type="button"
                                    class="min-h-10 rounded-xl border border-gold/50 px-4 text-sm font-semibold text-gold hover:bg-gold/10"
                                    @click="choose(departure)"
                                >
                                    {{
                                        selected === departure.id
                                            ? t('Selected')
                                            : t('Choose')
                                    }}
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="operator"
                    id="operator"
                    class="scroll-mt-36 lg:scroll-mt-48"
                    aria-labelledby="operator-heading"
                >
                    <h2 id="operator-heading" class="text-xl font-bold">
                        {{ t('Your tour operator') }}
                    </h2>
                    <div
                        class="mt-4 flex flex-col gap-4 rounded-2xl border border-border bg-card p-5 sm:flex-row"
                    >
                        <img
                            v-if="operator.photo_url"
                            :src="operator.photo_url"
                            alt=""
                            class="size-16 rounded-2xl object-cover"
                        />
                        <span
                            v-else
                            class="grid size-16 shrink-0 place-items-center rounded-2xl bg-gold/15 text-xl font-bold text-gold"
                            aria-hidden="true"
                            >{{ operator.name.slice(0, 1) }}</span
                        >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-lg font-semibold">
                                    {{ operator.name }}
                                </p>
                                <span
                                    v-if="operator.verified"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-semibold text-emerald-300"
                                >
                                    <BadgeCheck
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    {{ t('Verified operator') }}
                                </span>
                            </div>
                            <p
                                v-if="operator.headline"
                                class="text-sm text-muted-foreground"
                            >
                                {{ operator.headline }}
                            </p>
                            <p v-if="operator.bio" class="mt-2 text-sm">
                                {{ operator.bio }}
                            </p>
                            <ul
                                class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                            >
                                <li
                                    v-if="operator.city"
                                    class="flex items-center gap-1"
                                >
                                    <MapPin
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{ operator.city }}
                                </li>
                                <li v-if="operator.experience_years">
                                    {{
                                        t(':years years of experience', {
                                            years: operator.experience_years,
                                        })
                                    }}
                                </li>
                                <li
                                    v-if="operator.languages.length"
                                    class="flex items-center gap-1"
                                >
                                    <Languages
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />{{ operator.languages.join(', ') }}
                                </li>
                            </ul>
                            <p
                                v-if="operator.verified"
                                class="mt-3 text-xs text-muted-foreground"
                            >
                                {{
                                    t(
                                        'Licence, tax registration and insurance checked by Temple Astro on :date.',
                                        { date: date(operator.verified_at) },
                                    )
                                }}
                                <template v-if="operator.verification_scope">
                                    {{ operator.verification_scope }}</template
                                >
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    id="terms"
                    class="scroll-mt-36 lg:scroll-mt-48"
                    aria-labelledby="terms-heading"
                >
                    <h2
                        id="terms-heading"
                        class="flex items-center gap-2 text-xl font-bold"
                    >
                        <ScrollText
                            class="size-5 text-gold"
                            aria-hidden="true"
                        />
                        {{ t('Cancellation terms') }}
                    </h2>
                    <p
                        class="mt-3 text-sm whitespace-pre-line text-muted-foreground"
                    >
                        {{ pkg.cancellation_terms }}
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{
                            t(
                                'The terms in your accepted offer apply. Darshan tickets follow the temple’s own rules.',
                            )
                        }}
                    </p>
                </section>

                <section
                    v-if="related.length"
                    aria-labelledby="related-heading"
                >
                    <h2 id="related-heading" class="text-xl font-bold">
                        {{ t('Other trips to these temples') }}
                    </h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <PackageCard
                            v-for="item in related"
                            :key="item.id"
                            :pkg="item"
                        />
                    </div>
                </section>
            </div>

            <aside class="lg:self-start">
                <div class="mb-4 rounded-2xl border border-border bg-card p-5">
                    <p class="text-xs text-muted-foreground">
                        {{ t('From, per adult') }}
                    </p>
                    <p class="text-3xl font-bold text-gold">
                        {{ pkg.price_from }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ pkg.duration_label }} ·
                        {{ t(':count seats open', { count: pkg.seats_left }) }}
                    </p>
                </div>
                <TripRequestForm
                    v-model:departure="selected"
                    :slug="pkg.slug"
                    :duration-days="pkg.duration_days"
                    :departures="departures"
                    :pooja-options="poojaOptions"
                    :needs="needs"
                    :requester="requester"
                    :submission-key="submissionKey"
                />
            </aside>
        </div>
    </div>
</template>
