<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BusFront,
    CalendarClock,
    Flower2,
    Link2,
    MapPin,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import DarshanNotice from '@/components/pilgrimage/DarshanNotice.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import type { OwnerTripPanel } from '@/types/pilgrimage';

/*
 * On the devotee's booking page: the trip and its linked pooja (or, on the pooja booking,
 * the trip it belongs to).
 */
const props = defineProps<{ trip: OwnerTripPanel }>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const party = computed(() => {
    const parts = [t(':count adults', { count: props.trip.adults })];

    if (props.trip.children) {
        parts.push(t(':count children', { count: props.trip.children }));
    }

    if (props.trip.seniors) {
        parts.push(t(':count seniors', { count: props.trip.seniors }));
    }

    return parts.join(' · ');
});
</script>

<template>
    <section
        id="trip"
        aria-labelledby="trip-heading"
        class="scroll-mt-28 rounded-2xl border border-gold/30 bg-card p-5"
    >
        <div class="mb-4 flex items-center gap-2">
            <BusFront class="size-5 text-gold" aria-hidden="true" />
            <h2 id="trip-heading" class="font-semibold">
                {{
                    trip.role === 'trip'
                        ? t('Your pilgrimage')
                        : t('Part of your pilgrimage')
                }}
            </h2>
        </div>

        <div class="flex flex-col gap-4 sm:flex-row">
            <img
                v-if="trip.package.image_url"
                :src="trip.package.image_url"
                alt=""
                class="h-24 w-full rounded-xl object-cover sm:w-40"
            />
            <div class="min-w-0 flex-1 text-sm">
                <Link
                    :href="lp(`/pilgrimages/${trip.package.slug}`)"
                    class="text-base font-semibold hover:underline"
                    >{{ trip.package.title }}</Link
                >
                <p class="text-muted-foreground">
                    {{ trip.package.duration_label }}
                    <template v-if="trip.operator">
                        · {{ trip.operator }}</template
                    >
                </p>
                <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Departure') }}
                        </dt>
                        <dd>
                            {{ date(trip.departure.starts_on) }} ·
                            {{
                                t('Report :time', {
                                    time: trip.departure.reporting_time,
                                })
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Boarding') }}
                        </dt>
                        <dd class="flex items-center gap-1">
                            <MapPin
                                class="size-3.5 text-gold"
                                aria-hidden="true"
                            />
                            {{ trip.departure.departure_city
                            }}<template v-if="trip.departure.boarding_point">
                                · {{ trip.departure.boarding_point }}</template
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Travellers') }}
                        </dt>
                        <dd class="flex items-center gap-1">
                            <Users
                                class="size-3.5 text-gold"
                                aria-hidden="true"
                            />{{ party }}
                        </dd>
                    </div>
                    <div v-if="trip.needs.length">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Care needs') }}
                        </dt>
                        <dd>{{ trip.needs.join(', ') }}</dd>
                    </div>
                </dl>
                <p class="mt-3 text-xs text-muted-foreground">
                    {{ t('Temples') }}:
                    <template
                        v-for="(temple, index) in trip.package.temples"
                        :key="temple.slug"
                    >
                        <Link
                            :href="lp(`/temples/${temple.slug}`)"
                            class="underline-offset-2 hover:underline"
                            >{{ temple.name }}</Link
                        ><template
                            v-if="index < trip.package.temples.length - 1"
                            >,
                        </template>
                    </template>
                </p>
            </div>
        </div>

        <div
            v-if="trip.reschedule"
            class="mt-4 rounded-xl border border-primary/30 bg-primary/5 p-3 text-sm"
        >
            <p class="flex items-center gap-2 font-medium">
                <CalendarClock class="size-4 text-primary" aria-hidden="true" />
                {{ t('Moving to another departure') }}
            </p>
            <p
                v-if="trip.reschedule.proposed_departure"
                class="mt-1 text-muted-foreground"
            >
                {{
                    t('Proposed: :date from :city. Accept it above to move.', {
                        date: date(
                            trip.reschedule.proposed_departure.starts_on,
                        ),
                        city:
                            trip.reschedule.proposed_departure.departure_city ??
                            '',
                    })
                }}
            </p>
            <p
                v-else-if="trip.reschedule.requested_departure"
                class="mt-1 text-muted-foreground"
            >
                {{
                    t(
                        'You asked for :date. Your current seats stay reserved until a new departure is confirmed.',
                        {
                            date: date(
                                trip.reschedule.requested_departure.starts_on,
                            ),
                        },
                    )
                }}
            </p>
        </div>

        <div
            v-if="trip.linked"
            class="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-border bg-muted/30 p-3 text-sm"
        >
            <component
                :is="trip.role === 'trip' ? Flower2 : Link2"
                class="size-4 text-gold"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <p class="font-medium">
                    {{
                        trip.role === 'trip'
                            ? t('Linked pooja at :temple', {
                                  temple: trip.pooja_temple ?? '',
                              })
                            : t('Trip booking')
                    }}
                </p>
                <p class="text-muted-foreground">
                    {{ trip.linked.title }} · {{ trip.linked.reference }}
                    <template
                        v-if="
                            trip.role === 'trip' && trip.linked.preferred_date
                        "
                    >
                        · {{ date(trip.linked.preferred_date) }}</template
                    >
                </p>
            </div>
            <StatusBadge
                :tone="trip.linked.tone"
                :label="trip.linked.status_label"
            />
            <Link
                :href="lp(`/account/bookings/${trip.linked.id}`)"
                class="font-medium text-gold hover:underline"
                >{{ t('Open') }}</Link
            >
        </div>
        <p
            v-if="trip.role === 'trip' && trip.linked"
            class="mt-2 text-xs text-muted-foreground"
        >
            {{
                t(
                    'The pooja has its own priest offer and payment, so you can change or cancel either part separately.',
                )
            }}
        </p>

        <div class="mt-4">
            <DarshanNotice compact />
        </div>
    </section>
</template>
