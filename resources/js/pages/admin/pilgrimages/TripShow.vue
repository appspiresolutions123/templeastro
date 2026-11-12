<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    CalendarClock,
    ExternalLink,
    Flower2,
    PlayCircle,
    UserCheck,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    assign,
    offer,
    reject,
    reschedule,
    review,
} from '@/actions/App/Http/Controllers/Admin/Pilgrimage/TripController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import type { ActionMenuItem } from '@/components/admin/list/ActionMenu.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import OfferForm from '@/components/pilgrimage/OfferForm.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import type { AdminTripDetail } from '@/types/pilgrimage';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Trips', href: '/admin/trips' },
            { title: 'Trip' },
        ],
    },
});

const props = defineProps<{
    trip: AdminTripDetail;
    staff: { value: string; label: string }[];
    canViewBooking: boolean;
}>();

const { date, dateTime } = useFormat();
const staffId = ref('');
const rejectOpen = ref(false);
const rejection = useForm({ reason: '', alternatives: '' });

const assignTo = () =>
    staffId.value &&
    router.post(
        assign.url(props.trip.id),
        { staff_id: staffId.value },
        { preserveScroll: true },
    );
const startReview = () =>
    router.post(review.url(props.trip.id), {}, { preserveScroll: true });
const move = useForm({
    departure_id: (props.trip.reschedule?.requested_departure?.id ?? null) as
        | number
        | null,
    notes: '',
});
const moveDomainError = computed(
    () => (move.errors as Record<string, string | undefined>).domain,
);
const proposeMove = () =>
    move.post(reschedule.url(props.trip.id), {
        preserveScroll: true,
        onSuccess: () => move.reset('notes'),
    });
const menuItems = computed<ActionMenuItem[]>(() => [
    ...(props.canViewBooking
        ? [
              {
                  label: 'Open full booking',
                  icon: ExternalLink,
                  href: `/admin/bookings/${props.trip.id}`,
              },
          ]
        : []),
    ...(props.trip.can_reject
        ? [
              {
                  label: 'Decline request',
                  icon: XCircle,
                  destructive: true,
                  separated: true,
                  onSelect: () => (rejectOpen.value = true),
              },
          ]
        : []),
]);

const decline = () =>
    rejection.post(reject.url(props.trip.id), {
        preserveScroll: true,
        onSuccess: () => (rejectOpen.value = false),
    });
</script>

<template>
    <Head :title="trip.reference" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader :title="trip.package">
            <template #badge>
                <StatusBadge :tone="trip.tone" :label="trip.status_label" />
            </template>
            <template #meta>
                <p class="mt-1 text-sm text-muted-foreground">
                    <span class="font-mono font-semibold text-foreground">{{
                        trip.reference
                    }}</span>
                    · departs {{ date(trip.departure)
                    }}<template v-if="trip.boarding_city">
                        from {{ trip.boarding_city }}</template
                    >
                    · {{ trip.operator ?? 'No operator' }} ·
                    <span :class="trip.staff ? '' : 'text-warning'">{{
                        trip.staff
                            ? `Coordinated by ${trip.staff}`
                            : 'Unassigned'
                    }}</span>
                </p>
            </template>
            <template #actions>
                <ActionMenu :items="menuItems" />
                <Button v-if="trip.can_review" @click="startReview"
                    ><PlayCircle aria-hidden="true" /> Start review</Button
                >
            </template>
        </AdminPageHeader>

        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            <div class="flex min-w-0 flex-col gap-6">
                <Panel title="Party">
                    <dl class="grid gap-4 text-sm sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Adults
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ trip.adults }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Children
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ trip.children }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Seniors
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ trip.seniors }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Traveller names
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ trip.traveller_count }}
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs text-muted-foreground">
                                Lead traveller
                            </dt>
                            <dd>
                                {{ trip.contact_name }} ·
                                {{ trip.contact_phone_masked }}
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs text-muted-foreground">
                                Account
                            </dt>
                            <dd>{{ trip.customer }}</dd>
                        </div>
                        <div v-if="trip.needs.length" class="sm:col-span-4">
                            <dt class="text-xs text-muted-foreground">
                                Care needs
                            </dt>
                            <dd>{{ trip.needs.join(' · ') }}</dd>
                        </div>
                        <div v-if="trip.notes" class="sm:col-span-4">
                            <dt class="text-xs text-muted-foreground">Notes</dt>
                            <dd class="whitespace-pre-line">
                                {{ trip.notes }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-3 text-xs text-muted-foreground">
                        Full contact details are available on the booking page
                        with a recorded purpose.
                    </p>
                </Panel>

                <Panel v-if="trip.pooja_detail" title="Linked pooja">
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <Flower2 class="size-5 text-gold" aria-hidden="true" />
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ trip.pooja_detail.service }} at
                                {{ trip.pooja_detail.temple }}
                            </p>
                            <p class="text-muted-foreground">
                                {{ trip.pooja_detail.reference }} ·
                                {{ date(trip.pooja_detail.preferred_date) }} ·
                                {{
                                    trip.pooja_detail.provider ??
                                    'Priest to be assigned'
                                }}
                            </p>
                        </div>
                        <StatusBadge
                            :tone="trip.pooja_detail.tone"
                            :label="trip.pooja_detail.status_label"
                        />
                        <Button
                            v-if="canViewBooking"
                            variant="outline"
                            size="sm"
                            as-child
                            ><Link
                                :href="`/admin/bookings/${trip.pooja_detail.id}`"
                                >Open pooja booking</Link
                            ></Button
                        >
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">
                        The pooja runs through the normal pooja queue: assign a
                        priest and send its own offer from the booking page.
                    </p>
                </Panel>

                <Panel
                    v-if="trip.reschedule"
                    title="Move to another departure"
                    description="The devotee asked to reschedule. Propose another departure of this package at the same accepted price; seats move only when the devotee accepts."
                >
                    <div class="mb-4 grid gap-2 text-sm">
                        <p v-if="trip.reschedule.requested_departure">
                            <span class="text-muted-foreground"
                                >Devotee asked for:</span
                            >
                            {{
                                date(
                                    trip.reschedule.requested_departure
                                        .starts_on,
                                )
                            }}
                            ·
                            {{
                                trip.reschedule.requested_departure
                                    .departure_city
                            }}
                        </p>
                        <p
                            v-if="trip.reschedule.note"
                            class="whitespace-pre-line"
                        >
                            <span class="text-muted-foreground">Note:</span>
                            {{ trip.reschedule.note }}
                        </p>
                        <p
                            v-if="trip.reschedule.proposed_departure"
                            class="rounded-lg border border-border bg-muted/30 p-2"
                        >
                            Proposal with the devotee:
                            {{
                                date(
                                    trip.reschedule.proposed_departure
                                        .starts_on,
                                )
                            }}
                            ·
                            {{
                                trip.reschedule.proposed_departure
                                    .departure_city
                            }}. Sending another replaces it.
                        </p>
                    </div>
                    <form
                        v-if="trip.reschedule.can_propose"
                        class="flex flex-col gap-4"
                        novalidate
                        @submit.prevent="proposeMove"
                    >
                        <fieldset>
                            <legend class="mb-2 text-sm font-medium">
                                Departure ({{ trip.seats }} seats needed)
                            </legend>
                            <p
                                v-if="!trip.reschedule.choices.length"
                                class="text-sm text-muted-foreground"
                            >
                                No other open departures for this package. Add
                                one from the package page first.
                            </p>
                            <div class="grid gap-2">
                                <label
                                    v-for="choice in trip.reschedule.choices"
                                    :key="choice.id"
                                    class="flex items-center gap-3 rounded-lg border px-3 py-2 text-sm"
                                    :class="[
                                        move.departure_id === choice.id
                                            ? 'border-primary bg-primary/10'
                                            : 'border-border',
                                        choice.fits
                                            ? 'cursor-pointer'
                                            : 'cursor-not-allowed opacity-60',
                                    ]"
                                >
                                    <input
                                        v-model="move.departure_id"
                                        type="radio"
                                        name="departure_id"
                                        :value="choice.id"
                                        :disabled="!choice.fits"
                                        class="size-4 accent-primary"
                                    />
                                    <span class="min-w-0 flex-1">
                                        {{ date(choice.starts_on) }} · report
                                        {{ choice.reporting_time }} ·
                                        {{ choice.departure_city }}
                                        <span
                                            v-if="
                                                choice.id ===
                                                trip.reschedule
                                                    .requested_departure?.id
                                            "
                                            class="ml-1 text-xs text-gold"
                                            >requested</span
                                        >
                                    </span>
                                    <span
                                        class="shrink-0 text-xs text-muted-foreground"
                                    >
                                        {{ choice.seats_left }} seats left ·
                                        {{ choice.price_adult }} adult
                                    </span>
                                </label>
                            </div>
                            <p
                                v-if="
                                    move.errors.departure_id || moveDomainError
                                "
                                class="mt-1 text-sm text-destructive"
                            >
                                {{
                                    move.errors.departure_id ?? moveDomainError
                                }}
                            </p>
                        </fieldset>
                        <FormField
                            id="move-notes"
                            label="Note for the devotee (optional)"
                            :error="move.errors.notes"
                            ><TextArea
                                id="move-notes"
                                v-model="move.notes"
                                :rows="2"
                                maxlength="1000"
                        /></FormField>
                        <div>
                            <Button
                                type="submit"
                                :disabled="
                                    !move.departure_id || move.processing
                                "
                                ><CalendarClock aria-hidden="true" /> Propose
                                departure</Button
                            >
                        </div>
                    </form>
                </Panel>

                <Panel
                    v-if="trip.can_offer"
                    :title="
                        trip.quotes.length
                            ? 'Revise the offer'
                            : 'Send the exact offer'
                    "
                    description="Offers are issued on behalf of the operator and use the departure fares by default."
                >
                    <OfferForm
                        :suggestion="trip.suggestion"
                        :action="offer.url(trip.id)"
                        :revising="trip.quotes.length > 0"
                    />
                </Panel>

                <Panel title="Timeline" flush>
                    <ul class="divide-y divide-border/70 text-sm">
                        <li
                            v-for="event in trip.timeline"
                            :key="event.id"
                            class="flex gap-3 px-5 py-3"
                        >
                            <TimeStamp
                                :value="event.created_at"
                                class="w-28 shrink-0 text-xs text-muted-foreground"
                            />
                            <span class="min-w-0 flex-1">{{
                                event.message
                            }}</span>
                            <StatusBadge
                                v-if="event.visibility === 'internal'"
                                tone="muted"
                                label="Internal"
                            />
                        </li>
                    </ul>
                </Panel>
            </div>

            <div class="flex flex-col gap-6 xl:sticky xl:top-20 xl:self-start">
                <Panel
                    title="Coordinator"
                    :description="
                        trip.staff
                            ? `Currently ${trip.staff}.`
                            : 'Nobody is coordinating this trip yet.'
                    "
                >
                    <div class="flex gap-2">
                        <NativeSelect
                            id="staff"
                            v-model="staffId"
                            :options="staff"
                            placeholder="Choose staff"
                            class="flex-1"
                            aria-label="Staff member"
                        />
                        <Button
                            variant="outline"
                            :disabled="!staffId"
                            @click="assignTo"
                            ><UserCheck aria-hidden="true" /> Assign</Button
                        >
                    </div>
                </Panel>
                <Panel v-if="trip.departure_detail" title="Departure">
                    <dl class="grid gap-2 text-sm">
                        <div>
                            <dt class="text-xs text-muted-foreground">Date</dt>
                            <dd>
                                {{ date(trip.departure_detail.starts_on) }} ·
                                report
                                {{ trip.departure_detail.reporting_time }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Boarding
                            </dt>
                            <dd>
                                {{ trip.departure_detail.departure_city }} ·
                                {{ trip.departure_detail.boarding_point }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Seats left
                            </dt>
                            <dd>
                                {{ trip.departure_detail.seats_left }} /
                                {{ trip.departure_detail.seats_total }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Fares</dt>
                            <dd>
                                {{ trip.departure_detail.price_adult }} adult ·
                                {{ trip.departure_detail.price_child }} child
                            </dd>
                        </div>
                    </dl>
                    <Link
                        :href="`/admin/pilgrimages/${trip.package_id}`"
                        class="mt-3 inline-block text-sm text-gold hover:underline"
                        >Manage package and seats</Link
                    >
                </Panel>
                <Panel title="Offers">
                    <p
                        v-if="!trip.quotes.length"
                        class="text-sm text-muted-foreground"
                    >
                        No offer yet.
                    </p>
                    <div
                        v-for="quote in trip.quotes"
                        :key="quote.version"
                        class="mb-3 rounded-lg border border-border p-3 text-sm last:mb-0"
                    >
                        <div class="flex justify-between font-medium">
                            <span
                                >v{{ quote.version }} · {{ quote.status }}</span
                            ><span>{{ quote.total }}</span>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{
                                quote.is_expired
                                    ? 'Expired'
                                    : `Valid until ${dateTime(quote.expires_at)}`
                            }}
                        </p>
                    </div>
                </Panel>
            </div>
        </div>

        <ActionDialog
            v-model:open="rejectOpen"
            title="Decline this trip request"
            description="The devotee sees your reason and has not been charged."
            submit-label="Decline request"
            destructive
            :processing="rejection.processing"
            @submit="decline"
        >
            <FormField
                id="reason"
                label="Reason"
                required
                :error="rejection.errors.reason"
                ><TextArea
                    id="reason"
                    v-model="rejection.reason"
                    :rows="3"
                    maxlength="1000"
            /></FormField>
            <FormField
                id="alternatives"
                label="Alternatives (optional)"
                :error="rejection.errors.alternatives"
                ><TextArea
                    id="alternatives"
                    v-model="rejection.alternatives"
                    :rows="2"
                    maxlength="2000"
            /></FormField>
        </ActionDialog>
    </div>
</template>
