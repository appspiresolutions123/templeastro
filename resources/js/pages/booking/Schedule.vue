<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Bookmark,
    Globe,
    Moon,
    Sun,
    Sunrise,
    UserCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import BookingSummaryAside from '@/components/booking/BookingSummaryAside.vue';
import ChoiceGroup from '@/components/booking/ChoiceGroup.vue';
import DateStrip from '@/components/booking/DateStrip.vue';
import ErrorSummary from '@/components/booking/ErrorSummary.vue';
import FormField from '@/components/booking/FormField.vue';
import SelectField from '@/components/booking/SelectField.vue';
import WizardActionBar from '@/components/booking/WizardActionBar.vue';
import WizardHeader from '@/components/booking/WizardHeader.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { details as bookingDetails } from '@/routes/booking';
import { store as storeSchedule } from '@/routes/booking/schedule';
import type { DeliveryMode, ProviderCard } from '@/types/domain';
import type {
    BookingSchedule,
    SlotHint,
    StripDay,
    TimeWindow,
    WizardProps,
} from '@/types/services';

const props = defineProps<
    WizardProps & {
        schedule: BookingSchedule;
        days: StripDay[];
        earliestDate: string;
        availability: SlotHint[];
        providers: ProviderCard[];
        mode: DeliveryMode;
    }
>();

const page = usePage();
const { t } = useTrans();
const { longDate } = useFormat();

const form = useForm({
    preferred_date:
        props.schedule.preferred_date &&
        !props.days.find((d) => d.date === props.schedule.preferred_date)
            ?.disabled
            ? props.schedule.preferred_date
            : null,
    preferred_window: props.schedule.preferred_window as TimeWindow | null,
    requested_provider_id: props.schedule.requested_provider_id,
});

const relevant = computed(() =>
    props.availability.filter(
        (slot) =>
            !form.requested_provider_id ||
            slot.provider_id === Number(form.requested_provider_id),
    ),
);

const countsByDate = computed(() =>
    relevant.value.reduce<Record<string, number>>((acc, slot) => {
        acc[slot.date] = (acc[slot.date] ?? 0) + 1;

        return acc;
    }, {}),
);

const countFor = (window: TimeWindow) =>
    relevant.value.filter(
        (slot) => slot.date === form.preferred_date && slot.window === window,
    ).length;

const hint = (count: number) =>
    count >= 3
        ? t(':count open times', { count })
        : count > 0
          ? t('Limited')
          : t('Request only');

const windowOptions = computed(() =>
    (
        [
            {
                value: 'morning',
                label: t('Morning'),
                range: t('6 AM – 12 PM'),
                icon: Sunrise,
            },
            {
                value: 'afternoon',
                label: t('Afternoon'),
                range: t('12 PM – 4 PM'),
                icon: Sun,
            },
            {
                value: 'evening',
                label: t('Evening'),
                range: t('4 PM – 9 PM'),
                icon: Moon,
            },
        ] as const
    ).map((w) => ({
        value: w.value,
        label: w.label,
        description: `${w.range} IST`,
        icon: w.icon,
        badge: form.preferred_date ? hint(countFor(w.value)) : undefined,
    })),
);

const deviceZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const differentZone =
    deviceZone !== 'Asia/Kolkata' && deviceZone !== 'Asia/Calcutta';

const signedIn = computed(() => !!page.props.auth?.user);
const providerNoun = computed(() =>
    props.service.domain === 'pooja'
        ? t('priest')
        : props.service.domain === 'astrology'
          ? t('astrologer')
          : t('Vastu expert'),
);

function submit(after: 'later' | null = null) {
    form.transform((data) => (after ? { ...data, after } : data)).post(
        storeSchedule.url({ serviceId: props.service.id }),
        { preserveScroll: 'errors' },
    );
}

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const modeLabels = computed<Record<string, string>>(() => ({
    home: t('At your home'),
    online: t('Online video'),
    on_site: t('On-site visit'),
    phone: t('Phone call'),
}));

/** Inline validation: a field's error clears as soon as the person edits it. */
function clearFieldError(event: Event) {
    const id = (event.target as HTMLElement | null)?.id ?? '';

    if (id.startsWith('field-')) {
        form.clearErrors(id.slice(6).replace(/-/g, '.') as never);
    }
}

const summaryRows = computed(() => [
    { label: t('Mode'), value: modeLabels.value[props.mode] ?? props.mode },
    {
        label: t('Preferred date'),
        value: form.preferred_date ? longDate(form.preferred_date) : null,
    },
    {
        label: t('Time of day'),
        value: windowOptions.value.find(
            (option) => option.value === form.preferred_window,
        )?.label,
    },
    {
        label: t('Preferred :provider', { provider: providerNoun.value }),
        value: props.providers.find(
            (provider) => provider.id === Number(form.requested_provider_id),
        )?.name,
    },
]);
</script>

<template>
    <Head :title="t('Choose a time · :service', { service: service.title })">
        <meta name="robots" content="noindex" />
    </Head>

    <WizardHeader :service="service" :draft-meta="draftMeta" :step="1" />

    <div class="container-page py-8 pb-28 lg:pb-8">
        <div
            class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-10"
        >
            <BookingSummaryAside :service="service" :rows="summaryRows" />
            <form
                id="booking-schedule-form"
                class="flex min-w-0 flex-col gap-8 lg:col-start-1 lg:row-start-1"
                novalidate
                @submit.prevent="submit()"
                @input="clearFieldError"
                @change="clearFieldError"
            >
                <ErrorSummary :errors="errors" />

                <section
                    class="flex flex-col gap-6 rounded-2xl border border-border bg-card p-5 sm:p-6"
                >
                    <div>
                        <h2 class="text-lg font-semibold">
                            {{ t('When would you prefer?') }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{
                                t(
                                    'Pick a preferred date and time of day. This service needs :hours hours notice, so the earliest date is :date.',
                                    {
                                        hours: service.lead_time_hours,
                                        date: longDate(earliestDate),
                                    },
                                )
                            }}
                        </p>
                    </div>

                    <DateStrip
                        v-model="form.preferred_date"
                        :days="days"
                        :counts="countsByDate"
                        :error="errors.preferred_date"
                    />

                    <ChoiceGroup
                        v-model="form.preferred_window"
                        name="preferred_window"
                        :legend="t('Time of day')"
                        :hint="
                            form.preferred_date
                                ? t(
                                      'Hints are based on open provider calendars for :date.',
                                      { date: longDate(form.preferred_date) },
                                  )
                                : t('Choose a date to see availability hints.')
                        "
                        :options="windowOptions"
                        :error="errors.preferred_window"
                        columns="sm:grid-cols-3"
                    />

                    <p
                        class="flex items-start gap-2 rounded-xl bg-muted/50 p-3 text-xs text-muted-foreground"
                    >
                        <Globe
                            class="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            {{
                                t(
                                    'All times are India Standard Time (IST, UTC+5:30).',
                                )
                            }}
                            <template v-if="differentZone">
                                {{
                                    t(
                                        'Your device is set to :zone; please convert from IST when planning.',
                                        { zone: deviceZone },
                                    )
                                }}</template
                            >
                        </span>
                    </p>
                </section>

                <section
                    v-if="providers.length"
                    class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-5 sm:p-6"
                >
                    <h2 class="text-lg font-semibold">
                        {{
                            t('Preferred :provider', { provider: providerNoun })
                        }}
                        <span class="text-sm font-normal text-muted-foreground"
                            >({{ t('optional') }})</span
                        >
                    </h2>
                    <FormField
                        id="field-requested_provider_id"
                        :label="
                            t('Request a specific :provider', {
                                provider: providerNoun,
                            })
                        "
                        :error="errors.requested_provider_id"
                        v-slot="{ describedBy, invalid }"
                    >
                        <SelectField
                            id="field-requested_provider_id"
                            v-model="form.requested_provider_id"
                            :options="
                                providers.map((p) => ({
                                    value: p.id,
                                    label: `${p.name} · ${p.languages.join(', ')}`,
                                }))
                            "
                            :placeholder="
                                t(
                                    'No preference — operations assigns a verified :provider',
                                    { provider: providerNoun },
                                )
                            "
                            :described-by="describedBy"
                            :invalid="invalid"
                        />
                    </FormField>
                    <p
                        class="flex items-start gap-2 text-sm text-muted-foreground"
                    >
                        <UserCheck
                            class="mt-0.5 size-4 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        {{
                            t(
                                'Requested provider — operations confirms. If they are unavailable, we offer an alternative for you to accept; we never substitute without your consent.',
                            )
                        }}
                    </p>
                </section>

                <InfoCallout
                    tone="info"
                    :title="t('This is a request, not a confirmed booking')"
                >
                    {{
                        t(
                            'We check availability and send one exact offer with the confirmed time and price. Your booking is confirmed only after you accept the offer and payment is verified.',
                        )
                    }}
                </InfoCallout>

                <div
                    class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <Button as-child variant="ghost" class="h-11">
                        <Link
                            :href="
                                bookingDetails.url({ serviceId: service.id })
                            "
                            ><ArrowLeft class="size-4" aria-hidden="true" />
                            {{ t('Back to details') }}</Link
                        >
                    </Button>
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="lg"
                            class="h-12"
                            :disabled="form.processing"
                            @click="submit('later')"
                        >
                            <Bookmark class="size-4" aria-hidden="true" />
                            {{ t('Save and finish later') }}
                        </Button>
                        <Button
                            type="submit"
                            size="lg"
                            class="hidden h-12 sm:min-w-56 lg:inline-flex"
                            :disabled="form.processing"
                        >
                            {{
                                signedIn
                                    ? t('Save and review')
                                    : t('Save and sign in to review')
                            }}
                            <ArrowRight class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                </div>
            </form>
        </div>
        <WizardActionBar
            :service="service"
            form-id="booking-schedule-form"
            :label="signedIn ? t('Review request') : t('Sign in to review')"
            :processing="form.processing"
        />
    </div>
</template>
