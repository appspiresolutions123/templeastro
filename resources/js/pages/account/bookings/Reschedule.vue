<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { BusFront, CalendarClock, MapPin, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import AppointmentTime from '@/components/account/AppointmentTime.vue';
import FieldError from '@/components/account/FieldError.vue';
import { windowLabels } from '@/components/account/helpers';
import TextArea from '@/components/account/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { bookings, dashboard, support as supportRoute } from '@/routes/account';
import { show } from '@/routes/account/bookings';
import { store } from '@/routes/account/bookings/reschedule';
import type { AccountBookingItem } from '@/types/account';
import type { DepartureChoice, DepartureSummary } from '@/types/pilgrimage';

const props = defineProps<{
    booking: AccountBookingItem;
    version: number;
    eligible: boolean;
    hoursBefore: number | null;
    windows: string[];
    minDate: string;
    maxDate: string;
    trip: {
        current: DepartureSummary;
        seats: number;
        departures: DepartureChoice[];
    } | null;
}>();

const { t } = useTrans();
const { date } = useFormat();
const page = usePage();

const form = useForm({
    preferred_date: '',
    preferred_window: '',
    departure_id: null as number | null,
    note: '',
    confirm: false,
    version: props.version,
});

const domainError = computed(
    () => (page.props.errors as Record<string, string>)?.domain,
);
const detailUrl = computed(() => show.url({ booking: props.booking.id }));
const fittingDepartures = computed(
    () => props.trip?.departures.filter((departure) => departure.fits) ?? [],
);

const submit = () => {
    form.version = props.version;
    form.post(store.url({ booking: props.booking.id }), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head :title="t('Reschedule :reference', { reference: booking.reference })">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Request a new time')"
        :description="booking.service.title"
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('My bookings'), href: bookings.url() },
            { label: booking.reference, href: detailUrl },
            { label: t('Reschedule') },
        ]"
    />

    <div class="grid gap-6 lg:grid-cols-[1fr_18rem]">
        <div class="space-y-5">
            <InfoCallout v-if="domainError" tone="danger">{{
                domainError
            }}</InfoCallout>

            <template v-if="eligible">
                <form
                    class="space-y-6 rounded-2xl border border-border bg-card p-5 sm:p-6"
                    novalidate
                    @submit.prevent="submit"
                >
                    <fieldset v-if="trip">
                        <legend class="mb-1.5 text-sm font-medium">
                            {{ t('Choose a new departure') }}
                        </legend>
                        <p class="mb-3 text-xs text-muted-foreground">
                            {{
                                t(
                                    'Other dates of the same pilgrimage with seats for your group of :count. The price you paid stays the same.',
                                    { count: trip.seats },
                                )
                            }}
                        </p>
                        <div
                            v-if="trip.departures.length"
                            class="grid gap-2"
                            :aria-describedby="
                                form.errors.departure_id
                                    ? 'departure-error'
                                    : undefined
                            "
                        >
                            <label
                                v-for="departure in trip.departures"
                                :key="departure.id"
                                class="flex min-h-14 items-center gap-3 rounded-xl border px-3 py-2 text-sm transition"
                                :class="[
                                    form.departure_id === departure.id
                                        ? 'border-primary bg-primary/10'
                                        : 'border-border',
                                    departure.fits
                                        ? 'cursor-pointer hover:bg-muted/50'
                                        : 'cursor-not-allowed opacity-60',
                                ]"
                            >
                                <input
                                    v-model="form.departure_id"
                                    type="radio"
                                    name="departure_id"
                                    :value="departure.id"
                                    :disabled="!departure.fits"
                                    class="size-4 accent-primary"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium">
                                        {{ date(departure.starts_on) }} ·
                                        {{
                                            t('Report :time', {
                                                time: departure.reporting_time,
                                            })
                                        }}
                                    </span>
                                    <span
                                        class="flex items-center gap-1 text-xs text-muted-foreground"
                                    >
                                        <MapPin
                                            class="size-3 text-gold"
                                            aria-hidden="true"
                                        />
                                        {{ departure.departure_city }}
                                        <template
                                            v-if="departure.boarding_point"
                                        >
                                            · {{ departure.boarding_point }}
                                        </template>
                                    </span>
                                </span>
                                <span
                                    class="shrink-0 text-xs"
                                    :class="
                                        departure.fits
                                            ? 'text-muted-foreground'
                                            : 'text-destructive'
                                    "
                                >
                                    {{
                                        departure.fits
                                            ? t(':count seats left', {
                                                  count: departure.seats_left,
                                              })
                                            : t('Not enough seats')
                                    }}
                                </span>
                            </label>
                        </div>
                        <InfoCallout
                            v-if="!fittingDepartures.length"
                            tone="warning"
                            class="mt-2"
                        >
                            {{
                                t(
                                    'No other departure of this pilgrimage has seats for your group right now. Ask our support team and we will look for options.',
                                )
                            }}
                        </InfoCallout>
                        <FieldError
                            id="departure-error"
                            :message="form.errors.departure_id"
                        />
                    </fieldset>

                    <div v-else class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <Label for="preferred_date" class="mb-1.5">{{
                                t('New preferred date')
                            }}</Label>
                            <Input
                                id="preferred_date"
                                v-model="form.preferred_date"
                                type="date"
                                :min="minDate"
                                :max="maxDate"
                                class="h-11 rounded-xl"
                                :aria-invalid="
                                    !!form.errors.preferred_date || undefined
                                "
                                aria-describedby="preferred_date-help preferred_date-error"
                            />
                            <p
                                id="preferred_date-help"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{
                                    t('Type or pick a date. Times are in IST.')
                                }}
                            </p>
                            <FieldError
                                id="preferred_date-error"
                                :message="form.errors.preferred_date"
                            />
                        </div>
                        <fieldset>
                            <legend class="mb-1.5 text-sm font-medium">
                                {{ t('Time window') }}
                            </legend>
                            <div
                                class="grid gap-2"
                                :aria-describedby="
                                    form.errors.preferred_window
                                        ? 'window-error'
                                        : undefined
                                "
                            >
                                <label
                                    v-for="window in windows"
                                    :key="window"
                                    class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border px-3 text-sm transition"
                                    :class="
                                        form.preferred_window === window
                                            ? 'border-primary bg-primary/10'
                                            : 'border-border hover:bg-muted/50'
                                    "
                                >
                                    <input
                                        v-model="form.preferred_window"
                                        type="radio"
                                        name="preferred_window"
                                        :value="window"
                                        class="size-4 accent-primary"
                                    />
                                    {{ t(windowLabels[window] ?? window) }}
                                </label>
                            </div>
                            <FieldError
                                id="window-error"
                                :message="form.errors.preferred_window"
                            />
                        </fieldset>
                    </div>

                    <div>
                        <Label for="note" class="mb-1.5">{{
                            t('Anything we should know? (optional)')
                        }}</Label>
                        <TextArea
                            id="note"
                            v-model="form.note"
                            rows="3"
                            maxlength="500"
                            :invalid="!!form.errors.note"
                            aria-describedby="note-error"
                        />
                        <FieldError
                            id="note-error"
                            :message="form.errors.note"
                        />
                    </div>

                    <div
                        class="rounded-xl border border-border bg-background/50 p-4"
                    >
                        <label class="flex items-start gap-3 text-sm">
                            <input
                                id="confirm"
                                v-model="form.confirm"
                                type="checkbox"
                                class="mt-0.5 size-5 shrink-0 accent-primary"
                                :aria-invalid="
                                    !!form.errors.confirm || undefined
                                "
                                aria-describedby="confirm-error"
                            />
                            <span>{{
                                trip
                                    ? t(
                                          'I understand this is a request. My seats on the current departure stay reserved until I accept a confirmed new departure, and if none is found my trip continues as planned.',
                                      )
                                    : t(
                                          'I understand this is a request. My current time stays reserved until I accept a new confirmed time, and if no suitable time is found my booking continues as planned.',
                                      )
                            }}</span>
                        </label>
                        <FieldError
                            id="confirm-error"
                            :message="form.errors.confirm"
                        />
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            class="h-11 rounded-xl"
                            :disabled="
                                form.processing ||
                                (!!trip && !fittingDepartures.length)
                            "
                        >
                            <Spinner v-if="form.processing" />
                            {{ t('Send reschedule request') }}
                        </Button>
                        <Button
                            as-child
                            variant="outline"
                            class="h-11 rounded-xl"
                        >
                            <Link :href="detailUrl">{{
                                t('Keep current time')
                            }}</Link>
                        </Button>
                    </div>
                </form>
            </template>

            <InfoCallout
                v-else
                tone="warning"
                :title="t('This booking cannot be rescheduled online')"
            >
                <p v-if="booking.status !== 'confirmed'">
                    {{
                        t(
                            'Only confirmed bookings can be moved. Current status: :status.',
                            { status: booking.status_label },
                        )
                    }}
                </p>
                <p v-else>
                    {{
                        t(
                            'Online reschedule requests close 24 hours before the appointment.',
                        )
                    }}
                </p>
                <p class="mt-2">
                    <Link
                        :href="
                            supportRoute.url(
                                {},
                                { query: { booking: booking.id } },
                            )
                        "
                        >{{ t('Ask our support team for help') }}</Link
                    >
                </p>
            </InfoCallout>
        </div>

        <aside class="space-y-4">
            <section
                class="rounded-2xl border border-border bg-card p-5 text-sm"
            >
                <div class="mb-3 flex items-center gap-2">
                    <CalendarClock
                        class="size-5 text-primary"
                        aria-hidden="true"
                    />
                    <h2 class="font-semibold">
                        {{ t('Current appointment') }}
                    </h2>
                </div>
                <AppointmentTime
                    :start="booking.scheduled_start"
                    :timezone="booking.timezone"
                    show-local
                />
                <p
                    v-if="trip"
                    class="mt-2 flex items-center gap-1 text-muted-foreground"
                >
                    <BusFront class="size-3.5 text-gold" aria-hidden="true" />
                    {{ trip.current.departure_city }}
                    <template v-if="trip.current.boarding_point">
                        · {{ trip.current.boarding_point }}</template
                    >
                </p>
                <p
                    v-if="booking.provider_name"
                    class="mt-2 text-muted-foreground"
                >
                    {{ booking.provider_name }}
                </p>
                <p
                    v-if="hoursBefore !== null && hoursBefore >= 0"
                    class="mt-2 text-xs text-muted-foreground"
                >
                    {{
                        t('Starts in about :hours hours.', {
                            hours: hoursBefore,
                        })
                    }}
                </p>
            </section>
            <section
                class="rounded-2xl border border-border bg-card p-5 text-sm"
            >
                <div class="mb-2 flex items-center gap-2">
                    <ShieldCheck class="size-5 text-gold" aria-hidden="true" />
                    <h2 class="font-semibold">
                        {{ t('Fees and what happens next') }}
                    </h2>
                </div>
                <ul class="list-disc space-y-1.5 pl-5 text-muted-foreground">
                    <li>{{ t('Requesting a new time is free.') }}</li>
                    <li>
                        {{
                            t(
                                'We confirm availability with your provider and send you an exact new time to accept.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'A replacement at the same price is never charged again. If a different provider or price is needed, we will ask before anything changes.',
                            )
                        }}
                    </li>
                    <li>
                        {{
                            t(
                                'If the new time cannot be confirmed, your original booking stays as it is.',
                            )
                        }}
                    </li>
                </ul>
            </section>
        </aside>
    </div>
</template>
