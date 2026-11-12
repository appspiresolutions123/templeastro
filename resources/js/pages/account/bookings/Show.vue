<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarClock,
    ClipboardList,
    CreditCard,
    FileCheck2,
    History,
    ListChecks,
    MapPin,
} from '@lucide/vue';
import { computed } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import AppointmentTime from '@/components/account/AppointmentTime.vue';
import BookingActions from '@/components/account/BookingActions.vue';
import BookingProgress from '@/components/account/BookingProgress.vue';
import BookingNextStep from '@/components/account/BookingNextStep.vue';
import FileList from '@/components/account/FileList.vue';
import { windowLabels } from '@/components/account/helpers';
import MeetingCard from '@/components/account/MeetingCard.vue';
import PaymentHistory from '@/components/account/PaymentHistory.vue';
import QuoteLines from '@/components/account/QuoteLines.vue';
import ReviewCard from '@/components/account/ReviewCard.vue';
import ModeChip from '@/components/site/ModeChip.vue';
import ProviderAvatar from '@/components/site/ProviderAvatar.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import Timeline from '@/components/site/Timeline.vue';
import TripPanel from '@/components/pilgrimage/TripPanel.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath, providerUrl } from '@/lib/links';
import { bookings, dashboard } from '@/routes/account';
import type { BookingDetailProps } from '@/types/account';
import type { OwnReview, ReviewEligibility } from '@/types/engagement';
import type { OwnerTripPanel } from '@/types/pilgrimage';

const props = defineProps<
    BookingDetailProps & {
        review: OwnReview | null;
        reviewEligibility: ReviewEligibility;
        canAddToCalendar: boolean;
        trip?: OwnerTripPanel | null;
    }
>();

const { t, locale } = useTrans();
const { date, duration, longDate } = useFormat();

const b = computed(() => props.booking);
const isRemote = computed(
    () => b.value.mode === 'online' || b.value.mode === 'phone',
);
const isConfirmedLike = computed(() =>
    [
        'confirmed',
        'in_progress',
        'reschedule_requested',
        'cancellation_requested',
        'completed',
    ].includes(b.value.status),
);
const showReview = computed(
    () => b.value.status === 'completed' || props.review !== null,
);
const canReview = computed(
    () => props.reviewEligibility.can_create && props.review === null,
);

const sections = computed(() =>
    [
        { id: 'next-step', label: t('Next step') },
        isConfirmedLike.value
            ? { id: 'appointment', label: t('Appointment') }
            : null,
        { id: 'timeline', label: t('Timeline') },
        { id: 'request', label: t('Your request') },
        { id: 'files', label: t('Files') },
        { id: 'payments', label: t('Payments') },
        showReview.value ? { id: 'review', label: t('Your review') } : null,
    ].filter((item): item is { id: string; label: string } => item !== null),
);
</script>

<template>
    <Head :title="t('Booking :reference', { reference: booking.reference })">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :eyebrow="booking.domain_label"
        :title="booking.service.title"
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('My bookings'), href: bookings.url() },
            { label: booking.reference },
        ]"
    >
        <template #meta>
            <div
                class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
            >
                <StatusBadge
                    :tone="booking.tone"
                    :label="booking.status_label"
                />
                <span class="font-mono">{{ booking.reference }}</span>
                <span v-if="booking.submitted_at">
                    {{
                        t('Requested :date', {
                            date: date(booking.submitted_at),
                        })
                    }}</span
                >
            </div>
        </template>
    </AccountHeader>

    <BookingProgress
        :status="booking.status"
        :label="booking.status_label"
        class="mb-4"
    />

    <BookingActions
        class="mb-4 xl:hidden"
        :booking="booking"
        :actions="actions"
        :can-add-to-calendar="canAddToCalendar"
        :can-review="canReview"
    />

    <nav
        :aria-label="t('On this page')"
        class="z-20 -mx-1 mb-6 scrollbar-none flex gap-1 overflow-x-auto bg-background/85 px-1 py-2 backdrop-blur lg:sticky lg:top-28"
    >
        <a
            v-for="section in sections"
            :key="section.id"
            :href="`#${section.id}`"
            class="inline-flex min-h-9 shrink-0 items-center rounded-full border border-border px-3 text-sm text-muted-foreground transition hover:border-primary/40 hover:text-foreground"
            >{{ section.label }}</a
        >
    </nav>

    <div class="grid gap-6 xl:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-6">
            <BookingNextStep
                :booking="booking"
                :offer="offer"
                :reschedule-proposal="rescheduleProposal"
                :actions="actions"
            />

            <TripPanel v-if="trip" :trip="trip" />

            <ReviewCard
                v-if="showReview"
                :booking-id="booking.id"
                :review="review"
                :eligibility="reviewEligibility"
            />

            <!-- Confirmed details -->
            <section
                v-if="isConfirmedLike"
                id="appointment"
                aria-labelledby="appointment-heading"
                class="scroll-mt-28 rounded-2xl border border-border bg-card p-5 lg:scroll-mt-44"
            >
                <div class="mb-4 flex items-center gap-2">
                    <CalendarClock
                        class="size-5 text-primary"
                        aria-hidden="true"
                    />
                    <h2 id="appointment-heading" class="font-semibold">
                        {{ t('Appointment details') }}
                    </h2>
                </div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Date and time') }}
                        </dt>
                        <dd class="mt-0.5">
                            <AppointmentTime
                                :start="booking.scheduled_start"
                                :timezone="booking.timezone"
                                show-local
                            />
                        </dd>
                    </div>
                    <div v-if="service.duration_minutes">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Duration') }}
                        </dt>
                        <dd class="mt-0.5 font-medium">
                            {{ duration(service.duration_minutes) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('How it happens') }}
                        </dt>
                        <dd class="mt-1">
                            <ModeChip
                                v-if="booking.mode"
                                :mode="booking.mode"
                            />
                        </dd>
                    </div>
                    <div v-if="!isRemote && (booking.address || booking.city)">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Location') }}
                        </dt>
                        <dd class="mt-0.5 flex items-start gap-1.5">
                            <MapPin
                                class="mt-0.5 size-4 shrink-0 text-gold"
                                aria-hidden="true"
                            />
                            <span class="whitespace-pre-line">{{
                                [
                                    booking.address,
                                    booking.city,
                                    booking.postcode,
                                ]
                                    .filter(Boolean)
                                    .join(', ')
                            }}</span>
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="
                        service.preparation.length || service.materials.length
                    "
                    class="mt-5 border-t border-border pt-5"
                >
                    <div class="mb-3 flex items-center gap-2">
                        <ListChecks
                            class="size-5 text-gold"
                            aria-hidden="true"
                        />
                        <h3 class="font-semibold">{{ t('How to prepare') }}</h3>
                    </div>
                    <ul class="space-y-2 text-sm">
                        <li
                            v-for="(item, index) in service.preparation"
                            :key="`p${index}`"
                            class="flex gap-2"
                        >
                            <BadgeCheck
                                class="mt-0.5 size-4 shrink-0 text-success"
                                aria-hidden="true"
                            />
                            <span>{{ item }}</span>
                        </li>
                    </ul>
                    <div v-if="service.materials.length" class="mt-4">
                        <p
                            class="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ t('Materials') }}
                        </p>
                        <ul class="flex flex-wrap gap-2">
                            <li
                                v-for="(item, index) in service.materials"
                                :key="`m${index}`"
                                class="rounded-full border border-border px-3 py-1 text-xs"
                            >
                                {{ item }}
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <MeetingCard
                v-if="meeting"
                :meeting="meeting"
                :booking-id="booking.id"
                :timezone="booking.timezone"
            />

            <section
                id="timeline"
                aria-labelledby="timeline-heading"
                class="scroll-mt-28 rounded-2xl border border-border bg-card p-5 lg:scroll-mt-44"
            >
                <div class="mb-4 flex items-center gap-2">
                    <History class="size-5 text-primary" aria-hidden="true" />
                    <h2 id="timeline-heading" class="font-semibold">
                        {{ t('Timeline') }}
                    </h2>
                </div>
                <Timeline :events="timeline" />
            </section>

            <section
                id="request"
                aria-labelledby="request-heading"
                class="scroll-mt-28 rounded-2xl border border-border bg-card p-5 lg:scroll-mt-44"
            >
                <div class="mb-4 flex items-center gap-2">
                    <ClipboardList
                        class="size-5 text-primary"
                        aria-hidden="true"
                    />
                    <h2 id="request-heading" class="font-semibold">
                        {{ t('Your request') }}
                    </h2>
                </div>
                <p class="mb-4 text-xs text-muted-foreground">
                    {{
                        t(
                            'These details are visible only to you and the team serving this booking.',
                        )
                    }}
                </p>
                <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Service') }}
                        </dt>
                        <dd class="mt-0.5 font-medium">
                            <Link
                                v-if="service.slug"
                                :href="
                                    service.domain === 'pooja'
                                        ? localePath(
                                              locale,
                                              `/poojas/${service.slug}`,
                                          )
                                        : localePath(
                                              locale,
                                              `/${service.domain}/services/${service.slug}`,
                                          )
                                "
                                class="hover:underline"
                                >{{ service.title }}</Link
                            >
                            <span v-else>{{ service.title }}</span>
                        </dd>
                    </div>
                    <div v-if="booking.mode_label">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Mode') }}
                        </dt>
                        <dd class="mt-0.5">{{ booking.mode_label }}</dd>
                    </div>
                    <div v-if="booking.preferred_date">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Preferred date and window') }}
                        </dt>
                        <dd class="mt-0.5">
                            {{ longDate(booking.preferred_date) }}
                            <template v-if="booking.preferred_window">
                                ·
                                {{
                                    t(
                                        windowLabels[
                                            booking.preferred_window
                                        ] ?? booking.preferred_window,
                                    )
                                }}</template
                            >
                        </dd>
                    </div>
                    <div v-if="booking.language">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Language') }}
                        </dt>
                        <dd class="mt-0.5">{{ booking.language }}</dd>
                    </div>
                    <div v-if="booking.contact_name">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Contact') }}
                        </dt>
                        <dd class="mt-0.5">
                            {{ booking.contact_name
                            }}<template v-if="booking.contact_phone">
                                · {{ booking.contact_phone }}</template
                            >
                        </dd>
                    </div>
                    <div
                        v-for="row in booking.intake"
                        :key="row.key"
                        :class="row.value.length > 60 ? 'sm:col-span-2' : ''"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ row.label }}
                        </dt>
                        <dd class="mt-0.5 whitespace-pre-line">
                            {{ row.value }}
                        </dd>
                    </div>
                </dl>
                <div
                    v-if="booking.participants.length"
                    class="mt-5 border-t border-border pt-4"
                >
                    <h3 class="mb-3 text-sm font-semibold">
                        {{ t('Participants') }}
                    </h3>
                    <ul class="grid gap-3 sm:grid-cols-2">
                        <li
                            v-for="(participant, index) in booking.participants"
                            :key="index"
                            class="rounded-xl border border-border bg-background/50 p-3 text-sm"
                        >
                            <dl class="space-y-1">
                                <div
                                    v-for="row in participant"
                                    :key="row.key"
                                    class="flex gap-2"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ row.label }}:
                                    </dt>
                                    <dd>{{ row.value }}</dd>
                                </div>
                            </dl>
                        </li>
                    </ul>
                </div>
                <p
                    v-if="policy"
                    class="mt-5 border-t border-border pt-4 text-xs text-muted-foreground"
                >
                    {{
                        t(
                            'Cancellation policy: :title, version :version (the version you accepted applies).',
                            { title: policy.title, version: policy.version },
                        )
                    }}
                    <Link
                        :href="localePath(locale, `/policies/${policy.slug}`)"
                        class="underline"
                        >{{ t('Read policy') }}</Link
                    >
                </p>
            </section>

            <section
                v-if="acceptedQuote"
                aria-labelledby="accepted-heading"
                class="rounded-2xl border border-border bg-card p-5"
            >
                <h2 id="accepted-heading" class="mb-3 font-semibold">
                    {{ t('Accepted price') }}
                </h2>
                <QuoteLines :quote="acceptedQuote" />
            </section>

            <section
                id="files"
                aria-labelledby="files-heading"
                class="scroll-mt-28 rounded-2xl border border-border bg-card p-5 lg:scroll-mt-44"
            >
                <div class="mb-4 flex items-center gap-2">
                    <FileCheck2
                        class="size-5 text-primary"
                        aria-hidden="true"
                    />
                    <h2 id="files-heading" class="font-semibold">
                        {{ t('Files and deliverables') }}
                    </h2>
                </div>
                <div class="grid gap-6 lg:grid-cols-2">
                    <div>
                        <h3 class="mb-2 text-sm font-semibold">
                            {{ t('Your uploads') }}
                        </h3>
                        <FileList
                            :files="attachments"
                            :empty="t('You have not attached any files.')"
                        />
                    </div>
                    <div>
                        <h3 class="mb-2 text-sm font-semibold">
                            {{ t('From your provider') }}
                        </h3>
                        <FileList
                            :files="deliverables"
                            :empty="
                                service.deliverables.length
                                    ? t(
                                          'Your private summary will appear here after the session.',
                                      )
                                    : t(
                                          'This service has no written deliverable.',
                                      )
                            "
                        />
                    </div>
                </div>
            </section>
        </div>

        <aside class="space-y-6">
            <BookingActions
                class="hidden xl:block"
                :booking="booking"
                :actions="actions"
                :can-add-to-calendar="canAddToCalendar"
                :can-review="canReview"
            />

            <section
                v-if="provider || requestedProvider"
                aria-labelledby="provider-heading"
                class="rounded-2xl border border-border bg-card p-5"
            >
                <h2
                    id="provider-heading"
                    class="mb-3 text-sm font-semibold text-muted-foreground"
                >
                    {{
                        provider
                            ? t('Your provider')
                            : t('Provider you requested')
                    }}
                </h2>
                <template
                    v-for="person in [provider ?? requestedProvider]"
                    :key="person?.id"
                >
                    <div v-if="person" class="flex items-center gap-3">
                        <ProviderAvatar
                            :initials="person.initials"
                            :accent="person.accent"
                            :photo-url="person.photo_url"
                            :verified="person.verified"
                        />
                        <div class="min-w-0">
                            <Link
                                :href="providerUrl(locale, person)"
                                class="block truncate font-semibold hover:underline"
                                >{{ person.name }}</Link
                            >
                            <p class="text-xs text-muted-foreground">
                                {{ person.type_label }}
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="person?.verification_scope"
                        class="mt-3 text-xs text-muted-foreground"
                    >
                        {{
                            t('Verified: :scope', {
                                scope: person.verification_scope,
                            })
                        }}
                        <template v-if="person.verified_at">
                            · {{ date(person.verified_at) }}</template
                        >
                    </p>
                    <p
                        v-if="!provider"
                        class="mt-3 text-xs text-muted-foreground"
                    >
                        {{ t('Our team confirms the provider in your offer.') }}
                    </p>
                </template>
            </section>

            <section
                id="payments"
                aria-labelledby="payments-heading"
                class="scroll-mt-28 rounded-2xl border border-border bg-card p-5 lg:scroll-mt-44"
            >
                <div class="mb-3 flex items-center gap-2">
                    <CreditCard
                        class="size-5 text-primary"
                        aria-hidden="true"
                    />
                    <h2 id="payments-heading" class="font-semibold">
                        {{ t('Payments and refunds') }}
                    </h2>
                </div>
                <PaymentHistory :payments="payments" :refunds="refunds" />
            </section>
        </aside>
    </div>
</template>
